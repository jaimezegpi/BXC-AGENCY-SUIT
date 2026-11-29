<?php
namespace BXC\Core\Rest;

use BXC\Core\Clients\ClientService;
use BXC\Core\Support\Pagination;

defined( 'ABSPATH' ) || exit;

final class ClientsController extends BaseController {
	public function register(): void {
		$list_args = Pagination::args() + array(
			'status'           => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ),
			'include_archived' => array( 'type' => 'boolean' ),
		);
		$this->route( '/clients', 'GET', array( $this, 'index' ), 'bxc_access_suite', $list_args );
		$this->route( '/clients', 'POST', array( $this, 'create' ), 'bxc_manage_clients' );
		$this->route( '/clients/lookup', 'GET', array( $this, 'lookup' ) );
		$this->route( '/clients/(?P<id>\d+)', 'GET', array( $this, 'show' ), 'bxc_access_suite', $this->id_arg() );
		$this->route( '/clients/(?P<id>\d+)', 'PUT', array( $this, 'update' ), 'bxc_manage_clients', $this->id_arg() );
		$this->route( '/clients/(?P<id>\d+)', 'DELETE', array( $this, 'delete' ), 'bxc_delete_clients', $this->id_arg() );
		$this->route( '/clients/(?P<id>\d+)/archive', 'POST', array( $this, 'archive' ), 'bxc_manage_clients', $this->id_arg() );
		$this->route( '/clients/(?P<id>\d+)/resources', 'GET', array( $this, 'resources' ), 'bxc_access_suite', $this->id_arg() + Pagination::args() + array( 'module' => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ) ) );
	}

	private function svc(): ClientService {
		return $this->c->get( 'clients' );
	}

	public function index( \WP_REST_Request $r ): \WP_REST_Response {
		$p              = Pagination::from_request( $r );
		[ $items, $tot ] = $this->svc()->query(
			array(
				'search'           => $r->get_param( 'search' ),
				'status'           => $r->get_param( 'status' ),
				'include_archived' => (bool) $r->get_param( 'include_archived' ),
				'orderby'          => $r->get_param( 'orderby' ),
				'order'            => $r->get_param( 'order' ),
			),
			$p->per_page,
			$p->offset()
		);
		return $p->response( $items, $tot );
	}

	public function lookup( \WP_REST_Request $r ): \WP_REST_Response {
		return new \WP_REST_Response( $this->svc()->lookup( sanitize_text_field( (string) $r->get_param( 'search' ) ), (int) ( $r->get_param( 'limit' ) ?: 20 ) ) );
	}

	public function show( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$client = $this->svc()->get( (int) $r['id'] );
		if ( ! $client ) {
			return new \WP_Error( 'bxc_client_not_found', 'Cliente no encontrado.', array( 'status' => 404 ) );
		}
		$client['resource_counts'] = $this->c->get( 'relations' )->count_by_module( 'clients', $client['id'] );
		return new \WP_REST_Response( $client );
	}

	public function create( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$id = $this->svc()->create( (array) $r->get_json_params() );
		return is_wp_error( $id ) ? $id : $this->respond( $this->svc()->get( $id ), 201 );
	}

	public function update( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$id = $this->svc()->update( (int) $r['id'], (array) $r->get_json_params() );
		return is_wp_error( $id ) ? $id : $this->respond( $this->svc()->get( $id ) );
	}

	public function archive( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$res = $this->svc()->archive( (int) $r['id'] );
		return is_wp_error( $res ) ? $res : $this->respond( $this->svc()->get( (int) $r['id'] ) );
	}

	public function delete( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		if ( 'ELIMINAR' !== (string) $r->get_param( 'confirm' ) ) {
			return new \WP_Error( 'bxc_confirm', 'La eliminación definitiva requiere confirmar con el texto ELIMINAR.', array( 'status' => 400 ) );
		}
		$res = $this->svc()->delete( (int) $r['id'] );
		return is_wp_error( $res ) ? $res : $this->respond( array( 'deleted' => true ) );
	}

	public function resources( \WP_REST_Request $r ): \WP_REST_Response {
		$p              = Pagination::from_request( $r );
		$relations      = $this->c->get( 'relations' );
		$module         = $r->get_param( 'module' ) ?: null;
		[ $rows, $tot ] = $relations->for_record( 'clients', (int) $r['id'], $module, $p->per_page, $p->offset() );
		$rows           = $relations->hydrate( $rows, array( $this, 'core_resolver' ) );
		return $p->response( $rows, $tot );
	}

	/** Resuelve entidades propias del Core (clients, media). */
	public function core_resolver( string $module, array $ids ): array {
		if ( 'clients' === $module ) {
			return $this->svc()->resolve( $ids );
		}
		if ( 'media' === $module ) {
			$out = array();
			foreach ( $ids as $id ) {
				$m = $this->c->get( 'media' )->get( (int) $id );
				if ( $m ) {
					$out[ $id ] = array( 'title' => $m['title'], 'thumb' => $m['thumb_url'], 'url' => $m['url'], 'available' => true );
				}
			}
			return $out;
		}
		return array();
	}
}
