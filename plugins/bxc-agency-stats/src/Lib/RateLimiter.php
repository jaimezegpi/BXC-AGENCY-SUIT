<?php
namespace BXC\Stats\Lib;

use BXC\Stats\Host;

defined( 'ABSPATH' ) || exit;

/**
 * Rate limiting de ventana fija por minuto (caché de objetos persistente si existe; si no, transients).
 * Mismo comportamiento que el del Core; el límite por defecto sale de los ajustes del Core cuando está activo.
 */
final class RateLimiter {
	public static function hit( string $bucket, ?int $limit = null, int $window = 60 ): bool {
		$limit = $limit ?? Host::rate_limit_default();
		$slot  = (int) floor( time() / $window );
		$key   = 'bxc_rl_' . md5( $bucket . '|' . $slot );

		if ( wp_using_ext_object_cache() ) {
			wp_cache_add( $key, 0, 'bxc_rl', $window );
			$count = (int) wp_cache_incr( $key, 1, 'bxc_rl' );
		} else {
			$count = (int) get_transient( $key ) + 1;
			set_transient( $key, $count, $window );
		}
		return $count <= $limit;
	}
}
