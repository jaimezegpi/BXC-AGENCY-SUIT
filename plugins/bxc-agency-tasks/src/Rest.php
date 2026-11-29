<?php
namespace BXC\Tasks;

use BXC\Core\Security\Access;
use BXC\Core\Support\Pagination;

defined( 'ABSPATH' ) || exit;

/**
 * REST /bxc/v1/tasks/…
 */
final class Rest {
	private const NS = 'bxc/v1';

	private function svc(): Service {
		return bxc_core_service( 'tasks.service' );
	}

	public function register(): void {
		$id   = array( 'id' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ) );
		$view = Access::rest( 'bxc_tasks_view' );
		$edit = Access::rest( 'bxc_tasks_edit' );
		$del  = Access::rest( 'bxc_tasks_delete' );
		$b    = '/tasks/items';
		register_rest_route( self::NS, $b, array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'index' ), 'permission_callback' => $view, 'args' => Pagination::args() ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'create' ), 'permission_callback' => $edit ),
		) );
		register_rest_route( self::NS, $b . '/(?P<id>\d+)', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'show' ), 'permission_callback' => $view, 'args' => $id ),
			array( 'methods' => 'PUT', 'callback' => array( $this, 'update' ), 'permission_callback' => $edit, 'args' => $id ),
			array( 'methods' => 'DELETE', 'callback' => array( $this, 'delete' ), 'permission_callback' => $del, 'args' => $id ),
		) );
		register_rest_route( self::NS, $b . '/(?P<id>\d+)/duplicate', array( 'methods' => 'POST', 'callback' => array( $this, 'duplicate' ), 'permission_callback' => $edit, 'args' => $id ) );
		register_rest_route( self::NS, $b . '/(?P<id>\d+)/move', array( 'methods' => 'POST', 'callback' => array( $this, 'move' ), 'permission_callback' => $edit, 'args' => $id ) );
		register_rest_route( self::NS, $b . '/(?P<id>\d+)/dependencies', array( 'methods' => 'POST', 'callback' => array( $this, 'add_dep' ), 'permission_callback' => $edit, 'args' => $id ) );
		register_rest_route( self::NS, $b . '/(?P<id>\d+)/dependencies/(?P<dep>\d+)', array( 'methods' => 'DELETE', 'callback' => array( $this, 'del_dep' ), 'permission_callback' => $edit, 'args' => $id ) );
		register_rest_route( self::NS, $b . '/(?P<id>\d+)/comments', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'comments' ), 'permission_callback' => $view, 'args' => $id ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'add_comment' ), 'permission_callback' => $view, 'args' => $id ),
		) );
		register_rest_route( self::NS, '/tasks/comments/(?P<id>\d+)', array(
			array( 'methods' => 'PUT', 'callback' => array( $this, 'edit_comment' ), 'permission_callback' => $view, 'args' => $id ),
			array( 'methods' => 'DELETE', 'callback' => array( $this, 'delete_comment' ), 'permission_callback' => $view, 'args' => $id ),
		) );
		register_rest_route( self::NS, $b . '/(?P<id>\d+)/attachments', array( 'methods' => 'POST', 'callback' => array( $this, 'attach' ), 'permission_callback' => $edit, 'args' => $id ) );
		register_rest_route( self::NS, $b . '/(?P<id>\d+)/attachments/(?P<type>asset|media)/(?P<ref>\d+)', array( 'methods' => 'DELETE', 'callback' => array( $this, 'detach' ), 'permission_callback' => $edit, 'args' => $id ) );
		register_rest_route( self::NS, $b . '/(?P<id>\d+)/history', array( 'methods' => 'GET', 'callback' => array( $this, 'history' ), 'permission_callback' => $view, 'args' => $id + Pagination::args() ) );
		register_rest_route( self::NS, '/tasks/stats', array( 'methods' => 'GET', 'callback' => array( $this, 'stats' ), 'permission_callback' => $view ) );
		register_rest_route( self::NS, '/tasks/board', array( 'methods' => 'GET', 'callback' => array( $this, 'board' ), 'permission_callback' => $view ) );
		register_rest_route( self::NS, '/tasks/range', array( 'methods' => 'GET', 'callback' => array( $this, 'range' ), 'permission_callback' => $view ) );
		register_rest_route( self::NS, '/tasks/bulk', array( 'methods' => 'POST', 'callback' => array( $this, 'bulk' ), 'permission_callback' => $edit ) );
	}

	/** Filtros comunes desde la petición. */
	private function filters( \WP_REST_Request $r ): array {
		$f = array();
		foreach ( array( 'search', 'status', 'priority', 'origin_module', 'due_from', 'due_to', 'orderby', 'order' ) as $k ) {
			if ( null !== $r->get_param( $k ) && '' !== $r->get_param( $k ) ) {
				$f[ $k ] = is_array( $r->get_param( $k ) ) ? array_map( 'sanitize_text_field', $r->get_param( $k ) ) : sanitize_text_field( (string) $r->get_param( $k ) );
			}
		}
		foreach ( array( 'owner_id', 'user_id', 'client_id', 'campaign_id', 'origin_id' ) as $k ) {
			if ( $r->get_param( $k ) ) {
				$f[ $k ] = absint( $r->get_param( $k ) );
			}
		}
		if ( rest_sanitize_boolean( $r->get_param( 'unassigned' ) ) ) {
			$f['unassigned'] = true;
		}
		if ( 'me' === $r->get_param( 'mine' ) || rest_sanitize_boolean( $r->get_param( 'mine' ) ) ) {
			$f['user_id'] = get_current_user_id();
		}
		if ( null !== $r->get_param( 'parent_id' ) && '' !== $r->get_param( 'parent_id' ) ) {
			$f['parent_id'] = (int) $r->get_param( 'parent_id' );
		}
		$f['include_archived'] = rest_sanitize_boolean( $r->get_param( 'include_archived' ) );
		$f['overdue']          = rest_sanitize_boolean( $r->get_param( 'overdue' ) );
		return $f;
	}

	public function index( \WP_REST_Request $r ): \WP_REST_Response {
		$p             = Pagination::from_request( $r );
		[ $rows, $tot ] = $this->svc()->query( $this->filters( $r ), $p->per_page, $p->offset() );
		return $p->response( $rows, $tot );
	}

	/** Kanban: columnas por estado (o por responsable), máx. 100 tarjetas por columna. */
	public function board( \WP_REST_Request $r ): \WP_REST_Response {
		$f     = $this->filters( $r );
		$group = 'owner' === $r->get_param( 'group' ) ? 'owner' : 'status';
		$cols  = array();
		if ( 'owner' === $group ) {
			$users = array_merge( array( array( 'id' => 0, 'name' => 'Sin responsable' ) ), \BXC\Core\Rest\SystemController::team_members() );
			foreach ( $users as $u ) {
				$q              = $u['id'] ? array( 'owner_id' => $u['id'] ) : array( 'unassigned' => true );
				[ $rows, $tot ] = $this->svc()->query( array_merge( $f, $q, array( 'orderby' => 'due' ) ), 100, 0 );
				if ( $u['id'] || $tot ) {
					$cols[] = array( 'key' => (string) $u['id'], 'label' => $u['name'], 'total' => $tot, 'items' => $rows );
				}
			}
		} else {
			$statuses = array_keys( Service::STATUSES );
			if ( empty( $f['include_archived'] ) ) {
				$statuses = array_diff( $statuses, array( 'archived' ) );
			}
			foreach ( $statuses as $s ) {
				[ $rows, $tot ] = $this->svc()->query( array_merge( $f, array( 'status' => $s, 'orderby' => 'position', 'order' => 'asc' ) ), 100, 0 );
				$cols[]         = array( 'key' => $s, 'label' => Service::STATUSES[ $s ], 'total' => $tot, 'items' => $rows );
			}
		}
		return new \WP_REST_Response( array( 'group' => $group, 'columns' => $cols ) );
	}

	/** Calendario / cronograma: tareas que se solapan con [from, to] (máx. 92 días). */
	public function range( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$from = (string) $r->get_param( 'from' );
		$to   = (string) $r->get_param( 'to' );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) || $to < $from || ( strtotime( $to ) - strtotime( $from ) ) > 92 * DAY_IN_SECONDS ) {
			return new \WP_Error( 'bxc_range', 'Rango de fechas no válido (máximo 92 días).', array( 'status' => 400 ) );
		}
		$f               = $this->filters( $r );
		$f['range_from'] = $from;
		$f['range_to']   = $to;
		$f['parent_id']  = (int) ( $f['parent_id'] ?? -1 );
		$f['orderby']    = 'due';
		[ $rows, $tot ]  = $this->svc()->query( $f, 500, 0 );
		return new \WP_REST_Response( array( 'items' => $rows, 'total' => $tot, 'truncated' => $tot > 500 ) );
	}

	public function show( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$t = $this->svc()->get( (int) $r['id'], true );
		return $t ? new \WP_REST_Response( $t ) : new \WP_Error( 'bxc_not_found', 'Tarea no encontrada.', array( 'status' => 404 ) );
	}

	private function out( int|\WP_Error $id, int $status = 200 ): \WP_REST_Response|\WP_Error {
		return is_wp_error( $id ) ? $id : new \WP_REST_Response( $this->svc()->get( $id, true ), $status );
	}

	public function create( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$in = (array) $r->get_json_params();
		// El origen debe ser un módulo al que el usuario tenga acceso.
		if ( ! empty( $in['origin_module'] ) && 'clients' !== $in['origin_module'] ) {
			$m = bxc_core()->modules()->get( sanitize_key( (string) $in['origin_module'] ) );
			if ( $m && ! current_user_can( $m->access_cap ) ) {
				return new \WP_Error( 'bxc_forbidden', 'Sin acceso al módulo de origen.', array( 'status' => 403 ) );
			}
		}
		return $this->out( $this->svc()->create( $in ), 201 );
	}

	public function update( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		return $this->out( $this->svc()->update( (int) $r['id'], (array) $r->get_json_params() ) );
	}

	public function delete( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$res = $this->svc()->delete( (int) $r['id'] );
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( array( 'deleted' => true ) );
	}

	public function duplicate( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		return $this->out( $this->svc()->duplicate( (int) $r['id'], false !== $r->get_param( 'subtasks' ) ), 201 );
	}

	public function move( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$status = sanitize_key( (string) $r->get_param( 'status' ) );
		if ( ! isset( Service::STATUSES[ $status ] ) ) {
			return new \WP_Error( 'bxc_status', 'Estado no válido.', array( 'status' => 400 ) );
		}
		$res = $this->svc()->move( (int) $r['id'], $status, (array) $r->get_param( 'order' ) );
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( $this->svc()->get( (int) $r['id'] ) );
	}

	public function add_dep( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$res = $this->svc()->add_dependency( (int) $r['id'], absint( $r->get_param( 'depends_on' ) ) );
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( array( 'dependencies' => $this->svc()->dependencies( (int) $r['id'] ) ), 201 );
	}

	public function del_dep( \WP_REST_Request $r ): \WP_REST_Response {
		$this->svc()->remove_dependency( (int) $r['id'], (int) $r['dep'] );
		return new \WP_REST_Response( array( 'dependencies' => $this->svc()->dependencies( (int) $r['id'] ) ) );
	}

	public function comments( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		if ( ! $this->svc()->exists( (int) $r['id'] ) ) {
			return new \WP_Error( 'bxc_not_found', 'Tarea no encontrada.', array( 'status' => 404 ) );
		}
		return new \WP_REST_Response( $this->svc()->comments( (int) $r['id'] ) );
	}

	public function add_comment( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$kind = (string) $r->get_param( 'kind' );
		if ( 'progress' === $kind && ! current_user_can( 'bxc_tasks_edit' ) && ! in_array( get_current_user_id(), array_merge( array( $this->svc()->get( (int) $r['id'] )['owner_id'] ?? 0 ), $this->svc()->collaborators( (int) $r['id'] ) ), true ) ) {
			return new \WP_Error( 'bxc_forbidden', 'Solo los participantes pueden registrar avances.', array( 'status' => 403 ) );
		}
		$cid = $this->svc()->add_comment( (int) $r['id'], (string) $r->get_param( 'body' ), $kind, null !== $r->get_param( 'progress' ) ? (int) $r->get_param( 'progress' ) : null );
		return is_wp_error( $cid ) ? $cid : new \WP_REST_Response( $this->svc()->comments( (int) $r['id'] ), 201 );
	}

	/** Solo el autor puede editar; autor o quien pueda eliminar tareas puede borrar. */
	private function own_comment( int $cid, bool $allow_moderator ): array|\WP_Error {
		$c = $this->svc()->get_comment( $cid );
		if ( ! $c ) {
			return new \WP_Error( 'bxc_not_found', 'Comentario no encontrado.', array( 'status' => 404 ) );
		}
		if ( (int) $c['user_id'] !== get_current_user_id() && ! ( $allow_moderator && current_user_can( 'bxc_tasks_delete' ) ) ) {
			return new \WP_Error( 'bxc_forbidden', 'Solo el autor puede modificar este comentario.', array( 'status' => 403 ) );
		}
		return $c;
	}

	public function edit_comment( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$c = $this->own_comment( (int) $r['id'], false );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$res = $this->svc()->update_comment( (int) $r['id'], (string) $r->get_param( 'body' ) );
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( $this->svc()->comments( (int) $c['task_id'] ) );
	}

	public function delete_comment( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$c = $this->own_comment( (int) $r['id'], true );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$this->svc()->delete_comment( (int) $r['id'] );
		return new \WP_REST_Response( $this->svc()->comments( (int) $c['task_id'] ) );
	}

	/** Adjuntar: asset_id (biblioteca) o archivo multipart "file". */
	public function attach( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$id = (int) $r['id'];
		if ( ! $this->svc()->exists( $id ) ) {
			return new \WP_Error( 'bxc_not_found', 'Tarea no encontrada.', array( 'status' => 404 ) );
		}
		if ( $r->get_param( 'asset_id' ) ) {
			$res = $this->svc()->attach_asset( $id, absint( $r->get_param( 'asset_id' ) ) );
		} else {
			$f = $r->get_file_params()['file'] ?? null;
			if ( ! $f || UPLOAD_ERR_OK !== (int) $f['error'] ) {
				return new \WP_Error( 'bxc_no_files', 'No se recibió el archivo.', array( 'status' => 400 ) );
			}
			if ( (int) $f['size'] > wp_max_upload_size() ) {
				return new \WP_Error( 'bxc_too_big', 'Supera el tamaño máximo permitido.', array( 'status' => 400 ) );
			}
			if ( ! is_uploaded_file( $f['tmp_name'] ) && ! apply_filters( 'bxc_tasks_allow_local_upload', false, $f ) ) {
				return new \WP_Error( 'bxc_file', 'Archivo no válido.', array( 'status' => 400 ) );
			}
			$res = $this->svc()->attach_file( $id, $f['tmp_name'], sanitize_file_name( (string) $f['name'] ) );
		}
		if ( is_wp_error( $res ) && empty( $res->get_error_data()['status'] ) ) {
			$res->add_data( array( 'status' => 400 ) );
		}
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( $this->svc()->attachments( $id ), 201 );
	}

	public function detach( \WP_REST_Request $r ): \WP_REST_Response {
		$this->svc()->detach( (int) $r['id'], (string) $r['type'], (int) $r['ref'] );
		return new \WP_REST_Response( $this->svc()->attachments( (int) $r['id'] ) );
	}

	public function history( \WP_REST_Request $r ): \WP_REST_Response {
		$p              = Pagination::from_request( $r );
		[ $rows, $tot ] = bxc_core_service( 'audit' )->query( array( 'object_type' => 'bxc_task', 'object_id' => (string) (int) $r['id'] ), $p->per_page, $p->offset() );
		foreach ( $rows as &$row ) {
			$u           = (int) $row['user_id'] ? get_userdata( (int) $row['user_id'] ) : null;
			$row['user'] = $u ? $u->display_name : 'Sistema';
		}
		return $p->response( $rows, $tot );
	}

	public function stats( \WP_REST_Request $r ): \WP_REST_Response {
		$f = array();
		foreach ( array( 'client_id', 'campaign_id', 'owner_id', 'origin_id' ) as $k ) {
			if ( $r->get_param( $k ) ) {
				$f[ $k ] = absint( $r->get_param( $k ) );
			}
		}
		if ( $r->get_param( 'origin_module' ) ) {
			$f['origin_module'] = sanitize_key( (string) $r->get_param( 'origin_module' ) );
		}
		if ( rest_sanitize_boolean( $r->get_param( 'mine' ) ) ) {
			$f['owner_id'] = get_current_user_id();
		}
		return new \WP_REST_Response( $this->svc()->stats( $f ) );
	}

	/** Acciones masivas: status, assign (owner_id), archive. */
	public function bulk( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$ids    = array_slice( array_filter( array_map( 'absint', (array) $r->get_param( 'ids' ) ) ), 0, 200 );
		$action = sanitize_key( (string) $r->get_param( 'action' ) );
		$patch  = match ( $action ) {
			'status'  => array( 'status' => sanitize_key( (string) $r->get_param( 'status' ) ) ),
			'assign'  => array( 'owner_id' => absint( $r->get_param( 'owner_id' ) ) ),
			'archive' => array( 'status' => 'archived' ),
			default   => null,
		};
		if ( ! $ids || null === $patch ) {
			return new \WP_Error( 'bxc_bulk', 'Acción o selección no válida.', array( 'status' => 400 ) );
		}
		$done = 0;
		$errs = array();
		foreach ( $ids as $id ) {
			$res = $this->svc()->update( $id, $patch );
			if ( is_wp_error( $res ) ) {
				$errs[] = array( 'id' => $id, 'message' => $res->get_error_message() );
			} else {
				++$done;
			}
		}
		return new \WP_REST_Response( array( 'updated' => $done, 'errors' => $errs ) );
	}
}
