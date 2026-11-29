<?php
namespace BXC\Timeup;

use BXC\Core\Modules\ModuleRegistry;
use BXC\Core\Records\RecordsController;
use BXC\Core\Records\RecordType;
use BXC\Core\Url\SafeHttp;

defined( 'ABSPATH' ) || exit;

/**
 * BXC-AGENCY-TIMEUP: monitores (CPT bxc_monitor). La configuración vive en el CPT; el estado de ejecución
 * en metadatos propios y el histórico en tablas dedicadas.
 */
final class Module {
	public const ID       = 'timeup';
	public const STATES   = array( 'pending' => 'Pendiente', 'up' => 'Operativo', 'degraded' => 'Con problemas', 'down' => 'Caído', 'paused' => 'En pausa' );
	public const STATUSES = array( 'active' => 'Activo', 'paused' => 'En pausa', 'archived' => 'Archivado' );
	private static ?RecordType $type = null;

	public static function type(): RecordType {
		if ( null === self::$type ) {
			self::$type = new RecordType(
				array(
					'module'          => self::ID,
					'post_type'       => 'bxc_monitor',
					'label'           => 'Monitor',
					'event_prefix'    => 'monitor',
					'title_field'     => 'name',
					'statuses'        => self::STATUSES,
					'default_status'  => 'active',
					'archived_status' => 'archived',
					'search_fields'   => array( 'url', 'tags', 'notes' ),
					'fields'          => array(
						'name'      => array( 'type' => 'string', 'required' => true, 'label' => 'Nombre', 'max' => 200 ),
						'url'       => array( 'type' => 'string', 'required' => true, 'label' => 'URL', 'max' => 2000, 'sanitize' => static fn( $v ) => mb_substr( trim( wp_strip_all_tags( (string) $v ) ), 0, 2000 ) ),
						'checks'    => array( 'type' => 'json', 'sanitize' => array( Checks::class, 'sanitize_checks' ) ),
						'frequency' => array( 'type' => 'enum', 'options' => Checks::FREQUENCIES, 'default' => '15m' ),
						'config'    => array( 'type' => 'json', 'sanitize' => array( Checks::class, 'sanitize_config' ) ),
						'alerts'    => array( 'type' => 'json', 'sanitize' => array( Checks::class, 'sanitize_alerts' ) ),
						'tags'      => array( 'type' => 'tags' ),
						'notes'     => array( 'type' => 'text', 'max' => 5000 ),
					),
					'hooks'           => array(
						'validate'         => array( self::class, 'validate' ),
						'after_save'       => array( self::class, 'after_save' ),
						'format'           => array( self::class, 'format' ),
						'before_delete'    => array( self::class, 'before_delete' ),
					),
				)
			);
		}
		return self::$type;
	}

	public static function boot(): void {
		add_action( 'plugins_loaded', array( Installer::class, 'maybe_upgrade' ), 15 );
		add_action( 'init', array( self::type(), 'register_post_type' ) );
		add_action( 'bxc_core_register_modules', array( self::class, 'register' ) );
		add_action( 'bxc_core_rest_init', array( self::class, 'rest' ) );
		add_action( 'bxc_core_modules_ready', array( self::class, 'jobs' ) );
		add_filter( 'bxc_records_query_' . self::ID, array( self::class, 'list_filters' ), 10, 2 );
		add_filter( 'bxc_core_indicators', static fn( $i ) => $i + array( 'monitors_down' => array( 'Sitios caídos', self::ID ) ) );
	}

	public static function register( ModuleRegistry $r ): void {
		$r->register(
			array(
				'id'            => self::ID,
				'name'          => 'Monitoreo',
				'version'       => BXC_TIMEUP_VERSION,
				'requires_core' => BXC_TIMEUP_REQUIRES_CORE,
				'description'   => 'Monitoreo continuo de sitios y enlaces: disponibilidad, tiempos, SSL, DNS, cambios de contenido y alertas.',
				'icon'          => 'activity',
				'route'         => 'timeup',
				'group'         => 'monitoring',
				'order'         => 10,
				'capabilities'  => array(
					'bxc_timeup_view'   => 'Ver monitoreo e incidentes',
					'bxc_timeup_edit'   => 'Crear, editar y ejecutar monitores; gestionar incidentes',
					'bxc_timeup_delete' => 'Eliminar monitores',
				),
				'services'      => array( 'service' => array( 'factory' => static fn() => new Service() ) ),
				'summary'       => array( self::class, 'summary' ),
				'resolver'      => static fn( array $ids ) => self::type()->resolve( $ids, 'timeup' ),
				'assets'        => array( 'script' => BXC_TIMEUP_URL . 'assets/timeup.js', 'style' => BXC_TIMEUP_URL . 'assets/timeup.css' ),
			)
		);
	}

	public static function rest(): void {
		( new RecordsController( self::type(), 'timeup', array( 'read' => 'bxc_timeup_view', 'edit' => 'bxc_timeup_edit', 'delete' => 'bxc_timeup_delete' ), 'timeup' ) )->register();
		( new Rest() )->register();
	}

	public static function jobs(): void {
		if ( ! bxc_core()->modules()->is_active( self::ID ) ) {
			return;
		}
		$s = bxc_core_service( 'scheduler' );
		$s->register_job( 'timeup.dispatch', static fn() => bxc_core_service( 'timeup.service' )->dispatch(), 1 );
		$s->register_job( 'timeup.check', static fn( $args ) => bxc_core_service( 'timeup.service' )->run( (int) ( $args['id'] ?? 0 ) ), 1 );
		$s->register_job( 'timeup.cleanup', static fn() => Repository::cleanup(), 2 );
		add_action(
			'action_scheduler_init',
			static function () use ( $s ) {
				$s->recurring( 'timeup.dispatch', MINUTE_IN_SECONDS );
				$s->recurring( 'timeup.cleanup', DAY_IN_SECONDS, array(), strtotime( 'tomorrow 03:30 UTC' ) );
			}
		);
	}

