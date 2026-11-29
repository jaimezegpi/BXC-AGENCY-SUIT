<?php
namespace BXC\DataLink;

defined( 'ABSPATH' ) || exit;

/** Cifrado en reposo (AES-256-GCM). La clave deriva de las sales de WordPress del sitio (wp-config.php). */
final class Crypto {
	private static function key(): string {
		$material = ( defined( 'BXC_DATALINK_KEY' ) ? (string) BXC_DATALINK_KEY : '' ) . wp_salt( 'auth' ) . wp_salt( 'secure_auth' );
		return hash_hkdf( 'sha256', $material, 32, 'bxc-datalink-v1' );
	}

	public static function encrypt( string $plain ): string {
		if ( '' === $plain ) {
			return '';
		}
		$iv  = random_bytes( 12 );
		$tag = '';
		$ct  = openssl_encrypt( $plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag );
		return 'g1:' . base64_encode( $iv . $tag . $ct );
	}

	public static function decrypt( string $enc ): string {
		if ( ! str_starts_with( $enc, 'g1:' ) ) {
			return '';
		}
		$raw = base64_decode( substr( $enc, 3 ), true );
		if ( false === $raw || strlen( $raw ) < 29 ) {
			return '';
		}
		$pt = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
		return false === $pt ? '' : $pt;
	}
}
