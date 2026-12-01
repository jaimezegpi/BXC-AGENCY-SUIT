<?php
namespace BXC\Stats;

defined( 'ABSPATH' ) || exit;

/**
 * BXC Agency STATS. Mide el sitio donde está instalado (como BXC-Stats 1.x), con eventos propios, informes,
 * envíos programados y leads.
 *
 * - Con BXC Agency Core activo y compatible: módulo de la suite (permisos, REST, Scheduler, notificaciones,
 *   auditoría, bus de eventos, clientes, dashboard) integrado con REPORTS (fuente de datos y PDF) y CAMPAIGNS.
 * - Sin el Core: plugin independiente con su propio panel (App), tareas por WP-Cron (Jobs) y avisos por correo.
 * Ver Host para el detalle de cada servicio en uno y otro modo.
 */
final class Module {
	public const ID = 'stats';

	public const CAPS = array(
		'bxc_stats_view'    => 'Ver estadísticas e informes',
		'bxc_stats_edit'    => 'Configurar medición, eventos y embudos',
		'bxc_stats_reports' => 'Gestionar envíos programados de informes',
		'bxc_stats_export'  => 'Exportar datos (CSV, Excel, PDF)',
		'bxc_stats_leads'   => 'Ver y gestionar leads (datos personales)',
	);

	public static function boot(): void {
		$core = Host::detect();
		self::sync_mode( $core );

		add_action( 'plugins_loaded', array( Installer::class, 'maybe_upgrade' ), 15 );
		add_action( 'init', array( Events::type(), 'register_post_type' ) );
		add_action( 'init', array( Funnels::type(), 'register_post_type' ) );
		add_action( 'init', array( Schedules::type(), 'register_post_type' ) );
		add_action( 'init', array( App::class, 'maybe_flush' ), 99 );

		if ( $core ) {
			add_action( 'bxc_core_register_modules', array( self::class, 'register' ) );
			add_action( 'bxc_core_rest_init', static fn() => ( new Rest() )->register() );
			add_action( 'bxc_core_modules_ready', array( self::class, 'ready' ) );
			add_filter( 'bxc_core_indicators', static fn( $i ) => $i + array( 'stats_sessions_7d' => array( 'Sesiones (7 días)', self::ID ), 'stats_conversions_7d' => array( 'Conversiones (7 días)', self::ID ) ) );
			add_filter( 'bxc_reports_sources', array( ReportsSource::class, 'register' ) );
			add_action( 'bxc_event_client_deleted', array( self::class, 'client_deleted' ) );
		} else {
			App::boot();
			add_action( 'rest_api_init', static fn() => ( new Rest() )->register() );
			self::start();
		}
		Remote::boot();
		if ( is_admin() ) {
			Admin::boot();
		}
	}

	/**
	 * Al pasar de un modo a otro (activar o retirar el Core) se reprograman las tareas en el nuevo sistema
	 * y se regeneran las reglas de reescritura del panel propio.
	 */
	private static function sync_mode( bool $core ): void {
		$mode = $core ? 'core' : 'standalone';
		if ( get_option( 'bxc_stats_mode' ) === $mode ) {
			return;
		}
		Jobs::unschedule_all();
		update_option( 'bxc_stats_mode', $mode, false );
		update_option( 'bxc_stats_flush_rewrite', 1, false );
	}

	public static function register( \BXC\Core\Modules\ModuleRegistry $r ): void {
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
				'capabilities'  => self::CAPS,
				'access_cap'    => 'bxc_stats_view',
				'services'      => array(
					'query' => array( 'factory' => static fn() => new Api() ),
				),
				'summary'       => array( self::class, 'summary' ),
				'resolver'      => static fn( array $ids ) => Events::type()->resolve( $ids, 'stats/events' ),
				'assets'        => array( 'lib' => BXC_STATS_URL . 'assets/stats-ui.js', 'script' => BXC_STATS_URL . 'assets/stats.js', 'style' => BXC_STATS_URL . 'assets/stats.css' ),
			)
		);
	}

	/** Con el Core, tras cerrar el registro: medición, integraciones y tareas (solo si el módulo quedó activo). */
	public static function ready(): void {
		if ( ! bxc_core()->modules()->is_active( self::ID ) ) {
			return;
		}
		self::start();
	}

	/** Medición, integraciones con formularios, eventos de servidor y tareas (ambos modos). */
	private static function start(): void {
		Tracker::boot();
		Integrations::boot();
		add_action( 'init', array( Events::class, 'bind_server_hooks' ), 20 );
		add_action( 'bxc_stats_track', static fn( $key, $opts = array() ) => Ingest::server_event( (string) $key, is_array( $opts ) ? $opts : array() ), 10, 2 );
		Jobs::boot();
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
