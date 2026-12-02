<?php
namespace BXC\DataViewer;

use BXC\Core\Modules\ModuleRegistry;
use BXC\Core\Records\RecordsController;
use BXC\Core\Records\RecordType;
use BXC\Core\Security\Crypto;
use BXC\Core\Url\SafeHttp;

defined( 'ABSPATH' ) || exit;

/**
 * BXC-AGENCY-DATA-VIEWER 2.0: sitios con BXC STATS conectados (CPT bxc_dlsite).
 *
 * Cada conexión apunta al STATS de un sitio de cliente (fuente «remote», API firmada) o al STATS de este mismo sitio
 * (fuente «local»). Los datos se consultan en vivo, con caché breve, y se muestran con la misma interfaz de STATS
 * en solo lectura. La clave se recibe solo al crear/editar, se guarda cifrada y nunca se devuelve.
 */
final class Module {
	public const ID       = 'dataviewer';
	public const STATUSES = array( 'active' => 'Activa', 'disabled' => 'Desactivada', 'archived' => 'Archivada' );
	public const SOURCES  = array( 'remote' => 'Sitio remoto (clave de STATS)', 'local' => 'Este sitio (STATS local)' );
	public const CONN     = array( 'pending' => 'Sin comprobar', 'connected' => 'Conectado', 'error' => 'Error de conexión', 'revoked' => 'Sin credencial' );
	private static ?RecordType $type = null;
	/** Clave pendiente de guardar (entre validate y after_save). */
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
						'source'   => array( 'type' => 'enum', 'options' => self::SOURCES, 'default' => 'remote', 'label' => 'Origen' ),
						'url'      => array( 'type' => 'string', 'label' => 'URL', 'max' => 500, 'sanitize' => static fn( $v ) => mb_substr( trim( wp_strip_all_tags( (string) $v ) ), 0, 500 ) ),
						'site_uid' => array( 'type' => 'string', 'label' => 'UID del sitio', 'max' => 40, 'sanitize' => static fn( $v ) => strtolower( trim( (string) $v ) ) ),
						'tags'     => array( 'type' => 'tags' ),
						'notes'    => array( 'type' => 'text', 'max' => 5000 ),
					),
					'hooks'           => array(
						'validate'   => array( self::class, 'validate' ),
						'after_save' => array( self::class, 'after_save' ),
						'format'     => array( self::class, 'format' ),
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
		add_filter(
			'bxc_core_indicators',
			static fn( $i ) => $i + array(
				'dataviewer_sessions_30d'    => array( 'Sesiones de sitios conectados (30 días)', self::ID ),
				'dataviewer_conversions_30d' => array( 'Conversiones de sitios conectados (30 días)', self::ID ),
			)
		);
	}

	public static function register( ModuleRegistry $r ): void {
		$r->register(
			array(
				'id'            => self::ID,
				'name'          => 'Datos de clientes',
				'version'       => BXC_DATAVIEWER_VERSION,
				'requires_core' => BXC_DATAVIEWER_REQUIRES_CORE,
				'description'   => 'Conecta el STATS de los sitios de clientes y muestra, en solo lectura, todo lo que mide: tráfico, adquisición, eventos, embudos, leads, informes y envíos.',
				'icon'          => 'database',
				'route'         => 'dataviewer',
				'group'         => 'monitoring',
				'order'         => 20,
				'capabilities'  => array(
					'bxc_dataviewer_view'     => 'Ver las estadísticas de los sitios conectados',
					'bxc_dataviewer_edit'     => 'Agregar, editar, comprobar y revocar conexiones',
					'bxc_dataviewer_delete'   => 'Eliminar conexiones',
					'bxc_dataviewer_personal' => 'Ver leads de los sitios conectados (datos personales)',
				),
				'services'      => array( 'service' => array( 'factory' => static fn() => new Service() ) ),
				'summary'       => array( self::class, 'summary' ),
				'resolver'      => static fn( array $ids ) => self::type()->resolve( $ids, 'dataviewer' ),
				'assets'        => array(
					'lib'       => BXC_DATAVIEWER_URL . 'assets/stats-ui.js',
					'lib_style' => BXC_DATAVIEWER_URL . 'assets/stats.css',
					'script'    => BXC_DATAVIEWER_URL . 'assets/dataviewer.js',
					'style'     => BXC_DATAVIEWER_URL . 'assets/dataviewer.css',
				),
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
		$s->register_job( 'dataviewer.check', static fn() => bxc_core_service( 'dataviewer.service' )->check_all(), 1 );
		add_action(
			'action_scheduler_init',
			static function () use ( $s ) {
				$s->recurring( 'dataviewer.check', HOUR_IN_SECONDS );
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
		self::$pending_key = null;
		$source            = isset( self::SOURCES[ $d['source'] ?? '' ] ) ? $d['source'] : 'remote';
		$d['source']       = $source;
		$exclude           = $current ? array( (int) $current['id'] ) : array();
		if ( 'local' === $source ) {
			if ( ! Client::local_available() ) {
				return new \WP_Error( 'bxc_invalid', 'STATS no está activo en este sitio: no se puede usar el origen local.', array( 'status' => 400, 'field' => 'source' ) );
			}
			$d['url']      = home_url( '/' );
			$d['site_uid'] = 'local';
			if ( self::find( array( array( 'key' => '_bxc_dv_uid', 'value' => 'local' ) ), $exclude ) ) {
				return new \WP_Error( 'bxc_invalid', 'Este sitio ya está conectado como origen local.', array( 'status' => 409, 'field' => 'source' ) );
			}
			return $d;
		}
		$url = untrailingslashit( trim( (string) $d['url'] ) );
		if ( ! preg_match( '#^https?://#i', $url ) || ! wp_parse_url( $url, PHP_URL_HOST ) ) {
			return new \WP_Error( 'bxc_invalid', 'Indique la URL completa del sitio (https://…).', array( 'status' => 400, 'field' => 'url' ) );
		}
		if ( ! str_starts_with( strtolower( $url ), 'https://' ) && ! Client::insecure_allowed() ) {
			return new \WP_Error( 'bxc_invalid', 'La conexión con STATS exige HTTPS.', array( 'status' => 400, 'field' => 'url' ) );
		}
		$t = SafeHttp::target( $url );
		if ( is_wp_error( $t ) && 'bxc_dns' !== $t->get_error_code() ) {
			return new \WP_Error( 'bxc_invalid', $t->get_error_message(), array( 'status' => 400, 'field' => 'url' ) );
		}
		$d['url'] = esc_url_raw( $url, array( 'http', 'https' ) );
		if ( ! preg_match( '/^st-[0-9a-f]{16}$/', (string) $d['site_uid'] ) ) {
			return new \WP_Error( 'bxc_invalid', 'El UID del sitio no es válido (cópielo desde Estadísticas > Ajustes > Conexión con DATA-VIEWER del sitio).', array( 'status' => 400, 'field' => 'site_uid' ) );
		}
		$kp = trim( (string) ( $input['keypass'] ?? '' ) );
		if ( '' !== $kp ) {
			if ( ! Client::parse( $kp ) ) {
				return new \WP_Error( 'bxc_invalid', 'La clave no tiene el formato esperado (bxcst_…).', array( 'status' => 400, 'field' => 'keypass' ) );
			}
			self::$pending_key = $kp;
		} elseif ( ! $current ) {
			return new \WP_Error( 'bxc_invalid', 'Indique la clave generada en el STATS del sitio.', array( 'status' => 400, 'field' => 'keypass' ) );
		}
		if ( self::find( array( array( 'key' => '_bxc_dv_uid', 'value' => $d['site_uid'] ) ), $exclude ) ) {
			return new \WP_Error( 'bxc_invalid', 'Este sitio ya está conectado.', array( 'status' => 409, 'field' => 'site_uid' ) );
		}
		return $d;
	}

	private static function find( array $mq, array $exclude ): bool {
		return (bool) get_posts( array( 'post_type' => 'bxc_dlsite', 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => 1, 'post__not_in' => $exclude, 'meta_query' => $mq ) ); // phpcs:ignore
	}

	/** Clave descifrada ('' si no hay). */
	public static function keypass( int $id ): string {
		$kp = (string) get_post_meta( $id, '_bxc_dv_keypass', true );
		return $kp ? (string) Crypto::decrypt( $kp ) : '';
	}

	public static function after_save( int $id, array $rec, bool $new, ?array $prev = null ): void {
		update_post_meta( $id, '_bxc_dv_uid', $rec['site_uid'] );
		$changed = $new || ( $prev && ( $prev['url'] !== $rec['url'] || $prev['site_uid'] !== $rec['site_uid'] || ( $prev['source'] ?? 'remote' ) !== $rec['source'] ) );
		if ( null !== self::$pending_key ) {
			update_post_meta( $id, '_bxc_dv_keypass', Crypto::encrypt( self::$pending_key ) );
			self::$pending_key = null;
			bxc_core_service( 'audit' )->log( self::ID, 'credential_set', 'Clave de STATS actualizada (valor no registrado).', 'bxc_dlsite', $id );
			$changed = true;
		}
		if ( 'local' === $rec['source'] ) {
			delete_post_meta( $id, '_bxc_dv_keypass' );
		}
		if ( $changed ) {
			update_post_meta( $id, '_bxc_dv_conn', 'pending' );
			update_post_meta( $id, '_bxc_dv_failures', 0 );
			delete_post_meta( $id, '_bxc_dv_last_error' );
			delete_post_meta( $id, '_bxc_dv_overview' );
			Service::flush( $id );
		}
		bxc_core_service( 'summary' )->invalidate( self::ID );
	}

	public static function format( array $rec ): array {
		$id                  = (int) $rec['id'];
		$rec['source']       = $rec['source'] ?: 'remote';
		$parsed              = 'remote' === $rec['source'] ? Client::parse( self::keypass( $id ) ) : null;
		$rec['has_keypass']  = 'local' === $rec['source'] || (bool) $parsed;
		$rec['keypass_hint'] = $parsed ? 'bxcst_' . $parsed['kid'] . '_••••' : '';
		$rec['connection']   = (string) ( get_post_meta( $id, '_bxc_dv_conn', true ) ?: 'pending' );
		$last                = (string) get_post_meta( $id, '_bxc_dv_last_check', true );
		$rec['last_check_at'] = $last ? mysql2date( 'c', $last, false ) : null;
		$rec['last_error']   = (string) get_post_meta( $id, '_bxc_dv_last_error', true );
		$rec['failures']     = (int) get_post_meta( $id, '_bxc_dv_failures', true );
		$remote              = json_decode( (string) get_post_meta( $id, '_bxc_dv_remote', true ), true ) ?: array();
		$rec['remote']       = $remote ? array_intersect_key( $remote, array_flip( array( 'name', 'url', 'version', 'core', 'leads', 'timezone', 'tracking' ) ) ) : null;
		$rec['legacy']       = 'remote' === $rec['source'] && '' !== $rec['site_uid'] && ! preg_match( '/^st-[0-9a-f]{16}$/', (string) $rec['site_uid'] );
		return $rec;
	}

	public static function summary(): array {
		$ids  = Service::site_ids();
		$conn = 0;
		$bad  = 0;
		$ses  = 0;
		$cnv  = 0;
		foreach ( $ids as $id ) {
			$c = (string) get_post_meta( $id, '_bxc_dv_conn', true );
			'connected' === $c ? ++$conn : ( in_array( $c, array( 'error', 'revoked' ), true ) ? ++$bad : null );
			$ov   = Service::cached_overview( $id );
			$ses += (int) ( $ov['sessions'] ?? 0 );
			$cnv += (int) ( $ov['conversions'] ?? 0 );
		}
		return array(
			'count'   => count( $ids ),
			'status'  => $bad ? 'warning' : 'ok',
			'metrics' => array(
				'dataviewer_sites'           => count( $ids ),
				'dataviewer_connected'       => $conn,
				'dataviewer_sessions_30d'    => $ses,
				'dataviewer_conversions_30d' => $cnv,
			),
		);
	}
}
