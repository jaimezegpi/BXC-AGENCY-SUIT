<?php
namespace BXC\Core\Security;

use BXC\Core\Install\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Rate limiting de ventana fija por minuto. Usa caché de objetos persistente si existe; si no, transients.
 */
final class RateLimiter {
	public static function hit( string $bucket, ?int $limit = null, int $window = 60 ): bool {
		$limit = $limit ?? (int) Settings::get( 'rate_limit_per_minute' );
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
