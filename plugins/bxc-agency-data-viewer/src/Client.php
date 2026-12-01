<?php
namespace BXC\DataViewer;

use BXC\Core\Url\SafeHttp;

defined( 'ABSPATH' ) || exit;

/**
 * Cliente de la API remota de BXC STATS (bxc-stats/v1/remote) y acceso al STATS local.
 *
 * Firma: HMAC-SHA256(secreto, METHOD\nRUTA\nQUERY\nTIMESTAMP\nNONCE\nSHA256(BODY)); el secreto nunca viaja.
 * La respuesta debe venir firmada con el mismo nonce: se descarta si la firma no coincide.
 * Resultado normalizado: { status, data } | { status, raw: { b64, mime, filename, inline } } | { status, error: { code, message } }.
 */
final class Client {
	public const ROUTE = '/bxc-stats/v1/remote';

	/** @return array{kid:string,secret:string}|null */
	public static function parse( string $keypass ): ?array {
		if ( preg_match( '/^bxcst_([0-9a-f]{8})_([A-Za-z0-9\-_]{43})$/', trim( $keypass ), $m ) ) {
			return array( 'kid' => $m[1], 'secret' => $m[2] );
		}
		return null;
	}

	public static function insecure_allowed(): bool {
		return (bool) apply_filters( 'bxc_dataviewer_allow_http', false );
	}

	/** STATS activo en este mismo sitio (fuente «local»). */
	public static function local_available(): bool {
		return bxc_core()->modules()->is_active( 'stats' );
	}

	/**
	 * @param array{source:string,url:string,site_uid:string,keypass:string} $conn
	 * @return array|\WP_Error Error de transporte, autenticación o formato; si no, el resultado normalizado.
	 */
	public static function call( array $conn, string $op, array $params = array() ) {
		return 'local' === ( $conn['source'] ?? 'remote' ) ? self::local( $op, $params ) : self::remote( $conn, $op, $params );
	}

	/** STATS del mismo sitio: misma API, con los permisos del usuario actual. */
	public static function local( string $op, array $params = array() ): array|\WP_Error {
		if ( ! self::local_available() ) {
			return new \WP_Error( 'bxc_dv_local', 'STATS no está activo en este sitio.', array( 'status' => 409 ) );
		}
		if ( 'ping' === $op ) {
			return array( 'status' => 200, 'data' => array( 'name' => (string) get_bloginfo( 'name' ), 'url' => home_url( '/' ), 'version' => defined( 'BXC_STATS_VERSION' ) ? BXC_STATS_VERSION : '', 'core' => true, 'leads' => true, 'timezone' => wp_timezone_string(), 'tracking' => true ) );
		}
		$req = new \WP_REST_Request( 'GET', '/bxc/v1/stats/' . ltrim( $op, '/' ) );
		$req->set_query_params( $params );
		$res    = rest_do_request( $req );
		$status = (int) $res->get_status();
		$data   = $res->get_data();
		if ( $status >= 400 ) {
			return array( 'status' => $status, 'error' => array( 'code' => (string) ( $data['code'] ?? 'bxc_error' ), 'message' => (string) ( $data['message'] ?? 'Error.' ) ) );
		}
		$h = $res->get_headers();
		if ( ! empty( $h['X-BXC-Raw'] ) && is_string( $data ) ) {
			$disp = (string) ( $h['Content-Disposition'] ?? '' );
			return array( 'status' => $status, 'raw' => array( 'b64' => base64_encode( $data ), 'mime' => (string) ( $h['Content-Type'] ?? 'application/octet-stream' ), 'filename' => preg_match( '/filename="([^"]*)"/', $disp, $m ) ? $m[1] : '', 'inline' => '' === $disp || str_starts_with( $disp, 'inline' ) ) );
		}
		return array( 'status' => $status, 'data' => $data );
	}

