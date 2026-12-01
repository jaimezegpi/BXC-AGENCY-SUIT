<?php
namespace BXC\Stats;

use BXC\Stats\Lib\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Conexión remota de solo lectura para BXC DATA-VIEWER (sitio de la agencia).
 *
 * El administrador del sitio genera una clave (bxcst_<kid>_<secreto>) y la copia en DATA-VIEWER junto con el UID del sitio.
 * Cada petición va firmada con HMAC-SHA256 sobre METHOD\nRUTA\nQUERY_CANÓNICA\nTIMESTAMP\nNONCE\nSHA256(BODY)
 * (cabeceras X-BXC-Site, X-BXC-Key, X-BXC-Timestamp, X-BXC-Nonce, X-BXC-Signature): ventana de ±300 s, nonce de un
 * solo uso, HTTPS obligatorio, lista de IP opcional, límite por minuto y bloqueo tras fallos. La respuesta va firmada
 * con la misma clave y el nonce de la petición. El secreto se guarda cifrado y nunca viaja.
 *
 * Las operaciones se ejecutan con los permisos del usuario que generó la clave y solo se admiten lecturas
 * (lista blanca de rutas GET de bxc/v1/stats/*). Los leads (datos personales) solo si se comparten expresamente.
 * Compatible con PHP 7.4.
 */
final class Remote {
	public const NS     = 'bxc-stats/v1';
	public const ROUTE  = '/bxc-stats/v1/remote';
	public const OPTION = 'bxc_stats_remote';
	public const WINDOW = 300;

	/** Operaciones permitidas (ruta relativa a bxc/v1/stats/). El segundo valor indica si expone datos personales. */
	private const OPS = array(
		'#^meta$#'                                 => false,
		'#^overview$#'                             => false,
		'#^timeseries$#'                           => false,
		'#^breakdown$#'                            => false,
		'#^heatmap$#'                              => false,
		'#^realtime$#'                             => false,
		'#^explore$#'                              => false,
		'#^report$#'                               => false,
		'#^report/html$#'                          => false,
		'#^export$#'                               => false,
		'#^events/items$#'                         => false,
		'#^funnels/items$#'                        => false,
		'#^funnels/items/\d+/result$#'             => false,
		'#^schedules/items$#'                      => false,
		'#^schedules/items/\d+/deliveries$#'       => false,
		'#^schedules/items/\d+/preview$#'          => false,
		'#^leads$#'                                => true,
		'#^leads/export$#'                         => true,
		'#^leads/\d+$#'                            => true,
	);

	/** Durante una petición remota (para auditoría y límites). */
	public static $serving = false;

	public static function boot(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	public static function routes(): void {
		register_rest_route(
			self::NS,
			'/remote',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'handle' ),
				'permission_callback' => '__return_true', // La autenticación es la firma (verify()).
			)
		);
	}

	/* ------------------------------------------------------------------ Configuración */

	public static function config(): array {
		$c = get_option( self::OPTION, array() );
		$c = is_array( $c ) ? $c : array();
		return $c + array(
			'enabled'     => false,
			'uid'         => '',
			'kid'         => '',
			'secret'      => '',
			'user_id'     => 0,
			'leads'       => false,
			'allowed_ips' => '',
			'created_at'  => '',
			'last_at'     => '',
			'last_ip'     => '',
			'last_op'     => '',
		);
	}

	private static function save( array $c ): void {
		update_option( self::OPTION, $c, false );
	}

	/** Estado para la interfaz (sin secretos). */
	public static function status(): array {
		$c = self::config();
		$u = $c['user_id'] ? get_userdata( (int) $c['user_id'] ) : null;
		return array(
			'enabled'     => (bool) $c['enabled'],
			'uid'         => self::uid(),
			'url'         => home_url( '/' ),
			'has_key'     => '' !== $c['kid'],
			'kid'         => $c['kid'],
			'user'        => $u ? $u->display_name : '',
			'leads'       => (bool) $c['leads'],
			'allowed_ips' => (string) $c['allowed_ips'],
			'created_at'  => $c['created_at'],
			'last_at'     => $c['last_at'],
			'last_ip'     => $c['last_ip'],
			'https'       => 0 === strpos( home_url( '/' ), 'https://' ) || self::insecure_allowed(),
		);
	}

	public static function uid(): string {
		$c = self::config();
		if ( '' === $c['uid'] ) {
			$c['uid'] = 'st-' . bin2hex( random_bytes( 8 ) );
			self::save( $c );
		}
		return $c['uid'];
	}

	/** Genera (o rota) la clave. Devuelve la clave completa: solo se muestra una vez. */
	public static function generate( int $user_id ): string {
		$c            = self::config();
		$c['uid']     = self::uid();
		$c['kid']     = bin2hex( random_bytes( 4 ) );
		$secret       = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
		$c['secret']  = Crypto::encrypt( $secret );
		$c['user_id'] = $user_id;
		$c['enabled'] = true;
		$c['created_at'] = gmdate( 'c' );
		self::save( $c );
		Host::audit( 'stats', 'remote.key', 'Clave de conexión con DATA-VIEWER generada', 'stats_remote', $c['kid'] );
		return 'bxcst_' . $c['kid'] . '_' . $secret;
	}

	public static function revoke(): void {
		$c = self::config();
		if ( '' !== $c['kid'] ) {
			Host::audit( 'stats', 'remote.revoke', 'Clave de conexión con DATA-VIEWER revocada', 'stats_remote', $c['kid'] );
		}
		$c['kid']     = '';
		$c['secret']  = '';
		$c['enabled'] = false;
		self::save( $c );
	}

	public static function update( array $in ): array {
		$c = self::config();
		if ( array_key_exists( 'enabled', $in ) ) {
			$c['enabled'] = (bool) $in['enabled'] && '' !== $c['kid'];
		}
		if ( array_key_exists( 'leads', $in ) ) {
			$c['leads'] = (bool) $in['leads'];
		}
		if ( array_key_exists( 'allowed_ips', $in ) ) {
			$ips              = preg_split( '/[\s,]+/', (string) $in['allowed_ips'] );
			$ips              = array_filter( array_map( 'trim', (array) $ips ), static function ( $ip ) {
				return (bool) filter_var( $ip, FILTER_VALIDATE_IP );
			} );
			$c['allowed_ips'] = implode( ', ', array_unique( $ips ) );
		}
		self::save( $c );
		Host::audit( 'stats', 'remote.settings', 'Ajustes de conexión con DATA-VIEWER actualizados', 'stats_remote', $c['kid'], array( 'enabled' => $c['enabled'], 'leads' => $c['leads'] ) );
		return self::status();
	}

	/* ------------------------------------------------------------------ Verificación */

	public static function insecure_allowed(): bool {
		return (bool) apply_filters( 'bxc_stats_remote_allow_http', defined( 'BXC_STATS_REMOTE_ALLOW_HTTP' ) && BXC_STATS_REMOTE_ALLOW_HTTP );
	}

	public static function client_ip(): string {
		$ip = (string) apply_filters( 'bxc_stats_remote_client_ip', (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ); // phpcs:ignore
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	public static function canonical_query( array $params ): string {
		unset( $params['rest_route'] );
		ksort( $params );
		$parts = array();
		foreach ( $params as $k => $v ) {
			if ( is_array( $v ) ) {
				continue;
			}
			$parts[] = rawurlencode( (string) $k ) . '=' . rawurlencode( (string) $v );
		}
		return implode( '&', $parts );
	}

	public static function string_to_sign( string $method, string $route, string $query, string $ts, string $nonce, string $body ): string {
		return strtoupper( $method ) . "\n" . $route . "\n" . $query . "\n" . $ts . "\n" . $nonce . "\n" . hash( 'sha256', $body );
	}

	private static function hit( string $bucket, int $limit ): bool {
		$k = 'bxc_stats_rrl_' . md5( $bucket . '|' . floor( time() / 60 ) );
		$n = (int) get_transient( $k );
		if ( $n >= $limit ) {
			return false;
		}
		set_transient( $k, $n + 1, 65 );
		return true;
	}

	private static function fail( string $ip ): void {
		$k = 'bxc_stats_rfail_' . md5( $ip );
		set_transient( $k, (int) get_transient( $k ) + 1, 15 * MINUTE_IN_SECONDS );
	}

	/**
	 * @return array|\WP_Error Credenciales verificadas (secret, nonce) o error genérico.
	 */
	public static function verify( \WP_REST_Request $r ) {
		$ip   = self::client_ip();
		$deny = static function ( string $reason, int $status = 401 ) use ( $ip ) {
			if ( 401 === $status ) {
				self::fail( $ip );
			}
			do_action( 'bxc_stats_remote_denied', $reason, $ip );
			$msg = 429 === $status ? 'Demasiadas solicitudes.' : ( 403 === $status ? 'Acceso no permitido.' : 'Autenticación no válida.' );
			return new \WP_Error( 429 === $status ? 'bxc_stats_rate' : ( 403 === $status ? 'bxc_stats_forbidden' : 'bxc_stats_auth' ), $msg, array( 'status' => $status ) );
		};
		$c = self::config();
		if ( ! $c['enabled'] || '' === $c['kid'] ) {
			return new \WP_Error( 'bxc_stats_remote_off', 'La conexión remota está desactivada.', array( 'status' => 404 ) );
		}
		if ( (int) get_transient( 'bxc_stats_rfail_' . md5( $ip ) ) >= 10 ) {
			return $deny( 'locked', 429 );
		}
		if ( ! self::hit( 'remote|' . $ip, (int) apply_filters( 'bxc_stats_remote_rate_limit', 240 ) ) ) {
			return $deny( 'rate_limited', 429 );
		}
		if ( ! is_ssl() && ! self::insecure_allowed() ) {
			return $deny( 'https_required', 403 );
		}
		$allowed = array_filter( array_map( 'trim', explode( ',', (string) $c['allowed_ips'] ) ) );
		if ( $allowed && ! in_array( $ip, $allowed, true ) ) {
			return $deny( 'ip_not_allowed', 403 );
		}
		$site  = (string) $r->get_header( 'x_bxc_site' );
		$kid   = (string) $r->get_header( 'x_bxc_key' );
		$ts    = (string) $r->get_header( 'x_bxc_timestamp' );
		$nonce = (string) $r->get_header( 'x_bxc_nonce' );
		$sig   = strtolower( (string) $r->get_header( 'x_bxc_signature' ) );
		if ( '' === $site || '' === $kid || '' === $ts || '' === $nonce || '' === $sig ) {
			return $deny( 'missing_headers' );
		}
		if ( ! hash_equals( self::uid(), $site ) || ! hash_equals( (string) $c['kid'], $kid ) ) {
			return $deny( 'bad_key' );
		}
		if ( ! ctype_digit( $ts ) || abs( time() - (int) $ts ) > self::WINDOW ) {
			return $deny( 'bad_timestamp' );
		}
		if ( ! preg_match( '/^[A-Za-z0-9]{32,64}$/', $nonce ) || ! preg_match( '/^[0-9a-f]{64}$/', $sig ) ) {
			return $deny( 'bad_format' );
		}
		$secret = Crypto::decrypt( (string) $c['secret'] );
		if ( null === $secret ) {
			return $deny( 'bad_secret' );
		}
		$expected = hash_hmac( 'sha256', self::string_to_sign( $r->get_method(), self::ROUTE, self::canonical_query( $r->get_query_params() ), $ts, $nonce, (string) $r->get_body() ), $secret );
		if ( ! hash_equals( $expected, $sig ) ) {
			return $deny( 'bad_signature' );
		}
		global $wpdb;
		$t  = Installer::t( 'nonces' );
		$ok = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $t (nonce, created_at) VALUES (%s, %d)", hash( 'sha256', $kid . '|' . $nonce ), time() ) ); // phpcs:ignore
		if ( 1 !== (int) $ok ) {
			return $deny( 'replay' );
		}
		if ( 1 === wp_rand( 1, 50 ) ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE created_at < %d", time() - 2 * self::WINDOW ) ); // phpcs:ignore
		}
		return array( 'secret' => $secret, 'nonce' => $nonce, 'config' => $c );
	}

	/** Respuesta firmada con la clave y el nonce de la petición. */
	public static function signed( array $data, array $auth, int $status = 200 ): \WP_REST_Response {
		$payload = (string) wp_json_encode( $data );
		$ts      = (string) time();
		$res     = new \WP_REST_Response(
			array(
				'payload'   => $payload,
				'timestamp' => $ts,
				'signature' => hash_hmac( 'sha256', $auth['nonce'] . "\n" . $ts . "\n" . $payload, $auth['secret'] ),
			),
			$status
		);
		$res->header( 'Cache-Control', 'no-store, private' );
		$res->header( 'X-Robots-Tag', 'noindex' );
		return $res;
	}

	/* ------------------------------------------------------------------ Atención de peticiones */

	/** @return \WP_REST_Response|\WP_Error */
	public static function handle( \WP_REST_Request $r ) {
		$auth = self::verify( $r );
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}
		$c      = $auth['config'];
		$params = $r->get_query_params();
		$op     = trim( (string) ( $params['op'] ?? '' ), '/' );
		unset( $params['op'], $params['rest_route'], $params['_wpnonce'] );
		if ( time() - (int) strtotime( (string) $c['last_at'] ) > 60 || $c['last_ip'] !== self::client_ip() ) {
			$c['last_at'] = gmdate( 'c' );
			$c['last_ip'] = self::client_ip();
			$c['last_op'] = substr( $op, 0, 60 );
			self::save( $c );
		}
		return self::signed( self::dispatch( $op, $params, $c ), $auth );
	}

	/**
	 * Ejecuta una operación permitida como el usuario dueño de la clave.
	 * @return array {status:int, data?:mixed, raw?:{b64,mime,filename,inline}, error?:{code,message}}
	 */
	public static function dispatch( string $op, array $params, ?array $c = null ): array {
		$c = $c ?? self::config();
		if ( 'ping' === $op ) {
			return array(
				'status' => 200,
				'data'   => array(
					'name'     => (string) get_bloginfo( 'name' ),
					'url'      => home_url( '/' ),
					'version'  => BXC_STATS_VERSION,
					'core'     => Host::core(),
					'leads'    => (bool) $c['leads'],
					'timezone' => wp_timezone_string(),
					'tracking' => (bool) Settings::get( 'tracking' ),
				),
			);
		}
		$personal = null;
		foreach ( self::OPS as $re => $p ) {
			if ( preg_match( $re, $op ) ) {
				$personal = $p;
				break;
			}
		}
		if ( null === $personal ) {
			return self::error( 404, 'bxc_stats_op', 'Operación no disponible.' );
		}
		if ( $personal && ! $c['leads'] ) {
			return self::error( 403, 'bxc_stats_leads_private', 'El sitio no comparte sus leads con DATA-VIEWER.' );
		}
		$user = $c['user_id'] ? get_userdata( (int) $c['user_id'] ) : null;
		if ( ! $user || ! user_can( $user, 'bxc_stats_view' ) ) {
			return self::error( 403, 'bxc_stats_owner', 'El usuario que generó la clave ya no existe o no tiene permisos en STATS. Genere una clave nueva.' );
		}
		$prev = get_current_user_id();
		wp_set_current_user( $user->ID );
		self::$serving = true;
		try {
			$req = new \WP_REST_Request( 'GET', '/bxc/v1/stats/' . $op );
			$req->set_query_params( $params );
			$res = rest_do_request( $req );
		} finally {
			self::$serving = false;
			wp_set_current_user( $prev );
		}
		$status = (int) $res->get_status();
		$data   = $res->get_data();
		if ( $status >= 400 ) {
			$code = is_array( $data ) ? (string) ( $data['code'] ?? 'bxc_stats_error' ) : 'bxc_stats_error';
			$msg  = is_array( $data ) ? (string) ( $data['message'] ?? 'Error.' ) : 'Error.';
			if ( 403 === $status ) {
				$msg = 'El usuario que generó la clave no tiene permiso para esta operación en el sitio (' . $msg . ')';
			}
			return self::error( $status, $code, $msg );
		}
		$h = $res->get_headers();
		if ( ! empty( $h['X-BXC-Raw'] ) && is_string( $data ) ) {
			$disp     = (string) ( $h['Content-Disposition'] ?? '' );
			$filename = preg_match( '/filename="([^"]*)"/', $disp, $m ) ? $m[1] : '';
			return array(
				'status' => $status,
				'raw'    => array(
					'b64'      => base64_encode( $data ),
					'mime'     => (string) ( $h['Content-Type'] ?? 'application/octet-stream' ),
					'filename' => $filename,
					'inline'   => 0 === strpos( $disp, 'inline' ) || '' === $disp,
				),
			);
		}
		return array( 'status' => $status, 'data' => $data );
	}

	private static function error( int $status, string $code, string $message ): array {
		return array( 'status' => $status, 'error' => array( 'code' => $code, 'message' => $message ) );
	}
}
