<?php
namespace BXC\Core\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Comprobaciones de acceso centralizadas. Siempre en servidor.
 */
final class Access {
	public static function can( string $capability = Capabilities::ACCESS ): bool {
		if ( ! is_user_logged_in() || ! current_user_can( Capabilities::ACCESS ) ) {
			return false;
		}
		return Capabilities::ACCESS === $capability || current_user_can( $capability );
	}

	/**
	 * permission_callback para REST: exige acceso a la suite, la capacidad indicada y aplica rate limiting.
	 * La validación de nonce (X-WP-Nonce) la realiza el núcleo REST de WordPress para usuarios con cookie.
	 */
	/**
	 * @param string   $bucket Cubo de rate limiting: 'rest' (general) o 'media' (imágenes/miniaturas de listados, límite ×5).
	 */
	public static function rest( string $capability = Capabilities::ACCESS, string $bucket = 'rest' ): callable {
		return static function ( \WP_REST_Request $request ) use ( $capability, $bucket ) {
			if ( ! is_user_logged_in() ) {
				return new \WP_Error( 'bxc_unauthenticated', 'Debe iniciar sesión.', array( 'status' => 401 ) );
			}
			if ( ! self::can( $capability ) ) {
				return new \WP_Error( 'bxc_forbidden', 'No tiene permisos para esta operación.', array( 'status' => 403 ) );
			}
			$limit = 'media' === $bucket ? 5 * (int) \BXC\Core\Install\Settings::get( 'rate_limit_per_minute' ) : null;
			if ( ! RateLimiter::hit( $bucket . ':' . get_current_user_id(), $limit ) ) {
				return new \WP_Error( 'bxc_rate_limited', 'Demasiadas solicitudes. Intente en un minuto.', array( 'status' => 429 ) );
			}
			return true;
		};
	}

	/** Verificación para AJAX/admin-post: nonce + capacidad. Termina la petición si falla. */
	public static function verify_action( string $action, string $capability = Capabilities::ACCESS ): void {
		check_ajax_referer( $action, '_bxc_nonce' );
		if ( ! self::can( $capability ) ) {
			wp_send_json_error( array( 'message' => 'No tiene permisos para esta operación.' ), 403 );
		}
	}
}
