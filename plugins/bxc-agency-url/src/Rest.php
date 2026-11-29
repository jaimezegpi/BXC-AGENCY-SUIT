<?php
namespace BXC\Url;

use BXC\Core\Security\Access;
use BXC\Core\Security\RateLimiter;

defined( 'ABSPATH' ) || exit;

final class Rest {
	public function register(): void {
		$id = array( 'id' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ) );
		register_rest_route( 'bxc/v1', '/url/items/(?P<id>\d+)/check', array( 'methods' => 'POST', 'callback' => array( $this, 'check' ), 'permission_callback' => Access::rest( 'bxc_url_edit' ), 'args' => $id ) );
		register_rest_route( 'bxc/v1', '/url/stats', array( 'methods' => 'GET', 'callback' => array( $this, 'stats' ), 'permission_callback' => Access::rest( 'bxc_url_view' ) ) );
	}

	public function check( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		// Cada verificación genera tráfico saliente: límite propio.
		if ( ! RateLimiter::hit( 'urlcheck:' . get_current_user_id(), 20 ) ) {
			return new \WP_Error( 'bxc_rate_limited', 'Demasiadas verificaciones. Espere un minuto.', array( 'status' => 429 ) );
		}
		$res = bxc_core_service( 'url.service' )->check( (int) $r['id'] );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new \WP_REST_Response( array( 'result' => $res, 'record' => Module::type()->get( (int) $r['id'] ) ) );
	}

	public function stats(): \WP_REST_Response {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT m.meta_value s, COUNT(*) n FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_bxc_url_state' WHERE p.post_type = 'bxc_url' AND p.post_status = 'publish' GROUP BY m.meta_value", ARRAY_A ); // phpcs:ignore
		$out  = array_fill_keys( array_keys( Module::STATES ), 0 );
		foreach ( (array) $rows as $row ) {
			if ( isset( $out[ $row['s'] ] ) ) {
				$out[ $row['s'] ] = (int) $row['n'];
			}
		}
		return new \WP_REST_Response( $out );
	}
}
