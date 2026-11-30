<?php
namespace BXC\Stats\Lib;

use BXC\Stats\Host;

defined( 'ABSPATH' ) || exit;

/**
 * Rutas REST /bxc/v1/{base}/items para un RecordStore en modo independiente. Mismas rutas, parámetros y forma de
 * respuesta que el RecordsController del Core (sin enlaces públicos ni historial).
 */
final class RecordsRest {
	public const NS = 'bxc/v1';

	/** @param array{read:string,edit:string,delete:string} $caps */
	/** @var RecordStore */
	private $type;
	private string $base;
	private array $caps;
	private string $route_prefix;

	public function __construct( RecordStore $type, string $base, array $caps, string $route_prefix ) {
		$this->type         = $type;
		$this->base         = $base;
		$this->caps         = $caps;
		$this->route_prefix = $route_prefix;
	}

	public static function page_args(): array {
		return array(
			'page'     => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1, 'sanitize_callback' => 'absint' ),
			'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'sanitize_callback' => 'absint' ),
			'search'   => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
			'orderby'  => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ),
			'order'    => array( 'type' => 'string', 'enum' => array( 'asc', 'desc', 'ASC', 'DESC' ) ),
		);
	}

	/** @return array{0:int,1:int} página y elementos por página. */
	public static function paging( \WP_REST_Request $r ): array {
		return array( max( 1, (int) $r->get_param( 'page' ) ), max( 1, min( 200, (int) ( $r->get_param( 'per_page' ) ?: 25 ) ) ) );
	}

	public static function paged( array $items, int $total, int $page, int $per ): \WP_REST_Response {
		$res = new \WP_REST_Response( array( 'items' => $items, 'total' => $total, 'page' => $page, 'per_page' => $per, 'total_pages' => (int) max( 1, ceil( $total / $per ) ) ) );
		$res->header( 'X-WP-Total', (string) $total );
		return $res;
	}

	public function register(): void {
		$b    = '/' . trim( $this->base, '/' ) . '/items';
		$id   = array( 'id' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ) );
		$list = self::page_args() + array(
			'status'           => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ),
			'include_archived' => array( 'type' => 'boolean' ),
		);
		$p    = static fn( string $cap ) => Host::rest_permission( $cap );
		register_rest_route( self::NS, $b, array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'index' ), 'permission_callback' => $p( $this->caps['read'] ), 'args' => $list ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'create' ), 'permission_callback' => $p( $this->caps['edit'] ) ),
		) );
		register_rest_route( self::NS, $b . '/(?P<id>\d+)', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'show' ), 'permission_callback' => $p( $this->caps['read'] ), 'args' => $id ),
			array( 'methods' => 'PUT', 'callback' => array( $this, 'update' ), 'permission_callback' => $p( $this->caps['edit'] ), 'args' => $id ),
			array( 'methods' => 'DELETE', 'callback' => array( $this, 'delete' ), 'permission_callback' => $p( $this->caps['delete'] ), 'args' => $id ),
		) );
		register_rest_route( self::NS, $b . '/(?P<id>\d+)/duplicate', array( 'methods' => 'POST', 'callback' => array( $this, 'duplicate' ), 'permission_callback' => $p( $this->caps['edit'] ), 'args' => $id ) );
	}

	public function present( array $rec ): array {
		$rec['client_name']   = '';
		$rec['campaign_name'] = '';
		$rec['public_url']    = '';
		$rec['route']         = $this->route_prefix . '/' . $rec['id'];
		return $rec;
	}

	private function out( $r, int $status = 200 ) {
		return is_wp_error( $r ) ? $r : new \WP_REST_Response( $this->present( $this->type->get( (int) $r ) ), $status );
	}

	public function index( \WP_REST_Request $r ): \WP_REST_Response {
		[ $page, $per ]  = self::paging( $r );
		[ $items, $tot ] = $this->type->query(
			array(
				'search'           => $r->get_param( 'search' ),
				'status'           => $r->get_param( 'status' ),
				'include_archived' => (bool) $r->get_param( 'include_archived' ),
				'orderby'          => $r->get_param( 'orderby' ),
				'order'            => $r->get_param( 'order' ),
			),
			$per,
			( $page - 1 ) * $per
		);
		return self::paged( array_map( array( $this, 'present' ), $items ), $tot, $page, $per );
	}

	public function show( \WP_REST_Request $r ) {
		$rec = $this->type->get( (int) $r['id'] );
		return $rec ? new \WP_REST_Response( $this->present( $rec ) ) : new \WP_Error( 'bxc_not_found', 'Registro no encontrado.', array( 'status' => 404 ) );
	}

	public function create( \WP_REST_Request $r ) {
		return $this->out( $this->type->create( (array) $r->get_json_params() ), 201 );
	}

	public function update( \WP_REST_Request $r ) {
		return $this->out( $this->type->update( (int) $r['id'], (array) $r->get_json_params() ) );
	}

	public function duplicate( \WP_REST_Request $r ) {
		return $this->out( $this->type->duplicate( (int) $r['id'] ), 201 );
	}

	public function delete( \WP_REST_Request $r ) {
		$res = $this->type->delete( (int) $r['id'], array( 'force' => rest_sanitize_boolean( $r->get_param( 'force' ) ) ) );
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( array( 'deleted' => true ) );
	}
}
