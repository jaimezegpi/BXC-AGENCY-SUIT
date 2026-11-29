<?php
namespace BXC\Core\Rest;

use BXC\Core\Support\Pagination;

defined( 'ABSPATH' ) || exit;

final class MediaController extends BaseController {
	public function register(): void {
		$this->route( '/media', 'GET', array( $this, 'index' ), 'bxc_access_suite', Pagination::args() );
		$this->route( '/media/(?P<id>\d+)', 'GET', array( $this, 'show' ), 'bxc_access_suite', $this->id_arg() );
		$this->route( '/media/(?P<id>\d+)', 'DELETE', array( $this, 'delete' ), 'bxc_manage_media', $this->id_arg() );
	}

	/** Solo se listan archivos de módulos a los que el usuario tiene acceso. */
	private function allowed_modules(): array {
		$mods = array( 'core' );
		foreach ( $this->c->get( 'modules' )->visible() as $m ) {
			$mods[] = $m->id;
		}
		return $mods;
	}

	public function index( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$p      = Pagination::from_request( $r );
		$module = sanitize_key( (string) $r->get_param( 'module' ) );
		if ( $module && ! in_array( $module, $this->allowed_modules(), true ) ) {
			return new \WP_Error( 'bxc_forbidden', 'Sin acceso a ese módulo.', array( 'status' => 403 ) );
		}
		[ $rows, $tot ] = $this->c->get( 'media' )->query(
			array( 'module' => $module, 'modules' => $this->allowed_modules(), 'client_id' => absint( $r->get_param( 'client_id' ) ), 'type' => sanitize_text_field( (string) $r->get_param( 'type' ) ), 'search' => $r->get_param( 'search' ) ),
			$p->per_page,
			$p->offset()
		);
		return $p->response( $rows, $tot );
	}

	public function show( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$m = $this->c->get( 'media' )->get( (int) $r['id'] );
		if ( ! $m || ! in_array( $m['module'], $this->allowed_modules(), true ) ) {
			return new \WP_Error( 'bxc_not_found', 'Archivo no encontrado.', array( 'status' => 404 ) );
		}
		return new \WP_REST_Response( $m );
	}

	public function delete( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$m = $this->c->get( 'media' )->get( (int) $r['id'] );
		if ( ! $m || ! in_array( $m['module'], $this->allowed_modules(), true ) ) {
			return new \WP_Error( 'bxc_not_found', 'Archivo no encontrado.', array( 'status' => 404 ) );
		}
		$this->c->get( 'media' )->delete( (int) $r['id'] );
		$this->c->get( 'relations' )->delete_for_record( 'media', (int) $r['id'] );
		return new \WP_REST_Response( array( 'deleted' => true ) );
	}
}
