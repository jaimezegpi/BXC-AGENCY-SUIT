<?php
namespace BXC\Core\Audit;

defined( 'ABSPATH' ) || exit;

/**
 * Elimina valores sensibles antes de registrar contexto.
 */
final class Redactor {
	private const KEYS = '/(pass|secret|token|key|auth|cookie|signature|credential)/i';

	public static function redact( mixed $data, int $depth = 0 ): mixed {
		if ( $depth > 5 ) {
			return '[…]';
		}
		if ( is_array( $data ) ) {
			$out = array();
			foreach ( $data as $k => $v ) {
				$out[ $k ] = is_string( $k ) && preg_match( self::KEYS, $k ) ? '[redactado]' : self::redact( $v, $depth + 1 );
			}
			return $out;
		}
		if ( is_string( $data ) && strlen( $data ) > 2000 ) {
			return substr( $data, 0, 2000 ) . '…';
		}
		return is_scalar( $data ) || null === $data ? $data : '[objeto]';
	}
}
