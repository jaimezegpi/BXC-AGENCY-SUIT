<?php
namespace BXC\Core\Rest;

use BXC\Core\Security\RateLimiter;
use BXC\Core\Url\UrlEngine;

defined( 'ABSPATH' ) || exit;

final class UrlController extends BaseController {
	public function register(): void {
		$this->route( '/utm/presets', 'GET', static fn() => new \WP_REST_Response( UrlEngine::presets() ), 'bxc_use_url_tools' );
		$this->route( '/utm/build', 'POST', array( $this, 'build' ), 'bxc_use_url_tools' );
		$this->route( '/utm/compose', 'POST', array( $this, 'compose' ), 'bxc_access_suite' );
		$this->route( '/utm/validate', 'POST', array( $this, 'validate' ), 'bxc_use_url_tools' );
		$this->route( '/utm/check', 'POST', array( $this, 'check' ), 'bxc_use_url_tools' );
	}

	public function build( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$p = (array) $r->get_json_params();
		return $this->respond( $this->c->get( 'utm' )->build( (string) ( $p['url'] ?? '' ), $p ) );
	}

	/** Vista previa para módulos: hereda UTM de campaña. */
	public function compose( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$p = (array) $r->get_json_params();
		return $this->respond( $this->c->get( 'utm' )->compose( (string) ( $p['url'] ?? '' ), (array) ( $p['utm'] ?? array() ), UrlEngine::sanitize_custom( $p['custom'] ?? array() ), absint( $p['campaign_id'] ?? 0 ), ! isset( $p['inherit'] ) || (bool) $p['inherit'] ) );
	}

	public function validate( \WP_REST_Request $r ): \WP_REST_Response {
		return new \WP_REST_Response( $this->c->get( 'utm' )->validate( (string) $r->get_param( 'url' ) ) );
	}

	public function check( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		// Límite propio más estricto: cada comprobación genera tráfico saliente.
		if ( ! RateLimiter::hit( 'urlcheck:' . get_current_user_id(), 20 ) ) {
			return new \WP_Error( 'bxc_rate_limited', 'Demasiadas comprobaciones. Espere un minuto.', array( 'status' => 429 ) );
		}
		return new \WP_REST_Response( $this->c->get( 'utm' )->check( (string) $r->get_param( 'url' ) ) );
	}
}
