<?php
namespace BXC\Timeup;

defined( 'ABSPATH' ) || exit;

/** Inspección del certificado TLS conectando a la IP ya validada (con SNI del host). */
final class Ssl {
	/**
	 * @return array{ok:bool,valid:bool,error:string,subject:string,issuer:string,valid_from:int,valid_to:int,days_left:int,names:string[],self_signed:bool}
	 */
	public static function inspect( string $host, string $ip, int $port = 443, int $timeout = 10 ): array {
		$out = array( 'ok' => false, 'valid' => false, 'error' => '', 'subject' => '', 'issuer' => '', 'valid_from' => 0, 'valid_to' => 0, 'days_left' => 0, 'names' => array(), 'self_signed' => false );
		if ( ! function_exists( 'openssl_x509_parse' ) ) {
			$out['error'] = 'La extensión OpenSSL de PHP no está disponible.';
			return $out;
		}
		$addr = 'ssl://' . ( str_contains( $ip, ':' ) ? '[' . $ip . ']' : $ip ) . ':' . $port;
		// 1) Conexión con verificación completa (cadena de confianza + nombre).
		$cert   = null;
		$verify = self::connect( $addr, $host, $timeout, true, $err );
		if ( $verify ) {
			$out['valid'] = true;
			$cert         = $verify;
		} else {
			$out['error'] = self::reason( $err );
			// 2) Sin verificación, solo para leer el certificado y explicar el problema.
			$cert = self::connect( $addr, $host, $timeout, false, $err2 );
			if ( ! $cert ) {
				$out['error'] = 'No se pudo establecer conexión TLS: ' . ( $err2 ?: $err );
				return $out;
			}
		}
		$info = openssl_x509_parse( $cert );
		if ( ! $info ) {
			$out['error'] = 'Certificado ilegible.';
			return $out;
		}
		$out['ok']         = true;
		$out['subject']    = (string) ( $info['subject']['CN'] ?? '' );
		$out['issuer']     = trim( (string) ( $info['issuer']['O'] ?? '' ) . ' ' . (string) ( $info['issuer']['CN'] ?? '' ) );
		$out['valid_from'] = (int) ( $info['validFrom_time_t'] ?? 0 );
		$out['valid_to']   = (int) ( $info['validTo_time_t'] ?? 0 );
		$out['days_left']  = (int) floor( ( $out['valid_to'] - time() ) / DAY_IN_SECONDS );
		$out['self_signed'] = ( $info['subject'] ?? null ) == ( $info['issuer'] ?? null ); // phpcs:ignore
		if ( ! empty( $info['extensions']['subjectAltName'] ) ) {
			foreach ( explode( ',', $info['extensions']['subjectAltName'] ) as $n ) {
				$n = trim( $n );
				if ( str_starts_with( $n, 'DNS:' ) ) {
					$out['names'][] = substr( $n, 4 );
				}
			}
		}
		if ( ! $out['valid'] && '' === $out['error'] ) {
			$out['error'] = 'Certificado no válido.';
		}
		if ( $out['valid_to'] && $out['valid_to'] < time() ) {
			$out['valid'] = false;
			$out['error'] = 'El certificado venció el ' . gmdate( 'Y-m-d', $out['valid_to'] ) . '.';
		} elseif ( ! $out['valid'] && $out['self_signed'] ) {
			$out['error'] = 'Certificado autofirmado (no emitido por una autoridad de confianza).';
		} elseif ( ! $out['valid'] && $out['names'] && ! self::matches( $host, $out['names'] ) ) {
			$out['error'] = 'El certificado no corresponde al dominio (' . implode( ', ', array_slice( $out['names'], 0, 3 ) ) . ').';
		}
		return $out;
	}

	public static function matches( string $host, array $names ): bool {
		foreach ( $names as $n ) {
			$n = strtolower( $n );
			if ( $n === $host || ( str_starts_with( $n, '*.' ) && str_ends_with( $host, substr( $n, 1 ) ) && substr_count( $host, '.' ) === substr_count( $n, '.' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** @return \OpenSSLCertificate|resource|null */
	private static function connect( string $addr, string $host, int $timeout, bool $verify, ?string &$err ) {
		$err = '';
		$ctx = stream_context_create(
			array(
				'ssl' => array(
					'capture_peer_cert' => true,
					'verify_peer'       => $verify,
					'verify_peer_name'  => $verify,
					'allow_self_signed' => ! $verify,
					'peer_name'         => $host,
					'SNI_enabled'       => true,
					'cafile'            => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
				),
			)
		);
		set_error_handler( static function ( $no, $str ) use ( &$err ) { $err = $str; return true; } ); // phpcs:ignore
		$fp = stream_socket_client( $addr, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx );
		restore_error_handler();
		if ( ! $fp ) {
			$err = $err ?: $errstr;
			return null;
		}
		$params = stream_context_get_params( $fp );
		fclose( $fp ); // phpcs:ignore
		return $params['options']['ssl']['peer_certificate'] ?? null;
	}

	private static function reason( string $err ): string {
		if ( str_contains( $err, 'certificate verify failed' ) ) {
			return 'La cadena de certificados no es de confianza.';
		}
		if ( str_contains( $err, 'did not match expected CN' ) || str_contains( $err, 'Peer certificate CN' ) ) {
			return 'El certificado no corresponde al dominio.';
		}
		return 'Verificación TLS fallida: ' . preg_replace( '/^stream_socket_client\(\):\s*/', '', $err );
	}
}
