<?php
namespace BXC\Core\Rest;

use BXC\Core\Support\Pagination;

defined( 'ABSPATH' ) || exit;

final class AuditController extends BaseController {
	public function register(): void {
		$this->route( '/audit', 'GET', array( $this, 'index' ), 'bxc_view_audit', Pagination::args() );
		$this->route( '/audit/export', 'GET', array( $this, 'export' ), 'bxc_view_audit' );
	}

	private function filters( \WP_REST_Request $r ): array {
		return array(
			'module'      => sanitize_key( (string) $r->get_param( 'module' ) ),
			'action'      => sanitize_key( (string) $r->get_param( 'action' ) ),
			'object_type' => sanitize_key( (string) $r->get_param( 'object_type' ) ),
			'object_id'   => sanitize_text_field( (string) $r->get_param( 'object_id' ) ),
			'user_id'     => absint( $r->get_param( 'user_id' ) ),
			'search'      => sanitize_text_field( (string) $r->get_param( 'search' ) ),
			'from'        => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $r->get_param( 'from' ) ) ? $r->get_param( 'from' ) . ' 00:00:00' : '',
			'to'          => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $r->get_param( 'to' ) ) ? $r->get_param( 'to' ) . ' 23:59:59' : '',
		);
	}

	public function index( \WP_REST_Request $r ): \WP_REST_Response {
		$p              = Pagination::from_request( $r );
		[ $rows, $tot ] = $this->c->get( 'audit' )->query( $this->filters( $r ), $p->per_page, $p->offset() );
		$names          = array();
		foreach ( $rows as &$row ) {
			$uid = (int) $row['user_id'];
			if ( ! isset( $names[ $uid ] ) ) {
				$u             = $uid ? get_userdata( $uid ) : null;
				$names[ $uid ] = $u ? $u->display_name : 'Sistema';
			}
			$row['user'] = $names[ $uid ];
		}
		return $p->response( $rows, $tot );
	}

	/** Exportación CSV (máx. 5000 filas por solicitud). */
	public function export( \WP_REST_Request $r ): \WP_REST_Response {
		[ $rows ] = $this->c->get( 'audit' )->query( $this->filters( $r ), 5000, 0 );
		$fh       = fopen( 'php://temp', 'w+' );
		fputcsv( $fh, array( 'id', 'fecha_utc', 'usuario', 'modulo', 'accion', 'objeto', 'objeto_id', 'mensaje', 'ip' ) );
		foreach ( $rows as $row ) {
			$cells = array( $row['id'], $row['created_at'], $row['user_id'], $row['module'], $row['action'], $row['object_type'], $row['object_id'], $row['message'], $row['ip'] );
			// Evita inyección de fórmulas en hojas de cálculo.
			$cells = array_map( static fn( $v ) => preg_match( '/^[=+\-@]/', (string) $v ) ? "'" . $v : $v, $cells );
			fputcsv( $fh, $cells );
		}
		rewind( $fh );
		$csv = stream_get_contents( $fh );
		fclose( $fh );
		$this->c->get( 'audit' )->log( 'core', 'audit_exported', sprintf( 'Exportación de auditoría (%d filas).', count( $rows ) ) );
		return new \WP_REST_Response( array( 'filename' => 'auditoria-' . gmdate( 'Ymd-His' ) . '.csv', 'content' => $csv ) );
	}
}
