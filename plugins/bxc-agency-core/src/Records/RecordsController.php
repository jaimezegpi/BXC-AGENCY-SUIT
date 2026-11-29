<?php
namespace BXC\Core\Records;

use BXC\Core\Frontend\Router;
use BXC\Core\Rest\RestApi;
use BXC\Core\Security\Access;
use BXC\Core\Support\Pagination;

defined( 'ABSPATH' ) || exit;

/**
 * Rutas REST estándar para un RecordType: /bxc/v1/{base}/items…
 * Capacidades: read (ver), edit (crear/editar/duplicar/publicar), delete (eliminar).
 */
final class RecordsController {
	/** @param array{read:string,edit:string,delete:string} $caps */
	public function __construct( private RecordType $type, private string $base, private array $caps, private string $route_prefix ) {}

	public function register(): void {
		$ns   = RestApi::NS;
		$b    = '/' . trim( $this->base, '/' ) . '/items';
		$id   = array( 'id' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ) );
		$list = Pagination::args() + array(
			'status'           => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ),
			'client_id'        => array( 'type' => 'integer', 'sanitize_callback' => 'absint' ),
			'campaign_id'      => array( 'type' => 'integer', 'sanitize_callback' => 'absint' ),
			'include_archived' => array( 'type' => 'boolean' ),
		);
		register_rest_route( $ns, $b, array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'index' ), 'permission_callback' => Access::rest( $this->caps['read'] ), 'args' => $list ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'create' ), 'permission_callback' => Access::rest( $this->caps['edit'] ) ),
		) );
		register_rest_route( $ns, $b . '/(?P<id>\d+)', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'show' ), 'permission_callback' => Access::rest( $this->caps['read'] ), 'args' => $id ),
			array( 'methods' => 'PUT', 'callback' => array( $this, 'update' ), 'permission_callback' => Access::rest( $this->caps['edit'] ), 'args' => $id ),
			array( 'methods' => 'DELETE', 'callback' => array( $this, 'delete' ), 'permission_callback' => Access::rest( $this->caps['delete'] ), 'args' => $id ),
		) );
		register_rest_route( $ns, $b . '/(?P<id>\d+)/duplicate', array( 'methods' => 'POST', 'callback' => array( $this, 'duplicate' ), 'permission_callback' => Access::rest( $this->caps['edit'] ), 'args' => $id ) );
		register_rest_route( $ns, $b . '/(?P<id>\d+)/public', array(
			array( 'methods' => 'POST', 'callback' => array( $this, 'enable_public' ), 'permission_callback' => Access::rest( $this->caps['publish'] ?? $this->caps['edit'] ), 'args' => $id ),
			array( 'methods' => 'DELETE', 'callback' => array( $this, 'revoke_public' ), 'permission_callback' => Access::rest( $this->caps['publish'] ?? $this->caps['edit'] ), 'args' => $id ),
		) );
		register_rest_route( $ns, $b . '/(?P<id>\d+)/history', array( 'methods' => 'GET', 'callback' => array( $this, 'history' ), 'permission_callback' => Access::rest( $this->caps['read'] ), 'args' => $id + Pagination::args() ) );
	}

	/** Añade datos de presentación comunes (nombre de cliente/campaña, URL pública). */
	public function present( array $rec ): array {
		static $names = array();
		foreach ( array( 'client_id', 'campaign_id' ) as $k ) {
			$id = (int) ( $rec[ $k ] ?? 0 );
			if ( $id && ! isset( $names[ $id ] ) ) {
				$names[ $id ] = get_the_title( $id );
			}
			$rec[ str_replace( '_id', '_name', $k ) ] = $id ? $names[ $id ] : '';
		}
		if ( ! empty( $rec['public'] ) ) {
			$token             = $this->type->public_token( (int) $rec['id'] );
			$rec['public_url'] = $token ? Router::public_url( $this->type->module, $token ) : '';
		} else {
			$rec['public_url'] = '';
		}
		$rec['route'] = $this->route_prefix . '/' . $rec['id'];
		return $rec;
	}

	private function out( mixed $r, int $status = 200 ): \WP_REST_Response|\WP_Error {
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return new \WP_REST_Response( $this->present( $this->type->get( (int) $r ) ), $status );
	}

	public function index( \WP_REST_Request $r ): \WP_REST_Response {
		$p              = Pagination::from_request( $r );
		[ $items, $tot ] = $this->type->query(
			(array) apply_filters( 'bxc_records_query_' . $this->type->module, array(), $r ) + array(
				'search'           => $r->get_param( 'search' ),
				'status'           => $r->get_param( 'status' ),
				'client_id'        => $r->get_param( 'client_id' ),
				'campaign_id'      => $r->get_param( 'campaign_id' ),
				'include_archived' => (bool) $r->get_param( 'include_archived' ),
				'orderby'          => $r->get_param( 'orderby' ),
				'order'            => $r->get_param( 'order' ),
			),
			$p->per_page,
			$p->offset()
		);
		return $p->response( array_map( array( $this, 'present' ), $items ), $tot );
	}

	public function show( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$rec = $this->type->get( (int) $r['id'] );
		return $rec ? new \WP_REST_Response( $this->present( $rec ) ) : new \WP_Error( 'bxc_not_found', 'Registro no encontrado.', array( 'status' => 404 ) );
	}

	public function create( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		return $this->out( $this->type->create( (array) $r->get_json_params() ), 201 );
	}

	public function update( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		return $this->out( $this->type->update( (int) $r['id'], (array) $r->get_json_params() ) );
	}

	public function duplicate( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		return $this->out( $this->type->duplicate( (int) $r['id'] ), 201 );
	}

	public function delete( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$res = $this->type->delete( (int) $r['id'], array( 'force' => rest_sanitize_boolean( $r->get_param( 'force' ) ) ) );
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( array( 'deleted' => true ) );
	}

	public function enable_public( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$t = $this->type->enable_public( (int) $r['id'] );
		return is_wp_error( $t ) ? $t : $this->out( (int) $r['id'] );
	}

	public function revoke_public( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		if ( ! $this->type->exists( (int) $r['id'] ) ) {
			return new \WP_Error( 'bxc_not_found', 'Registro no encontrado.', array( 'status' => 404 ) );
		}
		$this->type->revoke_public( (int) $r['id'] );
		return $this->out( (int) $r['id'] );
	}

	public function history( \WP_REST_Request $r ): \WP_REST_Response {
		$p              = Pagination::from_request( $r );
		[ $rows, $tot ] = $this->type->history( (int) $r['id'], $p->per_page, $p->offset() );
		foreach ( $rows as &$row ) {
			$u           = (int) $row['user_id'] ? get_userdata( (int) $row['user_id'] ) : null;
			$row['user'] = $u ? $u->display_name : 'Sistema';
		}
		return $p->response( $rows, $tot );
	}
}
