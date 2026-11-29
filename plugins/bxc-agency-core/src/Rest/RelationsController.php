<?php
namespace BXC\Core\Rest;

use BXC\Core\Support\Pagination;

defined( 'ABSPATH' ) || exit;

final class RelationsController extends BaseController {
	public function register(): void {
		$rec = array(
			'module' => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_key' ),
			'id'     => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ),
			'other'  => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ),
		);
		$this->route( '/relations', 'GET', array( $this, 'index' ), 'bxc_access_suite', $rec + Pagination::args() );
		$this->route( '/relations', 'POST', array( $this, 'create' ) );
		$this->route( '/relations/(?P<id>\d+)', 'DELETE', array( $this, 'delete' ), 'bxc_access_suite', $this->id_arg() );
	}

	/** El usuario debe poder acceder a ambos módulos de la relación. */
	private function can_touch( string $module ): bool {
		if ( 'clients' === $module ) {
			return current_user_can( 'bxc_manage_clients' );
		}
		if ( 'media' === $module ) {
			return current_user_can( 'bxc_manage_media' );
		}
		$m = $this->c->get( 'modules' )->get( $module );
		return $m && current_user_can( $m->access_cap );
	}

	public function index( \WP_REST_Request $r ): \WP_REST_Response {
		$p              = Pagination::from_request( $r );
		[ $rows, $tot ] = $this->c->get( 'relations' )->for_record( (string) $r['module'], (int) $r['id'], $r->get_param( 'other' ) ?: null, $p->per_page, $p->offset() );
		$rows           = $this->c->get( 'relations' )->hydrate( $rows, array( new ClientsController( $this->c ), 'core_resolver' ) );
		return $p->response( $rows, $tot );
	}

	public function create( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$sm = sanitize_key( (string) $r->get_param( 'source_module' ) );
		$tm = sanitize_key( (string) $r->get_param( 'target_module' ) );
		if ( ! $this->can_touch( $sm ) || ! $this->can_touch( $tm ) ) {
			return new \WP_Error( 'bxc_forbidden', 'No tiene permisos sobre alguno de los módulos de la relación.', array( 'status' => 403 ) );
		}
		$id = $this->c->get( 'relations' )->relate( $sm, absint( $r->get_param( 'source_id' ) ), $tm, absint( $r->get_param( 'target_id' ) ), (string) ( $r->get_param( 'relation_type' ) ?: 'related' ) );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$this->c->get( 'audit' )->log( 'core', 'relation_created', sprintf( 'Relación %s#%d ↔ %s#%d', $sm, absint( $r->get_param( 'source_id' ) ), $tm, absint( $r->get_param( 'target_id' ) ) ), 'relation', $id );
		return $this->respond( $this->c->get( 'relations' )->get( $id ), 201 );
	}

	public function delete( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$rel = $this->c->get( 'relations' )->get( (int) $r['id'] );
		if ( ! $rel ) {
			return new \WP_Error( 'bxc_not_found', 'Relación no encontrada.', array( 'status' => 404 ) );
		}
		if ( ! $this->can_touch( $rel['source_module'] ) || ! $this->can_touch( $rel['target_module'] ) ) {
			return new \WP_Error( 'bxc_forbidden', 'No tiene permisos para eliminar esta relación.', array( 'status' => 403 ) );
		}
		$this->c->get( 'relations' )->unrelate( (int) $r['id'] );
		$this->c->get( 'audit' )->log( 'core', 'relation_deleted', 'Relación eliminada.', 'relation', (int) $r['id'], $rel );
		return $this->respond( array( 'deleted' => true ) );
	}
}
