<?php
namespace BXC\DataViewer;

use BXC\Core\Modules\ModuleRegistry;
use BXC\Core\Records\RecordsController;
use BXC\Core\Records\RecordType;
use BXC\Core\Security\Crypto;
use BXC\Core\Url\SafeHttp;

defined( 'ABSPATH' ) || exit;

/**
 * BXC-AGENCY-DATA-VIEWER: instalaciones DATA-LINK conectadas (CPT bxc_dlsite).
 * La KEYPASS se recibe solo al crear/editar, se guarda cifrada en un metadato propio y nunca se devuelve.
 */
final class Module {
	public const ID       = 'dataviewer';
	public const STATUSES = array( 'active' => 'Activa', 'disabled' => 'Desactivada', 'archived' => 'Archivada' );
	public const CONN     = array( 'pending' => 'Sin sincronizar', 'connected' => 'Conectado', 'error' => 'Error de conexión', 'revoked' => 'Credencial revocada' );
	private static ?RecordType $type = null;
	/** KEYPASS pendiente de guardar (entre validate y after_save). */
	private static ?string $pending_key = null;

	public static function type(): RecordType {
		if ( null === self::$type ) {
			self::$type = new RecordType(
				array(
					'module'          => self::ID,
					'post_type'       => 'bxc_dlsite',
					'label'           => 'Sitio conectado',
					'event_prefix'    => 'dlsite',
					'title_field'     => 'name',
					'statuses'        => self::STATUSES,
					'default_status'  => 'active',
					'archived_status' => 'archived',
					'search_fields'   => array( 'url', 'site_uid', 'tags', 'notes' ),
					'fields'          => array(
						'name'     => array( 'type' => 'string', 'required' => true, 'label' => 'Nombre del sitio', 'max' => 200 ),
						'url'      => array( 'type' => 'string', 'required' => true, 'label' => 'URL', 'max' => 500, 'sanitize' => static fn( $v ) => mb_substr( trim( wp_strip_all_tags( (string) $v ) ), 0, 500 ) ),
						'site_uid' => array( 'type' => 'string', 'required' => true, 'label' => 'Identificador de instalación', 'max' => 36, 'sanitize' => static fn( $v ) => strtolower( trim( (string) $v ) ) ),
						'tags'     => array( 'type' => 'tags' ),
						'notes'    => array( 'type' => 'text', 'max' => 5000 ),
					),
					'hooks'           => array(
						'validate'      => array( self::class, 'validate' ),
						'after_save'    => array( self::class, 'after_save' ),
						'format'        => array( self::class, 'format' ),
						'before_delete' => array( self::class, 'before_delete' ),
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
		add_filter( 'bxc_core_indicators', static fn( $i ) => $i + array( 'dataviewer_forms_30d' => array( 'Formularios recibidos (30 días)', self::ID ) ) );
	}

	public static function register( ModuleRegistry $r ): void {
		$r->register(
			array(
				'id'            => self::ID,
				'name'          => 'Datos de clientes',
				'version'       => BXC_DATAVIEWER_VERSION,
				'requires_core' => BXC_DATAVIEWER_REQUIRES_CORE,
				'description'   => 'Conecta los sitios con BXC DATA-LINK y consolida tráfico, formularios y actividad administrativa.',
				'icon'          => 'database',
				'route'         => 'dataviewer',
				'group'         => 'monitoring',
				'order'         => 20,
				'capabilities'  => array(
					'bxc_dataviewer_view'     => 'Ver informes de sitios conectados',
					'bxc_dataviewer_edit'     => 'Agregar, editar, sincronizar y revocar conexiones',
					'bxc_dataviewer_delete'   => 'Eliminar conexiones y su caché',
					'bxc_dataviewer_personal' => 'Ver información adicional de formularios (datos personales)',
				),
				'services'      => array( 'service' => array( 'factory' => static fn() => new Service() ) ),
				'summary'       => array( self::class, 'summary' ),
				'resolver'      => static fn( array $ids ) => self::type()->resolve( $ids, 'dataviewer' ),
				'assets'        => array( 'script' => BXC_DATAVIEWER_URL . 'assets/dataviewer.js', 'style' => BXC_DATAVIEWER_URL . 'assets/dataviewer.css' ),
			)
		);
	}

	public static function rest(): void {
		( new RecordsController( self::type(), 'dataviewer', array( 'read' => 'bxc_dataviewer_view', 'edit' => 'bxc_dataviewer_edit', 'delete' => 'bxc_dataviewer_delete' ), 'dataviewer' ) )->register();
		( new Rest() )->register();
	}

	public static function jobs(): void {
		if ( ! bxc_core()->modules()->is_active( self::ID ) ) {
			return;
		}
		$s = bxc_core_service( 'scheduler' );
		$s->register_job( 'dataviewer.dispatch', static fn() => bxc_core_service( 'dataviewer.service' )->dispatch(), 1 );
		$s->register_job(
			'dataviewer.sync',
			static function ( $args ) {
				$r = Sync::run( (int) ( $args['id'] ?? 0 ), 'auto' );
				// Error transitorio: excepción para que el planificador reintente con espera creciente.
				if ( is_wp_error( $r ) && ! empty( $r->get_error_data()['retry'] ) ) {
					throw new \RuntimeException( $r->get_error_message() );
				}
			},
			3
		);
		$s->register_job( 'dataviewer.cleanup', static fn() => Repository::cleanup(), 1 );
		add_action(
			'action_scheduler_init',
			static function () use ( $s ) {
				$s->recurring( 'dataviewer.dispatch', HOUR_IN_SECONDS );
				$s->recurring( 'dataviewer.cleanup', DAY_IN_SECONDS, array(), strtotime( 'tomorrow 04:10 UTC' ) );
			}
		);
	}

	public static function list_filters( array $f, \WP_REST_Request $r ): array {
		$c = sanitize_key( (string) $r->get_param( 'connection' ) );
		if ( isset( self::CONN[ $c ] ) ) {
			$f['meta'] = array( array( 'key' => '_bxc_dv_conn', 'value' => $c ) );
		}
		return $f;
	}

	public static function validate( array $d, ?array $current, array $input = array() ): array|\WP_Error {
		$url = untrailingslashit( trim( (string) $d['url'] ) );
		if ( ! preg_match( '#^https?://#i', $url ) || ! wp_parse_url( $url, PHP_URL_HOST ) ) {
			return new \WP_Error( 'bxc_invalid', 'Indique la URL completa del sitio (https://…).', array( 'status' => 400, 'field' => 'url' ) );
		}
		if ( ! str_starts_with( strtolower( $url ), 'https://' ) && ! Client::insecure_allowed() ) {
			return new \WP_Error( 'bxc_invalid', 'La conexión con DATA-LINK exige HTTPS.', array( 'status' => 400, 'field' => 'url' ) );
		}
		$t = SafeHttp::target( $url );
		if ( is_wp_error( $t ) && 'bxc_dns' !== $t->get_error_code() ) {
			return new \WP_Error( 'bxc_invalid', $t->get_error_message(), array( 'status' => 400, 'field' => 'url' ) );
		}
		$d['url'] = esc_url_raw( $url, array( 'http', 'https' ) );
		if ( ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', (string) $d['site_uid'] ) ) {
			return new \WP_Error( 'bxc_invalid', 'El identificador de instalación no es válido (cópielo desde Ajustes > BXC DATA-LINK del sitio).', array( 'status' => 400, 'field' => 'site_uid' ) );
		}
		self::$pending_key = null;
		$kp                = trim( (string) ( $input['keypass'] ?? '' ) );
		if ( '' !== $kp ) {
			if ( ! Client::parse( $kp ) ) {
				return new \WP_Error( 'bxc_invalid', 'La KEYPASS no tiene el formato esperado (bxcdl_…).', array( 'status' => 400, 'field' => 'keypass' ) );
			}
			self::$pending_key = $kp;
		} elseif ( ! $current ) {
			return new \WP_Error( 'bxc_invalid', 'Indique la KEYPASS generada en el sitio.', array( 'status' => 400, 'field' => 'keypass' ) );
		}
		// Un mismo sitio no se conecta dos veces.
		$dup = get_posts( array( 'post_type' => 'bxc_dlsite', 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => 1, 'post__not_in' => $current ? array( (int) $current['id'] ) : array(), 'meta_query' => array( array( 'key' => '_bxc_dv_uid', 'value' => $d['site_uid'] ) ) ) ); // phpcs:ignore
		if ( $dup ) {
			return new \WP_Error( 'bxc_invalid', 'Esta instalación ya está conectada.', array( 'status' => 409, 'field' => 'site_uid' ) );
		}
		return $d;
	}

	public static function after_save( int $id, array $rec, bool $new, ?array $prev = null ): void {
		update_post_meta( $id, '_bxc_dv_uid', $rec['site_uid'] );
		$changed = $new || ( $prev && ( $prev['url'] !== $rec['url'] || $prev['site_uid'] !== $rec['site_uid'] ) );
		if ( null !== self::$pending_key ) {
			update_post_meta( $id, '_bxc_dv_keypass', Crypto::encrypt( self::$pending_key ) );
			self::$pending_key = null;
			bxc_core_service( 'audit' )->log( self::ID, 'credential_set', 'KEYPASS actualizada (valor no registrado).', 'bxc_dlsite', $id );
			$changed = true;
		}
		if ( $changed ) {
			update_post_meta( $id, '_bxc_dv_conn', 'pending' );
			update_post_meta( $id, '_bxc_dv_failures', 0 );
			delete_post_meta( $id, '_bxc_dv_last_error' );
		}
		if ( $prev && $prev['site_uid'] !== $rec['site_uid'] ) {
			// Otra instalación: la caché anterior no corresponde.
			Repository::purge( $id );
			foreach ( array( '_bxc_dv_cursor_forms', '_bxc_dv_cursor_activity', '_bxc_dv_traffic_to', '_bxc_dv_remote', '_bxc_dv_last_sync' ) as $k ) {
				delete_post_meta( $id, $k );
			}
		}
		bxc_core_service( 'summary' )->invalidate( self::ID );
	}

	public static function before_delete( int $id, array $rec, array $opts = array() ): bool {
		Repository::purge( $id );
		return true;
	}

	public static function format( array $rec ): array {
		$id                   = (int) $rec['id'];
		$kp                   = (string) get_post_meta( $id, '_bxc_dv_keypass', true );
		$parsed               = $kp ? Client::parse( (string) Crypto::decrypt( $kp ) ) : null;
		$rec['has_keypass']   = (bool) $parsed;
		$rec['keypass_hint']  = $parsed ? 'bxcdl_' . $parsed['kid'] . '_••••' : '';
		$rec['connection']    = (string) ( get_post_meta( $id, '_bxc_dv_conn', true ) ?: 'pending' );
		$last                 = (string) get_post_meta( $id, '_bxc_dv_last_sync', true );
		$rec['last_sync_at']  = $last ? mysql2date( 'c', $last, false ) : null;
		$rec['last_error']    = (string) get_post_meta( $id, '_bxc_dv_last_error', true );
		$rec['failures']      = (int) get_post_meta( $id, '_bxc_dv_failures', true );
		$remote               = json_decode( (string) get_post_meta( $id, '_bxc_dv_remote', true ), true ) ?: array();
		$rec['remote']        = $remote ? array_intersect_key( $remote, array_flip( array( 'name', 'home', 'wp_version', 'plugin_version', 'api', 'timezone', 'collect', 'cf7_active', 'retention' ) ) ) : null;
		$rec['stale']         = 'active' === $rec['status'] && ( ! $last || strtotime( $last . ' UTC' ) < time() - 3 * HOUR_IN_SECONDS );
		return $rec;
	}

	public static function summary(): array {
		$ids  = Service::site_ids();
		$conn = 0;
		$bad  = 0;
		foreach ( $ids as $id ) {
			$c = (string) get_post_meta( $id, '_bxc_dv_conn', true );
			'connected' === $c ? ++$conn : ( in_array( $c, array( 'error', 'revoked' ), true ) ? ++$bad : null );
		}
		$from = gmdate( 'Y-m-d', time() - 29 * DAY_IN_SECONDS );
		return array(
			'count'   => count( $ids ),
			'status'  => $bad ? 'warning' : 'ok',
			'metrics' => array(
				'dataviewer_sites'     => count( $ids ),
				'dataviewer_connected' => $conn,
				'dataviewer_forms_30d' => Repository::forms_count( $ids, $from, gmdate( 'Y-m-d' ) ),
			),
		);
	}
}
