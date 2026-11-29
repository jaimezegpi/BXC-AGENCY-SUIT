<?php
namespace BXC\Core\Support;

use BXC\Core\Install\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Normaliza parámetros de paginación con límites reales del servidor.
 */
final class Pagination {
	public function __construct( public readonly int $page, public readonly int $per_page ) {}

	public static function from_request( \WP_REST_Request $r ): self {
		$max  = (int) Settings::get( 'max_per_page' );
		$per  = (int) ( $r->get_param( 'per_page' ) ?: Settings::get( 'per_page' ) );
		$page = max( 1, (int) $r->get_param( 'page' ) );
		return new self( $page, max( 1, min( $max, $per ) ) );
	}

	public function offset(): int {
		return ( $this->page - 1 ) * $this->per_page;
	}

	/** @param array<int,mixed> $items */
	public function response( array $items, int $total ): \WP_REST_Response {
		$res = new \WP_REST_Response(
			array(
				'items'       => $items,
				'total'       => $total,
				'page'        => $this->page,
				'per_page'    => $this->per_page,
				'total_pages' => (int) max( 1, ceil( $total / $this->per_page ) ),
			)
		);
		$res->header( 'X-WP-Total', (string) $total );
		return $res;
	}

	/** Esquema de argumentos REST reutilizable. */
	public static function args(): array {
		return array(
			'page'     => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1, 'sanitize_callback' => 'absint' ),
			'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'sanitize_callback' => 'absint' ),
			'search'   => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
			'orderby'  => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ),
			'order'    => array( 'type' => 'string', 'enum' => array( 'asc', 'desc', 'ASC', 'DESC' ) ),
		);
	}
}
