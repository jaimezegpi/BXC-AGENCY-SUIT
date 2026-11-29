<?php
namespace BXC\Core\Rest;

use BXC\Core\Security\Access;
use BXC\Core\Support\Container;

defined( 'ABSPATH' ) || exit;

abstract class BaseController {
	public function __construct( protected Container $c ) {}

	abstract public function register(): void;

	/** @param array<string,mixed> $args */
	protected function route( string $path, string $methods, callable $cb, string $cap = 'bxc_access_suite', array $args = array() ): void {
		register_rest_route(
			RestApi::NS,
			$path,
			array(
				'methods'             => $methods,
				'callback'            => $cb,
				'permission_callback' => Access::rest( $cap ),
				'args'                => $args,
			)
		);
	}

	/** Convierte WP_Error o datos en respuesta REST. */
	protected function respond( mixed $data, int $status = 200 ): \WP_REST_Response|\WP_Error {
		if ( is_wp_error( $data ) ) {
			$d = $data->get_error_data();
			if ( ! is_array( $d ) || empty( $d['status'] ) ) {
				$data->add_data( array( 'status' => 400 ) );
			}
			return $data;
		}
		return new \WP_REST_Response( $data, $status );
	}

	protected function id_arg(): array {
		return array( 'id' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ) );
	}
}