	public static function remote( array $conn, string $op, array $params = array() ): array|\WP_Error {
		$k = self::parse( (string) $conn['keypass'] );
		if ( ! $k ) {
			return new \WP_Error( 'bxc_dv_keypass', 'Clave de conexión no configurada o con formato no válido.', array( 'status' => 409 ) );
		}
		$base = untrailingslashit( (string) $conn['url'] );
		if ( ! preg_match( '#^https://#i', $base ) && ! self::insecure_allowed() ) {
			return new \WP_Error( 'bxc_dv_https', 'La conexión con STATS requiere HTTPS.', array( 'status' => 400 ) );
		}
		$query = array( 'op' => $op );
		foreach ( $params as $qk => $qv ) {
			if ( is_scalar( $qv ) && '' !== (string) $qv && ! in_array( $qk, array( 'op', 'rest_route', '_wpnonce' ), true ) ) {
				$query[ (string) $qk ] = is_bool( $qv ) ? ( $qv ? '1' : '0' ) : (string) $qv;
			}
		}
		ksort( $query );
		$parts = array();
		foreach ( $query as $qk => $qv ) {
			$parts[] = rawurlencode( (string) $qk ) . '=' . rawurlencode( (string) $qv );
		}
		$qs    = implode( '&', $parts );
		$ts    = (string) time();
		$nonce = bin2hex( random_bytes( 16 ) );
		$sig   = hash_hmac( 'sha256', "GET\n" . self::ROUTE . "\n{$qs}\n{$ts}\n{$nonce}\n" . hash( 'sha256', '' ), $k['secret'] );
		// rest_route funciona con y sin enlaces permanentes.
		$res = SafeHttp::request(
			$base . '/?rest_route=' . rawurlencode( self::ROUTE ) . '&' . $qs,
			array(
				'timeout'       => 30,
				'max_redirects' => 0,
				'max_bytes'     => 24 * MB_IN_BYTES,
				'user_agent'    => 'BXC-Agency-DATA-VIEWER/' . BXC_DATAVIEWER_VERSION,
				'headers'       => array(
					'Accept'          => 'application/json',
					'X-BXC-Site'      => (string) $conn['site_uid'],
					'X-BXC-Key'       => $k['kid'],
					'X-BXC-Timestamp' => $ts,
					'X-BXC-Nonce'     => $nonce,
					'X-BXC-Signature' => $sig,
				),
			)
		);
		if ( ! $res['ok'] && ! $res['status'] ) {
			return new \WP_Error( 'bxc_dv_unreachable', 'No se pudo conectar con el sitio: ' . ( $res['error'] ?: 'sin respuesta' ), array( 'status' => 502, 'retry' => true ) );
		}
		$code = (int) $res['status'];
		if ( 200 !== $code ) {
			$map = array(
				401 => array( 'bxc_dv_auth', 'Credenciales rechazadas por el sitio (clave revocada o rotada, UID incorrecto o reloj desincronizado).', false ),
				403 => array( 'bxc_dv_forbidden', 'El sitio rechazó la conexión (HTTPS obligatorio o IP no autorizada).', false ),
				404 => array( 'bxc_dv_notfound', 'STATS 2.2 o superior no está activo en el sitio, o la conexión con DATA-VIEWER está desactivada.', false ),
				429 => array( 'bxc_dv_rate', 'El sitio limitó las consultas. Espere un minuto.', true ),
			);
			[ $ec, $em, $retry ] = $map[ $code ] ?? array( 'bxc_dv_http', sprintf( 'Respuesta inesperada del sitio (HTTP %d).', $code ), $code >= 500 );
			return new \WP_Error( $ec, $em, array( 'status' => 502, 'http' => $code, 'retry' => $retry ) );
		}
		$j = json_decode( (string) $res['body'], true );
		if ( ! is_array( $j ) || ! isset( $j['payload'], $j['signature'], $j['timestamp'] ) ) {
			return new \WP_Error( 'bxc_dv_format', 'La respuesta del sitio no tiene el formato esperado.', array( 'status' => 502 ) );
		}
		$expected = hash_hmac( 'sha256', $nonce . "\n" . $j['timestamp'] . "\n" . $j['payload'], $k['secret'] );
		if ( ! hash_equals( $expected, (string) $j['signature'] ) ) {
			return new \WP_Error( 'bxc_dv_signature', 'La firma de la respuesta no es válida: datos descartados.', array( 'status' => 502 ) );
		}
		$data = json_decode( (string) $j['payload'], true );
		if ( ! is_array( $data ) || ! isset( $data['status'] ) ) {
			return new \WP_Error( 'bxc_dv_format', 'Datos no válidos.', array( 'status' => 502 ) );
		}
		return $data;
	}
}
