<?php
namespace BXC\DataViewer;

use BXC\Core\Url\SafeHttp;

defined( 'ABSPATH' ) || exit;

/**
 * Cliente firmado para la API bxc-datalink/v1.
 * Firma: HMAC-SHA256(secreto, METHOD\nRUTA\nQUERY\nTIMESTAMP\nNONCE\nSHA256(BODY)); el secreto nunca viaja.
 * La respuesta debe venir firmada con el mismo nonce: se descarta si la firma no coincide.
 */
final class Client {
	public const NS = '/bxc-datalink/v1';

	/** @return array{kid:string,secret:string}|null */
	public static function parse( string $keypass ): ?array {
		if ( preg_match( '/^bxcdl_([0-9a-f]{8})_([A-Za-z0-9\-_]{43})$/', trim( $keypass ), $m ) ) {
			return array( 'kid' => $m[1], 'secret' => $m[2] );
		}
		return null;
	}

	public static function insecure_allowed(): bool {
		return (bool) apply_filters( 'bxc_dataviewer_allow_http', false );
	}

	/**
	 * @param array{url:string,site_uid:string,keypass:string} $conn
	 * @return array|\WP_Error Datos descifrados de la respuesta.
	 */
	public static function get( array $conn, string $endpoint, array $query = array() ): array|\WP_Error {
		$k = self::parse( (string) $conn['keypass'] );
		if ( ! $k ) {
			return new \WP_Error( 'bxc_dv_keypass', 'KEYPASS no configurada o con formato no válido.', array( 'status' => 400 ) );
		}
		$base = untrailingslashit( (string) $conn['url'] );
		if ( ! preg_match( '#^https://#i', $base ) && ! self::insecure_allowed() ) {
			return new \WP_Error( 'bxc_dv_https', 'La conexión con DATA-LINK requiere HTTPS.', array( 'status' => 400 ) );
		}
		$route = self::NS . '/' . $endpoint;
		ksort( $query );
		$parts = array();
		foreach ( $query as $qk => $qv ) {
			$parts[] = rawurlencode( (string) $qk ) . '=' . rawurlencode( (string) $qv );
		}
		$qs    = implode( '&', $parts );
		$ts    = (string) time();
		$nonce = bin2hex( random_bytes( 16 ) );
		$sig   = hash_hmac( 'sha256', "GET\n{$route}\n{$qs}\n{$ts}\n{$nonce}\n" . hash( 'sha256', '' ), $k['secret'] );
		// rest_route funciona con y sin enlaces permanentes.
		$url = $base . '/?rest_route=' . rawurlencode( $route ) . ( $qs ? '&' . $qs : '' );
		$res = SafeHttp::request(
			$url,
			array(
				'timeout'       => 25,
				'max_redirects' => 0,
				'max_bytes'     => 8 * MB_IN_BYTES,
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
				401 => array( 'bxc_dv_auth', 'Credenciales rechazadas por el sitio (KEYPASS revocada, rotada o identificador incorrecto; o reloj desincronizado).', false ),
				403 => array( 'bxc_dv_forbidden', 'El sitio rechazó la conexión (HTTPS obligatorio o IP no autorizada).', false ),
				404 => array( 'bxc_dv_notfound', 'DATA-LINK no está instalado o activo en el sitio.', false ),
				429 => array( 'bxc_dv_rate', 'El sitio limitó las consultas. Se reintentará más tarde.', true ),
			);
			[ $ec, $em, $retry ] = $map[ $code ] ?? array( 'bxc_dv_http', sprintf( 'Respuesta inesperada del sitio (HTTP %d).', $code ), $code >= 500 );
			return new \WP_Error( $ec, $em, array( 'status' => 502, 'http' => $code, 'retry' => $retry ) );
		}
		$j = json_decode( (string) $res['body'], true );
		if ( ! is_array( $j ) || ! isset( $j['payload'], $j['signature'], $j['timestamp'] ) ) {
			return new \WP_Error( 'bxc_dv_format', 'La respuesta del sitio no tiene el formato esperado.', array( 'status' => 502, 'retry' => false ) );
		}
		$expected = hash_hmac( 'sha256', $nonce . "\n" . $j['timestamp'] . "\n" . $j['payload'], $k['secret'] );
		if ( ! hash_equals( $expected, (string) $j['signature'] ) ) {
			return new \WP_Error( 'bxc_dv_signature', 'La firma de la respuesta no es válida: datos descartados.', array( 'status' => 502, 'retry' => false ) );
		}
		$data = json_decode( (string) $j['payload'], true );
		return is_array( $data ) ? $data : new \WP_Error( 'bxc_dv_format', 'Datos no válidos.', array( 'status' => 502, 'retry' => false ) );
	}
}
