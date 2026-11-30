<?php
namespace BXC\Stats;

use BXC\Core\Modules\ModuleRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * BXC Agency STATS: módulo de la suite. Mide el sitio donde está instalado (como BXC-Stats 1.x), con eventos propios,
 * informes, envíos programados y leads; se integra con el Core (permisos, REST, Scheduler, notificaciones, auditoría,
 * bus de eventos, clientes, dashboard) y con REPORTS (fuente de datos y PDF) y CAMPAIGNS (alcance por campaña).
 */
final class Module {
	public const ID = 'stats';

	public static function boot(): void {
		add_action( 'plugins_loaded', array( Installer::class, 'maybe_upgrade' ), 15 );
		add_action( 'init', array( Events::type(), 'register_post_type' ) );
		add_action( 'init', array( Funnels::type(), 'register_post_type' ) );
		add_action( 'init', array( Schedules::type(), 'register_post_type' ) );
		add_action( 'bxc_core_register_modules', array( self::class, 'register' ) );
		add_action( 'bxc_core_rest_init', static fn() => ( new Rest() )->register() );
		add_action( 'bxc_core_modules_ready', array( self::class, 'ready' ) );
		add_filter( 'bxc_core_indicators', static fn( $i ) => $i + array( 'stats_sessions_7d' => array( 'Sesiones (7 días)', self::ID ), 'stats_conversions_7d' => array( 'Conversiones (7 días)', self::ID ) ) );
		add_filter( 'bxc_reports_sources', array( ReportsSource::class, 'register' ) );
		add_action( 'bxc_event_client_deleted', array( self::class, 'client_deleted' ) );
		if ( is_admin() ) {
			Admin::boot();
		}
	}

	public static function register( ModuleRegistry $r ): void {
		$r->register(
			array(
				'id'            => self::ID,
				'name'          => 'Estadísticas',
				'version'       => BXC_STATS_VERSION,
				'requires_core' => BXC_STATS_REQUIRES_CORE,
				'description'   => 'Métricas completas del sitio: tráfico, adquisición, campañas UTM, eventos propios, conversiones, embudos, leads e informes por correo.',
				'icon'          => 'activity',
				'route'         => 'stats',
				'group'         => 'marketing',
				'order'         => 5,
				'capabilities'  => array(
					'bxc_stats_view'    => 'Ver estadísticas e informes',
					'bxc_stats_edit'    => 'Configurar medición, eventos y embudos',
					'bxc_stats_reports' => 'Gestionar envíos programados de informes',
					'bxc_stats_export'  => 'Exportar datos (CSV, Excel, PDF)',
					'bxc_stats_leads'   => 'Ver y gestionar leads (datos personales)',
				),
				'access_cap'    => 'bxc_stats_view',
				'services'      => array(
					'query'  => array( 'factory' => static fn() => new Api() ),
				),
				'summary'       => array( self::class, 'summary' ),
				'resolver'      => static fn( array $ids ) => Events::type()->resolve( $ids, 'stats/events' ),
				'assets'        => array( 'script' => BXC_STATS_URL . 'assets/stats.js', 'style' => BXC_STATS_URL . 'assets/stats.css' ),
			)
		);
	}

	/** Tras cerrar el registro: medición, integraciones y tareas (solo si el módulo quedó activo). */
	public static function ready(): void {
		if ( ! bxc_core()->modules()->is_active( self::ID ) ) {
			return;
		}
		Tracker::boot();
		Integrations::boot();
		add_action( 'init', array( Events::class, 'bind_server_hooks' ), 20 );
		add_action( 'bxc_stats_track', static fn( $key, $opts = array() ) => Ingest::server_event( (string) $key, is_array( $opts ) ? $opts : array() ), 10, 2 );

		$s = bxc_core_service( 'scheduler' );
		$s->register_job(
			'stats.rollup',
			static function () use ( $s ) {
				if ( 31 === Rollup::run() ) {
					$s->enqueue( 'stats.rollup' ); // Quedan días pendientes (p. ej. tras una importación).
				}
			},
			2
		);
		$s->register_job( 'stats.dispatch', static fn() => Schedules::dispatch(), 1 );
		$s->register_job( 'stats.send', static fn( $args ) => Schedules::send( (int) ( $args['id'] ?? 0 ), 'cron' ), 2 );
		$s->register_job( 'stats.cleanup', static fn() => Rollup::cleanup(), 2 );
		$s->register_job( 'stats.anomaly', static fn() => Rollup::anomaly(), 1 );
		$s->register_job( 'stats.migrate', static fn() => Migration::run(), 3 );
		add_action(
			'action_scheduler_init',
			static function () use ( $s ) {
				if ( get_transient( 'bxc_stats_schedules_ok' ) ) {
					return;
				}
				$s->recurring( 'stats.rollup', HOUR_IN_SECONDS, array(), time() + 120 );
				$s->recurring( 'stats.dispatch', 5 * MINUTE_IN_SECONDS );
				$s->recurring( 'stats.cleanup', DAY_IN_SECONDS, array(), strtotime( 'tomorrow 04:10 UTC' ) );
				$s->recurring( 'stats.anomaly', DAY_IN_SECONDS, array(), strtotime( 'tomorrow 11:00 UTC' ) );
				set_transient( 'bxc_stats_schedules_ok', 1, 12 * HOUR_IN_SECONDS );
			}
		);
	}

	public static function summary(): array {
		$q   = Query::normalize( array( 'preset' => 'last_7', 'compare' => 'previous' ) );
		$ov  = Query::overview( $q );
		$cur = $ov['current'];
		$drop = null !== $ov['delta']['sessions'] && $ov['delta']['sessions'] <= -1 * (int) Settings::get( 'anomaly_threshold' );
		return array(
			'count'   => $cur['sessions'],
			'status'  => ! Settings::get( 'tracking' ) ? 'warning' : ( $drop ? 'warning' : 'ok' ),
			'metrics' => array(
				'stats_sessions_7d'    => $cur['sessions'],
				'stats_conversions_7d' => $cur['conversions'],
				'stats_pageviews_7d'   => $cur['pageviews'],
				'stats_leads_7d'       => $ov['leads'] ?? 0,
			),
		);
	}

	/** El cliente asignado al sitio deja de existir: se desvincula. */
	public static function client_deleted( array $payload ): void {
		if ( (int) ( $payload['id'] ?? 0 ) === (int) Settings::get( 'client_id' ) ) {
			Settings::update( array( 'client_id' => 0 ) );
		}
	}
}
