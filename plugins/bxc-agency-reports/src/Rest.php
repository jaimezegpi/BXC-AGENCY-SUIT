<?php
namespace BXC\Reports;

use BXC\Core\Rest\RestApi;
use BXC\Core\Security\Access;

defined( 'ABSPATH' ) || exit;

/** Endpoints propios de REPORTS (bxc/v1/reports/…). */
final class Rest {
	public function register(): void {
		$ns   = 'bxc/v1';
		$id   = array( 'id' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ) );
		$view = Access::rest( 'bxc_reports_view' );
		$edit = Access::rest( 'bxc_reports_edit' );
		register_rest_route( $ns, '/reports/meta', array( 'methods' => 'GET', 'callback' => array( $this, 'meta' ), 'permission_callback' => $view ) );
		register_rest_route( $ns, '/reports/preview', array( 'methods' => 'POST', 'callback' => array( $this, 'preview' ), 'permission_callback' => $edit ) );
		register_rest_route( $ns, '/reports/image', array( 'methods' => 'POST', 'callback' => array( $this, 'image' ), 'permission_callback' => $edit ) );
		register_rest_route( $ns, '/reports/recent', array( 'methods' => 'GET', 'callback' => array( $this, 'recent' ), 'permission_callback' => $view ) );
		register_rest_route( $ns, '/reports/items/(?P<id>\d+)/generate', array( 'methods' => 'POST', 'callback' => array( $this, 'generate' ), 'permission_callback' => $edit, 'args' => $id ) );
		register_rest_route( $ns, '/reports/items/(?P<id>\d+)/versions', array( 'methods' => 'GET', 'callback' => array( $this, 'versions' ), 'permission_callback' => $view, 'args' => $id ) );
		register_rest_route( $ns, '/reports/items/(?P<id>\d+)/template', array( 'methods' => 'POST', 'callback' => array( $this, 'save_as_template' ), 'permission_callback' => $edit, 'args' => $id ) );
		register_rest_route( $ns, '/reports/versions/(?P<id>\d+)', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'version' ), 'permission_callback' => $view, 'args' => $id ),
			array( 'methods' => 'DELETE', 'callback' => array( $this, 'delete_version' ), 'permission_callback' => Access::rest( 'bxc_reports_delete' ), 'args' => $id ),
		) );
		register_rest_route( $ns, '/reports/versions/(?P<id>\d+)/(?P<kind>pdf|html)', array( 'methods' => 'GET', 'callback' => array( $this, 'download' ), 'permission_callback' => $view, 'args' => $id ) );
		register_rest_route( $ns, '/reports/templates', array(
			array( 'methods' => 'GET', 'callback' => static fn() => new \WP_REST_Response( Templates::catalog() ), 'permission_callback' => $view ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'template_save' ), 'permission_callback' => $edit ),
		) );
		register_rest_route( $ns, '/reports/templates/(?P<tid>tpl_[a-z0-9]{10})', array(
			array( 'methods' => 'PUT', 'callback' => array( $this, 'template_save' ), 'permission_callback' => $edit ),
			array( 'methods' => 'DELETE', 'callback' => array( $this, 'template_delete' ), 'permission_callback' => $edit ),
		) );
	}

	public function meta(): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'presets'       => Module::PRESETS,
				'statuses'      => Module::STATUSES,
				'section_types' => Sections::TYPES,
				'displays'      => array( 'all' => 'Todo', 'kpis' => 'Indicadores', 'chart' => 'Gráfico', 'table' => 'Tabla' ),
				'sources'       => Sources::catalog(),
				'pdf_available' => Pdf::available(),
				'async_threshold' => Service::async_threshold(),
				'keep_versions' => (int) apply_filters( 'bxc_reports_keep_versions', Versions::KEEP ),
				'can'           => array(
					'edit'    => current_user_can( 'bxc_reports_edit' ),
					'delete'  => current_user_can( 'bxc_reports_delete' ),
					'publish' => current_user_can( 'bxc_reports_publish' ),
				),
			) + Templates::catalog()
		);
	}

	public function preview( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$html = bxc_core_service( 'reports.service' )->preview( (array) $r->get_json_params() );
		return is_wp_error( $html ) ? $html : RestApi::raw( $html, 'text/html; charset=utf-8' );
	}

	public function generate( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$mode = in_array( $r->get_param( 'mode' ), array( 'auto', 'inline', 'async' ), true ) ? $r->get_param( 'mode' ) : 'auto';
		$res  = bxc_core_service( 'reports.service' )->generate( (int) $r['id'], $mode );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new \WP_REST_Response( $res, $res['async'] ? 202 : 201 );
	}

	public function versions( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		if ( ! Module::type()->exists( (int) $r['id'] ) ) {
			return new \WP_Error( 'bxc_not_found', 'Informe no encontrado.', array( 'status' => 404 ) );
		}
		$per              = min( 50, max( 1, (int) ( $r->get_param( 'per_page' ) ?: 20 ) ) );
		$page             = max( 1, (int) $r->get_param( 'page' ) );
		[ $items, $total ] = Versions::list( (int) $r['id'], $per, ( $page - 1 ) * $per );
		return new \WP_REST_Response( array( 'items' => $items, 'total' => $total, 'page' => $page, 'pages' => (int) ceil( $total / $per ), 'pending' => bxc_core_service( 'reports.service' )->pending( (int) $r['id'] ) ) );
	}

	public function version( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$raw = Versions::raw( (int) $r['id'] );
		if ( ! $raw ) {
			return new \WP_Error( 'bxc_not_found', 'Versión no encontrada.', array( 'status' => 404 ) );
		}
		$out = Versions::row( $raw );
		if ( $r->get_param( 'snapshot' ) ) {
			$out['snapshot'] = json_decode( (string) $raw['snapshot'], true );
		}
		return new \WP_REST_Response( $out );
	}

	public function delete_version( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$v = Versions::get( (int) $r['id'] );
		if ( ! $v ) {
			return new \WP_Error( 'bxc_not_found', 'Versión no encontrada.', array( 'status' => 404 ) );
		}
		if ( in_array( $v['status'], array( 'queued', 'running' ), true ) ) {
			return new \WP_Error( 'bxc_busy', 'No se puede eliminar una versión en generación.', array( 'status' => 409 ) );
		}
		Versions::delete( $v['id'] );
		bxc_core_service( 'audit' )->log( Module::ID, 'version_deleted', sprintf( 'Versión %d eliminada.', $v['version'] ), 'bxc_report', $v['report_id'] );
		bxc_core_service( 'summary' )->invalidate( Module::ID );
		return new \WP_REST_Response( array( 'deleted' => true ) );
	}

	public function download( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$kind = 'pdf' === $r['kind'] ? 'pdf' : 'html';
		$f    = bxc_core_service( 'reports.service' )->file( (int) $r['id'], $kind );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		$v = Versions::get( (int) $r['id'] );
		bxc_core_service( 'audit' )->log( Module::ID, 'downloaded', sprintf( 'Descarga %s de la versión %d.', strtoupper( $kind ), $v['version'] ), 'bxc_report', $v['report_id'] );
		return RestApi::raw( $f['bytes'], $f['mime'], $f['filename'], 'html' === $kind || (bool) $r->get_param( 'inline' ) );
	}

	/** Imagen o logotipo del informe: archivo ráster privado de REPORTS (máx. 3 MB) en la gestión multimedia del Core. */
	public function image( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$f = $r->get_file_params()['file'] ?? null;
		if ( ! $f || ! empty( $f['error'] ) || empty( $f['tmp_name'] ) ) {
			return new \WP_Error( 'bxc_upload', 'No se recibió el archivo.', array( 'status' => 400 ) );
		}
		if ( ! is_uploaded_file( $f['tmp_name'] ) && ! apply_filters( 'bxc_reports_allow_local_upload', false, $f ) ) {
			return new \WP_Error( 'bxc_upload', 'Carga no válida.', array( 'status' => 400 ) );
		}
		if ( (int) $f['size'] > 3 * MB_IN_BYTES ) {
			return new \WP_Error( 'bxc_upload', 'La imagen supera 3 MB.', array( 'status' => 400 ) );
		}
		$name = sanitize_file_name( (string) $f['name'] );
		$info = @getimagesize( $f['tmp_name'] ); // phpcs:ignore
		if ( ! in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), array( 'png', 'jpg', 'jpeg', 'gif' ), true ) || ! $info || ! in_array( $info['mime'], array( 'image/png', 'image/jpeg', 'image/gif' ), true ) ) {
			return new \WP_Error( 'bxc_upload', 'La imagen debe ser PNG, JPG o GIF.', array( 'status' => 400 ) );
		}
		$id = bxc_core_service( 'media' )->store_file( $f['tmp_name'], array( 'module' => Module::ID, 'filename' => $name, 'title' => $name, 'visibility' => 'private' ), true );
		if ( is_wp_error( $id ) ) {
			$id->add_data( array( 'status' => 400 ) );
			return $id;
		}
		$m = bxc_core_service( 'media' )->get( $id );
		return new \WP_REST_Response( array( 'media_id' => $id, 'name' => $m['title'] ?? $name, 'url' => $m['url'] ?? '' ), 201 );
	}

	public function recent( \WP_REST_Request $r ): \WP_REST_Response {
		$f = array( 'include_archived' => true );
		foreach ( array( 'client_id' ) as $k ) {
			if ( $r->get_param( $k ) ) {
				$f[ $k ] = absint( $r->get_param( $k ) );
			}
		}
		[ $items ] = Module::type()->query( $f, 200, 0 );
		$titles    = array_column( $items, 'title', 'id' );
		$rows      = Versions::recent( array_keys( $titles ), min( 20, max( 1, (int) ( $r->get_param( 'limit' ) ?: 10 ) ) ) );
		foreach ( $rows as &$v ) {
			$v['report_title'] = $titles[ $v['report_id'] ] ?? '';
		}
		return new \WP_REST_Response( array( 'items' => $rows ) );
	}

	public function save_as_template( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$rec = Module::type()->get( (int) $r['id'] );
		if ( ! $rec ) {
			return new \WP_Error( 'bxc_not_found', 'Informe no encontrado.', array( 'status' => 404 ) );
		}
		$in  = (array) $r->get_json_params();
		$res = Templates::save( array( 'name' => $in['name'] ?? $rec['title'], 'description' => $in['description'] ?? '', 'report_type' => $rec['report_type'], 'design' => $rec['template'], 'sections' => $rec['sections'], 'branding' => $rec['branding'] ) );
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( $res, 201 );
	}

	public function template_save( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$res = Templates::save( (array) $r->get_json_params(), (string) ( $r['tid'] ?? '' ) );
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( $res, $r['tid'] ? 200 : 201 );
	}

	public function template_delete( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		return Templates::delete( (string) $r['tid'] ) ? new \WP_REST_Response( array( 'deleted' => true ) ) : new \WP_Error( 'bxc_not_found', 'Plantilla no encontrada.', array( 'status' => 404 ) );
	}
}
