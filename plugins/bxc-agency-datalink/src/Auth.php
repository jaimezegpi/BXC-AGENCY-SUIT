<?php
namespace BXC\DataLink;

defined( 'ABSPATH' ) || exit;

/**
 * Autenticación de DATA-VIEWER (HMAC-SHA256).
 *
 * Cadena firmada: METHOD\nRUTA\nQUERY_CANÓNICA\nTIMESTAMP\nNONCE\nSHA256(BODY)
 * Cabeceras: X-BXC-Site, X-BXC-Key (kid), X-BXC-Timestamp, X-BXC-Nonce, X-BXC-Signature (hex).
 * Ventana de ±300 s, nonce de un solo uso (tabla), HTTPS obligatorio, lista de IP opcional,
 * límite de solicitudes y bloqueo temporal tras fallos. La respuesta se firma con la misma clave
 * y el nonce de la petición (el visor verifica el origen de los datos).
 */
final class Auth {
	public const WINDOW = 300;

	public static function client_ip(): string {
		$ip = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ); // phpcs:ignore
		$ip = (string) apply_filters( 'bxc_datalink_client_ip', $ip );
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

	public static function insecure_allowed(): bool {
		return (bool) apply_filters( 'bxc_datalink_allow_insecure', defined( 'BXC_DATALINK_ALLOW_HTTP' ) && BXC_DATALINK_ALLOW_HTTP );
	}

	/** Contador por ventana fija. */
	public static function hit( string $bucket, int $limit, int $window = 60 ): bool {
		$k = 'bxc_dl_rl_' . md5( $bucket . '|' . floor( time() / $window ) );
		$n = (int) get_transient( $k );
		if ( $n >= $limit ) {
			return false;
		}
		set_transient( $k, $n + 1, $window + 5 );
		return true;
	}

	private static function failures( string $ip ): int {
		return (int) get_transient( 'bxc_dl_fail_' . md5( $ip ) );
	}

	private static function fail( string $ip ): void {
		$k = 'bxc_dl_fail_' . md5( $ip );
		set_transient( $k, (int) get_transient( $k ) + 1, 15 * MINUTE_IN_SECONDS );
	}

	public static function log( string $result, string $endpoint, string $kid = '', string $method = 'GET' ): void {
		global $wpdb;
		$wpdb->insert( Installer::t( 'log' ), array( 'created_at' => current_time( 'mysql', true ), 'ip' => self::client_ip(), 'method' => substr( $method, 0, 8 ), 'endpoint' => substr( $endpoint, 0, 100 ), 'kid' => substr( $kid, 0, 16 ), 'result' => substr( $result, 0, 30 ) ) );
	}

	/**
	 * Verifica la petición. Devuelve el kid autenticado o WP_Error (sin detalles que ayuden a un atacante).
	 *
	 * @return array|\WP_Error
	 */
	public static function verify( \WP_REST_Request $r ) {
		$ip    = self::client_ip();
		$route = $r->get_route();
		$deny  = static function ( string $reason, int $status = 401, string $kid = '' ) use ( $ip, $route, $r ) {
			self::log( $reason, $route, $kid, $r->get_method() );
			if ( 401 === $status ) {
				self::fail( $ip );
			}
			$msg = 429 === $status ? 'Demasiadas solicitudes.' : ( 403 === $status ? 'Acceso no permitido.' : 'Autenticación no válida.' );
			return new \WP_Error( 'bxc_dl_' . ( 429 === $status ? 'rate' : ( 403 === $status ? 'forbidden' : 'auth' ) ), $msg, array( 'status' => $status ) );
		};
		if ( self::failures( $ip ) >= 10 ) {
			return $deny( 'locked', 429 );
		}
		if ( ! self::hit( 'api|' . $ip, (int) Settings::get( 'rate_limit' ) ) ) {
			return $deny( 'rate_limited', 429 );
		}
		if ( ! is_ssl() && ! self::insecure_allowed() ) {
			return $deny( 'https_required', 403 );
		}
		$allowed = array_filter( array_map( 'trim', explode( ',', (string) Settings::get( 'allowed_ips' ) ) ) );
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
		if ( ! hash_equals( Keys::site_id(), $site ) ) {
			return $deny( 'bad_site', 401, $kid );
		}
		if ( ! ctype_digit( $ts ) || abs( time() - (int) $ts ) > self::WINDOW ) {
			return $deny( 'bad_timestamp', 401, $kid );
		}
		if ( ! preg_match( '/^[A-Za-z0-9]{32,64}$/', $nonce ) || ! preg_match( '/^[0-9a-f]{64}$/', $sig ) ) {
			return $deny( 'bad_format', 401, $kid );
		}
		$secret = preg_match( '/^[0-9a-f]{8}$/', $kid ) ? Keys::secret_for( $kid ) : null;
		if ( null === $secret ) {
			return $deny( 'bad_key', 401, $kid );
		}
		$expected = hash_hmac( 'sha256', self::string_to_sign( $r->get_method(), $route, self::canonical_query( $r->get_query_params() ), $ts, $nonce, (string) $r->get_body() ), $secret );
		if ( ! hash_equals( $expected, $sig ) ) {
			return $deny( 'bad_signature', 401, $kid );
		}
		global $wpdb;
		// Inserción atómica: si el nonce ya existe, es un replay.
		$ok = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . Installer::t( 'nonces' ) . ' (nonce, created_at) VALUES (%s, %d)', hash( 'sha256', $kid . '|' . $nonce ), time() ) ); // phpcs:ignore
		if ( 1 !== (int) $ok ) {
			return $deny( 'replay', 401, $kid );
		}
		Keys::touch( $kid );
		self::log( 'ok', $route, $kid, $r->get_method() );
		return array( 'kid' => $kid, 'secret' => $secret, 'nonce' => $nonce );
	}

	/** Respuesta firmada: el visor valida la firma antes de usar los datos. */
	public static function signed( array $data, array $auth ): \WP_REST_Response {
		$payload = (string) wp_json_encode( $data );
		$ts      = (string) time();
		$res     = new \WP_REST_Response(
			array(
				'payload'   => $payload,
				'timestamp' => $ts,
				'signature' => hash_hmac( 'sha256', $auth['nonce'] . "\n" . $ts . "\n" . $payload, $auth['secret'] ),
			)
		);
		$res->header( 'Cache-Control', 'no-store, private' );
		$res->header( 'X-Robots-Tag', 'noindex' );
		return $res;
	}
}