	public static function list_filters( array $f, \WP_REST_Request $r ): array {
		$s = sanitize_key( (string) $r->get_param( 'state' ) );
		if ( isset( self::STATES[ $s ] ) ) {
			$f['meta'] = array( array( 'key' => '_bxc_timeup_state', 'value' => $s ) );
		} elseif ( 'problems' === $s ) {
			$f['meta'] = array( array( 'key' => '_bxc_timeup_state', 'value' => array( 'down', 'degraded' ), 'compare' => 'IN' ) );
		}
		return $f;
	}

	public static function validate( array $d, ?array $current, array $input = array() ): array|\WP_Error {
		$url = trim( (string) $d['url'] );
		if ( ! preg_match( '#^https?://#i', $url ) || ! wp_parse_url( $url, PHP_URL_HOST ) ) {
			return new \WP_Error( 'bxc_invalid', 'Indique una URL completa que empiece por http:// o https://.', array( 'status' => 400, 'field' => 'url' ) );
		}
		$d['url'] = esc_url_raw( $url, array( 'http', 'https' ) );
		$t        = SafeHttp::target( $d['url'] );
		// Se rechazan destinos internos (SSRF). Un dominio que hoy no resuelve se acepta: puede estar caído.
		if ( is_wp_error( $t ) && 'bxc_dns' !== $t->get_error_code() ) {
			return new \WP_Error( 'bxc_invalid', $t->get_error_message(), array( 'status' => 400, 'field' => 'url' ) );
		}
		$min = (string) apply_filters( 'bxc_timeup_min_frequency', '5m' );
		if ( Checks::seconds( $d['frequency'] ) < Checks::seconds( $min ) ) {
			$d['frequency'] = $min;
		}
		$d['checks'] = Checks::sanitize_checks( $d['checks'] ?: array() );
		$d['config'] = Checks::sanitize_config( $d['config'] ?: array() );
		$d['alerts'] = Checks::sanitize_alerts( $d['alerts'] ?: array() );
		return $d;
	}

	public static function after_save( int $id, array $rec, bool $new, ?array $prev = null ): void {
		$active = 'active' === $rec['status'];
		if ( ! $active ) {
			update_post_meta( $id, '_bxc_timeup_state', 'paused' );
			delete_post_meta( $id, '_bxc_timeup_next' );
			return;
		}
		$changed = $new || ! $prev || $prev['url'] !== $rec['url'] || $prev['frequency'] !== $rec['frequency'] || 'active' !== $prev['status'] || wp_json_encode( $prev['checks'] ) !== wp_json_encode( $rec['checks'] ) || wp_json_encode( $prev['config'] ) !== wp_json_encode( $rec['config'] );
		if ( $new || ( $prev && $prev['url'] !== $rec['url'] ) ) {
			// Nueva URL: nueva línea base de contenido y estado pendiente.
			delete_post_meta( $id, '_bxc_timeup_baseline' );
			delete_post_meta( $id, '_bxc_timeup_streak' );
			update_post_meta( $id, '_bxc_timeup_state', 'pending' );
		} elseif ( $prev && 'active' !== $prev['status'] ) {
			update_post_meta( $id, '_bxc_timeup_state', 'pending' );
		}
		if ( $changed ) {
			// Primera inspección en cuanto el despachador corra (≤ 1 min).
			update_post_meta( $id, '_bxc_timeup_next', time() );
		}
		bxc_core_service( 'summary' )->invalidate( self::ID );
	}

	public static function before_delete( int $id, array $rec, array $opts = array() ): bool {
		Repository::purge_monitor( $id );
		return true;
	}

	public static function format( array $rec ): array {
		$id                    = (int) $rec['id'];
		$rec['checks']         = Checks::sanitize_checks( $rec['checks'] ?: array() );
		$rec['config']         = Checks::sanitize_config( $rec['config'] ?: array() );
		$rec['alerts']         = Checks::sanitize_alerts( $rec['alerts'] ?: array() );
		$rec['state']          = (string) ( get_post_meta( $id, '_bxc_timeup_state', true ) ?: ( 'active' === $rec['status'] ? 'pending' : 'paused' ) );
		$last                  = (string) get_post_meta( $id, '_bxc_timeup_last', true );
		$next                  = (int) get_post_meta( $id, '_bxc_timeup_next', true );
		$rec['last_check_at']  = $last ? mysql2date( 'c', $last, false ) : null;
		$rec['next_check_at']  = 'active' === $rec['status'] ? gmdate( 'c', $next ?: time() ) : null;
		$rec['last']           = json_decode( (string) get_post_meta( $id, '_bxc_timeup_summary', true ), true ) ?: null;
		$rec['frequency_label'] = Checks::FREQUENCIES[ $rec['frequency'] ][0] ?? $rec['frequency'];
		return $rec;
	}

	public static function summary(): array {
		$c     = self::type()->counts();
		$ids   = get_posts( array( 'post_type' => 'bxc_monitor', 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => 1000, 'meta_key' => '_bxc_timeup_state', 'meta_value' => 'down' ) ); // phpcs:ignore
		$crit  = Repository::count_open( 'critical' );
		return array(
			'count'   => ( $c['active'] ?? 0 ) + ( $c['paused'] ?? 0 ),
			'status'  => $ids || $crit ? 'critical' : ( Repository::count_open() ? 'warning' : 'ok' ),
			'metrics' => array( 'sites_monitored' => $c['active'] ?? 0, 'monitors_down' => count( $ids ), 'timeup_alerts_critical' => $crit ),
		);
	}
}
