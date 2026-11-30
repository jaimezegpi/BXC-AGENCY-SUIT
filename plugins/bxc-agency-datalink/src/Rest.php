<?php
namespace BXC\DataLink;

defined( 'ABSPATH' ) || exit;

/** API versionada bxc-datalink/v1. Todo, salvo /collect, exige firma HMAC de un DATA-VIEWER autorizado. */
final class Rest {
	public const NS = 'bxc-datalink/v1';
	/** Credencial verificada de la petición en curso (nunca se expone). */
	private static array $auth = array();
	private static ?\WP_REST_Request $verified = null;

	public static function register(): void {
		register_rest_route( self::NS, '/collect', array( 'methods' => 'POST', 'callback' => array( Tracker::class, 'collect' ), 'permission_callback' => '__return_true' ) );
		$auth = static function ( \WP_REST_Request $r ) {
			// WordPress vuelve a evaluar los permisos para la cabecera Allow: la misma petición no se verifica dos veces
			// (el nonce ya consumido se detectaría como replay).
			if ( self::$auth && self::$verified === $r ) {
				return true;
			}
			self::$auth     = array();
			self::$verified = null;
			$a              = Auth::verify( $r );
			if ( is_wp_error( $a ) ) {
				return $a;
			}
			self::$auth     = $a;
			self::$verified = $r;
			return true;
		};
		foreach ( array( 'ping', 'traffic', 'forms', 'activity', 'report' ) as $ep ) {
			register_rest_route( self::NS, '/' . $ep, array( 'methods' => 'GET', 'callback' => array( self::class, $ep ), 'permission_callback' => $auth ) );
		}
	}

	private static function auth( \WP_REST_Request $r ): array {
		return self::$auth;
	}

	public static function ping( \WP_REST_Request $r ): \WP_REST_Response {
		return Auth::signed( Reports::ping(), self::auth( $r ) );
	}

	/** @return \WP_REST_Response|\WP_Error */
	public static function traffic( \WP_REST_Request $r ) {
		$range = Reports::range( $r->get_param( 'from' ), $r->get_param( 'to' ) );
		return is_wp_error( $range ) ? $range : Auth::signed( Reports::traffic( ...$range ), self::auth( $r ) );
	}

	public static function forms( \WP_REST_Request $r ): \WP_REST_Response {
		return Auth::signed( Reports::forms( absint( $r->get_param( 'since_id' ) ), absint( $r->get_param( 'limit' ) ?: 200 ) ), self::auth( $r ) );
	}

	public static function activity( \WP_REST_Request $r ): \WP_REST_Response {
		return Auth::signed( Reports::activity( absint( $r->get_param( 'since_id' ) ), absint( $r->get_param( 'limit' ) ?: 200 ) ), self::auth( $r ) );
	}

	/** @return \WP_REST_Response|\WP_Error */
	public static function report( \WP_REST_Request $r ) {
		$range = Reports::range( $r->get_param( 'from' ), $r->get_param( 'to' ) );
		return is_wp_error( $range ) ? $range : Auth::signed( Reports::report( ...$range ), self::auth( $r ) );
	}
}
