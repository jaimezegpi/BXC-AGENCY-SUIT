<?php
namespace BXC\Tasks;

use BXC\Core\Frontend\Router;

defined( 'ABSPATH' ) || exit;

/**
 * Servicio de tareas (bxc_core_service( 'tasks.service' )). Toda la lógica de negocio vive aquí;
 * REST y otros módulos la consumen.
 */
final class Service {
	public const STATUSES   = array(
		'pending'     => 'Pendiente',
		'in_progress' => 'En proceso',
		'review'      => 'En revisión',
		'approved'    => 'Aprobada',
		'rejected'    => 'Rechazada',
		'done'        => 'Finalizada',
		'archived'    => 'Archivada',
	);
	public const PRIORITIES = array( 'low' => 'Baja', 'normal' => 'Normal', 'high' => 'Alta', 'urgent' => 'Urgente' );
	/** Estados que se consideran cerrados (no cuentan como pendientes ni atrasados). */
	public const CLOSED     = array( 'approved', 'done', 'archived', 'rejected' );
	/** Estados que satisfacen una dependencia. */
	public const SATISFIED  = array( 'approved', 'done' );

	private function t( string $name = 'bxc_tasks' ): string {
		global $wpdb;
		return $wpdb->prefix . $name;
	}

	public static function today(): string {
		return wp_date( 'Y-m-d' );
	}

	/* ================================================================ Lectura */

	public function exists( int $id ): bool {
		global $wpdb;
		return $id > 0 && (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$this->t()} WHERE id = %d", $id ) ); // phpcs:ignore
	}

	/** @return array<string,mixed>|null */
	public function get( int $id, bool $full = false ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->t()} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore
		if ( ! $row ) {
			return null;
		}
		$rows = $this->hydrate( array( $row ) );
		$task = $rows[0];
		if ( $full ) {
			$task['subtasks']     = $this->query( array( 'parent_id' => $id, 'include_archived' => true, 'orderby' => 'position', 'order' => 'asc' ), 200, 0 )[0];
			$task['dependencies'] = $this->dependencies( $id );
			$task['blocking']     = $this->blocking( $id );
			$task['attachments']  = $this->attachments( $id );
			$task['origin']       = $this->origin( $task['origin_module'], (int) $task['origin_id'] );
			$task['parent']       = $task['parent_id'] ? $this->brief( (int) $task['parent_id'] ) : null;
		}
		return $task;
	}

	/** @return array{id:int,title:string,status:string}|null */
	public function brief( int $id ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT id, title, status, due_date FROM {$this->t()} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore
		return $r ? array( 'id' => (int) $r['id'], 'title' => $r['title'], 'status' => $r['status'], 'due_date' => $r['due_date'], 'route' => 'tasks/' . $r['id'] ) : null;
	}

	/**
	 * @param array<string,mixed> $f search, status (str|array), owner_id, user_id (responsable o colaborador), client_id, campaign_id,
	 *                               priority, parent_id (-1 = cualquiera; por defecto solo raíz), origin_module, origin_id,
	 *                               due_from, due_to, overdue, include_archived, orderby, order, ids, range_from/range_to (solapamiento)
	 * @return array{0:list<array<string,mixed>>,1:int}
	 */
	public function query( array $f, int $limit, int $offset ): array {
		global $wpdb;
		$t     = $this->t();
		$where = array( '1=1' );
		$args  = array();
		if ( ! empty( $f['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( (string) $f['search'] ) . '%';
			$where[] = '(t.title LIKE %s OR t.description LIKE %s OR t.tags LIKE %s OR t.project LIKE %s)';
			array_push( $args, $like, $like, $like, $like );
		}
		$status = array_values( array_intersect( array_map( 'sanitize_key', is_array( $f['status'] ?? null ) ? $f['status'] : array_filter( explode( ',', (string) ( $f['status'] ?? '' ) ) ) ), array_keys( self::STATUSES ) ) );
		if ( $status ) {
			$where[] = 't.status IN (' . implode( ',', array_fill( 0, count( $status ), '%s' ) ) . ')';
			array_push( $args, ...$status );
		} elseif ( empty( $f['include_archived'] ) ) {
			$where[] = "t.status <> 'archived'";
		}
		foreach ( array( 'owner_id', 'client_id', 'campaign_id', 'origin_id' ) as $k ) {
			if ( ! empty( $f[ $k ] ) ) {
				$where[] = "t.$k = %d";
				$args[]  = (int) $f[ $k ];
			}
		}
		if ( ! empty( $f['unassigned'] ) ) {
			$where[] = 't.owner_id = 0';
		}
		if ( ! empty( $f['origin_module'] ) ) {
			$where[] = 't.origin_module = %s';
			$args[]  = sanitize_key( (string) $f['origin_module'] );
		}
		if ( ! empty( $f['user_id'] ) ) {
			$where[] = "(t.owner_id = %d OR EXISTS (SELECT 1 FROM {$this->t( 'bxc_task_users' )} u WHERE u.task_id = t.id AND u.user_id = %d))";
			array_push( $args, (int) $f['user_id'], (int) $f['user_id'] );
		}
		if ( ! empty( $f['priority'] ) && isset( self::PRIORITIES[ $f['priority'] ] ) ) {
			$where[] = 't.priority = %s';
			$args[]  = $f['priority'];
		}
		$parent = $f['parent_id'] ?? ( empty( $f['search'] ) && empty( $f['ids'] ) ? 0 : -1 );
		if ( (int) $parent >= 0 ) {
			$where[] = 't.parent_id = %d';
			$args[]  = (int) $parent;
		}
		foreach ( array( 'due_from' => '>=', 'due_to' => '<=' ) as $k => $op ) {
			if ( ! empty( $f[ $k ] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $f[ $k ] ) ) {
				$where[] = "t.due_date $op %s";
				$args[]  = $f[ $k ];
			}
		}
		// Solapamiento con un rango (calendario / cronograma): [start|due] ∩ [from, to].
		if ( ! empty( $f['range_from'] ) && ! empty( $f['range_to'] ) ) {
			$where[] = '(t.due_date IS NOT NULL OR t.start_date IS NOT NULL) AND COALESCE(t.start_date, t.due_date) <= %s AND COALESCE(t.due_date, t.start_date) >= %s';
			array_push( $args, $f['range_to'], $f['range_from'] );
		}
		if ( ! empty( $f['overdue'] ) ) {
			$where[] = "t.due_date < %s AND t.status NOT IN ('approved','done','archived','rejected')";
			$args[]  = self::today();
		}
		if ( ! empty( $f['ids'] ) ) {
			$ids     = array_map( 'absint', (array) $f['ids'] );
			$where[] = 't.id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
			array_push( $args, ...$ids );
		}
		$order_map = array(
			'due'      => 'ISNULL(t.due_date), t.due_date %s, t.id DESC',
			'date'     => 't.created_at %s',
			'title'    => 't.title %s',
			'priority' => "FIELD(t.priority,'urgent','high','normal','low') %s, t.due_date ASC",
			'position' => 't.position %s, t.id ASC',
			'modified' => 't.updated_at %s',
			'status'   => "FIELD(t.status,'pending','in_progress','review','approved','rejected','done','archived') %s",
		);
		$ob    = $order_map[ $f['orderby'] ?? 'due' ] ?? $order_map['due'];
		$dir   = 'desc' === strtolower( (string) ( $f['order'] ?? 'asc' ) ) ? 'DESC' : 'ASC';
		$sqlw  = implode( ' AND ', $where );
		$total = (int) $wpdb->get_var( $args ? $wpdb->prepare( "SELECT COUNT(*) FROM $t t WHERE $sqlw", $args ) : "SELECT COUNT(*) FROM $t t WHERE $sqlw" ); // phpcs:ignore
		$sql   = "SELECT t.* FROM $t t WHERE $sqlw ORDER BY " . sprintf( $ob, $dir ) . ' LIMIT %d OFFSET %d';
		$rows  = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $args, array( $limit, $offset ) ) ), ARRAY_A ); // phpcs:ignore
		return array( $this->hydrate( (array) $rows ), $total );
	}

	/** Convierte filas en tareas listas para presentar (con colaboradores, nombres y contadores) en lote. */
	private function hydrate( array $rows ): array {
		global $wpdb;
		if ( ! $rows ) {
			return array();
		}
		$ids    = array_map( static fn( $r ) => (int) $r['id'], $rows );
		$in     = implode( ',', $ids );
		$collab = array();
		foreach ( (array) $wpdb->get_results( "SELECT task_id, user_id FROM {$this->t( 'bxc_task_users' )} WHERE task_id IN ($in)", ARRAY_A ) as $r ) { // phpcs:ignore
			$collab[ (int) $r['task_id'] ][] = (int) $r['user_id'];
		}
		$subs = array();
		foreach ( (array) $wpdb->get_results( "SELECT parent_id, COUNT(*) n, SUM(status IN ('done','approved')) d FROM {$this->t()} WHERE parent_id IN ($in) AND status <> 'archived' GROUP BY parent_id", ARRAY_A ) as $r ) { // phpcs:ignore
			$subs[ (int) $r['parent_id'] ] = array( (int) $r['n'], (int) $r['d'] );
		}
		$comments = array();
		foreach ( (array) $wpdb->get_results( "SELECT task_id, COUNT(*) n FROM {$this->t( 'bxc_task_comments' )} WHERE task_id IN ($in) GROUP BY task_id", ARRAY_A ) as $r ) { // phpcs:ignore
			$comments[ (int) $r['task_id'] ] = (int) $r['n'];
		}
		$blocked = array();
		foreach ( (array) $wpdb->get_results( "SELECT d.task_id, COUNT(*) n FROM {$this->t( 'bxc_task_deps' )} d JOIN {$this->t()} x ON x.id = d.depends_on WHERE d.task_id IN ($in) AND x.status NOT IN ('done','approved') GROUP BY d.task_id", ARRAY_A ) as $r ) { // phpcs:ignore
			$blocked[ (int) $r['task_id'] ] = (int) $r['n'];
		}
		static $names = array();
		$today = self::today();
		$out   = array();
		foreach ( $rows as $r ) {
			$id = (int) $r['id'];
			foreach ( array( 'client_id', 'campaign_id' ) as $k ) {
				$pid = (int) $r[ $k ];
				if ( $pid && ! isset( $names[ $pid ] ) ) {
					$names[ $pid ] = get_the_title( $pid );
				}
			}
			$tags   = json_decode( (string) $r['tags'], true );
			$closed = in_array( $r['status'], self::CLOSED, true );
			$out[]  = array(
				'id'             => $id,
				'parent_id'      => (int) $r['parent_id'],
				'title'          => $r['title'],
				'description'    => (string) $r['description'],
				'status'         => $r['status'],
				'status_label'   => self::STATUSES[ $r['status'] ] ?? $r['status'],
				'priority'       => $r['priority'],
				'client_id'      => (int) $r['client_id'],
				'client_name'    => (int) $r['client_id'] ? $names[ (int) $r['client_id'] ] : '',
				'campaign_id'    => (int) $r['campaign_id'],
				'campaign_name'  => (int) $r['campaign_id'] ? $names[ (int) $r['campaign_id'] ] : '',
				'project'        => $r['project'],
				'owner_id'       => (int) $r['owner_id'],
				'created_by'     => (int) $r['created_by'],
				'collaborators'  => $collab[ $id ] ?? array(),
				'start_date'     => $r['start_date'],
				'due_date'       => $r['due_date'],
				'progress'       => (int) $r['progress'],
				'position'       => (float) $r['position'],
				'tags'           => is_array( $tags ) ? $tags : array(),
				'origin_module'  => $r['origin_module'],
				'origin_id'      => (int) $r['origin_id'],
				'created_at'     => mysql_to_rfc3339( $r['created_at'] ),
				'updated_at'     => mysql_to_rfc3339( $r['updated_at'] ),
				'completed_at'   => $r['completed_at'] ? mysql_to_rfc3339( $r['completed_at'] ) : null,
				'overdue'        => ! $closed && $r['due_date'] && $r['due_date'] < $today,
				'due_soon'       => ! $closed && $r['due_date'] && $r['due_date'] >= $today && $r['due_date'] <= gmdate( 'Y-m-d', strtotime( $today . ' +2 days' ) ),
				'subtasks_total' => $subs[ $id ][0] ?? 0,
				'subtasks_done'  => $subs[ $id ][1] ?? 0,
				'comments_count' => $comments[ $id ] ?? 0,
				'blocked_by'     => $blocked[ $id ] ?? 0,
				'route'          => 'tasks/' . $id,
			);
		}
		return $out;
	}

	/* ================================================================ Escritura */

	/** @return array<string,mixed>|\WP_Error */
	private function sanitize( array $in, ?array $cur ): array|\WP_Error {
		$pick = static fn( string $k, $def ) => array_key_exists( $k, $in ) ? $in[ $k ] : ( $cur[ $k ] ?? $def );
		$d    = array(
			'title'         => mb_substr( sanitize_text_field( (string) $pick( 'title', '' ) ), 0, 255 ),
			'description'   => wp_kses( (string) $pick( 'description', '' ), array( 'a' => array( 'href' => true ), 'strong' => array(), 'em' => array(), 'br' => array(), 'p' => array(), 'ul' => array(), 'ol' => array(), 'li' => array() ) ),
			'status'        => (string) $pick( 'status', 'pending' ),
			'priority'      => (string) $pick( 'priority', 'normal' ),
			'client_id'     => absint( $pick( 'client_id', 0 ) ),
			'campaign_id'   => absint( $pick( 'campaign_id', 0 ) ),
			'project'       => mb_substr( sanitize_text_field( (string) $pick( 'project', '' ) ), 0, 120 ),
			'owner_id'      => absint( $pick( 'owner_id', 0 ) ),
			'parent_id'     => absint( $pick( 'parent_id', 0 ) ),
			'start_date'    => $pick( 'start_date', null ),
			'due_date'      => $pick( 'due_date', null ),
			'progress'      => max( 0, min( 100, (int) $pick( 'progress', 0 ) ) ),
			'origin_module' => sanitize_key( (string) $pick( 'origin_module', '' ) ),
			'origin_id'     => absint( $pick( 'origin_id', 0 ) ),
		);
		$tags      = $pick( 'tags', array() );
		$tags      = is_array( $tags ) ? $tags : explode( ',', (string) $tags );
		$d['tags'] = array_slice( array_values( array_unique( array_filter( array_map( static fn( $x ) => mb_substr( sanitize_text_field( (string) $x ), 0, 40 ), $tags ) ) ) ), 0, 20 );
		foreach ( array( 'start_date', 'due_date' ) as $k ) {
			$v       = trim( (string) $d[ $k ] );
			$d[ $k ] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) && wp_checkdate( (int) substr( $v, 5, 2 ), (int) substr( $v, 8, 2 ), (int) substr( $v, 0, 4 ), $v ) ? $v : null;
		}
		$err = static fn( string $c, string $m ) => new \WP_Error( $c, $m, array( 'status' => 400 ) );
		if ( '' === $d['title'] ) {
			return $err( 'bxc_required', 'El nombre de la tarea es obligatorio.' );
		}
		if ( ! isset( self::STATUSES[ $d['status'] ] ) ) {
			return $err( 'bxc_status', 'Estado no válido.' );
		}
		if ( ! isset( self::PRIORITIES[ $d['priority'] ] ) ) {
			return $err( 'bxc_priority', 'Prioridad no válida.' );
		}
		if ( $d['start_date'] && $d['due_date'] && $d['due_date'] < $d['start_date'] ) {
			return $err( 'bxc_dates', 'El vencimiento no puede ser anterior al inicio.' );
		}
		if ( $d['client_id'] && ! bxc_core_service( 'clients' )->exists( $d['client_id'] ) ) {
			return $err( 'bxc_client', 'El cliente indicado no existe.' );
		}
		if ( $d['campaign_id'] && 'bxc_campaign' !== get_post_type( $d['campaign_id'] ) ) {
			return $err( 'bxc_campaign', 'La campaña indicada no existe.' );
		}
		if ( $d['owner_id'] && ! user_can( $d['owner_id'], 'bxc_access_suite' ) ) {
			return $err( 'bxc_owner', 'El responsable debe tener acceso a la suite.' );
		}
		if ( $d['parent_id'] ) {
			$parent = $this->brief( $d['parent_id'] );
			if ( ! $parent ) {
				return $err( 'bxc_parent', 'La tarea principal no existe.' );
			}
			if ( $cur && $d['parent_id'] === (int) $cur['id'] ) {
				return $err( 'bxc_parent', 'Una tarea no puede ser subtarea de sí misma.' );
			}
			if ( (int) $this->get( $d['parent_id'] )['parent_id'] ) {
				return $err( 'bxc_parent', 'Solo se admite un nivel de subtareas.' );
			}
			if ( $cur && $this->query( array( 'parent_id' => (int) $cur['id'], 'include_archived' => true ), 1, 0 )[1] ) {
				return $err( 'bxc_parent', 'Una tarea con subtareas no puede convertirse en subtarea.' );
			}
		}
		if ( $d['origin_module'] && ( ! $cur || $d['origin_module'] !== $cur['origin_module'] || $d['origin_id'] !== $cur['origin_id'] ) ) {
			$m = bxc_core()->modules()->get( $d['origin_module'] );
			if ( ! $m && 'clients' !== $d['origin_module'] ) {
				return $err( 'bxc_origin', 'El módulo de origen no está registrado.' );
			}
		}
		if ( ! $d['origin_module'] ) {
			$d['origin_id'] = 0;
		}
		// Reglas de cierre: dependencias y subtareas abiertas.
		$closing = in_array( $d['status'], self::SATISFIED, true ) && ( ! $cur || ! in_array( $cur['status'], self::SATISFIED, true ) );
		if ( $closing && $cur ) {
			if ( $this->open_dependencies( (int) $cur['id'] ) ) {
				return new \WP_Error( 'bxc_blocked', 'No se puede finalizar: hay dependencias sin completar.', array( 'status' => 409 ) );
			}
			if ( $this->query( array( 'parent_id' => (int) $cur['id'], 'status' => array( 'pending', 'in_progress', 'review', 'rejected' ) ), 1, 0 )[1] ) {
				return new \WP_Error( 'bxc_open_subtasks', 'No se puede finalizar: hay subtareas abiertas.', array( 'status' => 409 ) );
			}
		}
		if ( 'done' === $d['status'] ) {
			$d['progress'] = 100;
		}
		return $d;
	}

	private function row( array $d ): array {
		return array(
			'parent_id'     => $d['parent_id'],
			'title'         => $d['title'],
			'description'   => $d['description'],
			'status'        => $d['status'],
			'priority'      => $d['priority'],
			'client_id'     => $d['client_id'],
			'campaign_id'   => $d['campaign_id'],
			'project'       => $d['project'],
			'owner_id'      => $d['owner_id'],
			'start_date'    => $d['start_date'],
			'due_date'      => $d['due_date'],
			'progress'      => $d['progress'],
			'tags'          => wp_json_encode( $d['tags'], JSON_UNESCAPED_UNICODE ),
			'origin_module' => $d['origin_module'],
			'origin_id'     => $d['origin_id'],
		);
	}

	/** @param array<string,mixed> $in Campos + collaborators (int[]) + depends_on (int[]). */
	public function create( array $in ): int|\WP_Error {
		global $wpdb;
		$d = $this->sanitize( $in, null );
		if ( is_wp_error( $d ) ) {
			return $d;
		}
		if ( $d['parent_id'] ) {
			// Hereda contexto de la tarea principal si no se indicó.
			$p = $this->get( $d['parent_id'] );
			foreach ( array( 'client_id', 'campaign_id' ) as $k ) {
				$d[ $k ] = $d[ $k ] ?: $p[ $k ];
			}
		}
		$now                = current_time( 'mysql', true );
		$row                = $this->row( $d );
		$row['created_by']  = get_current_user_id();
		$row['created_at']  = $now;
		$row['updated_at']  = $now;
		$row['position']    = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(position),0)+1 FROM {$this->t()} WHERE status = %s", $d['status'] ) ); // phpcs:ignore
		$row['completed_at'] = in_array( $d['status'], self::SATISFIED, true ) ? $now : null;
		if ( false === $wpdb->insert( $this->t(), $row ) ) {
			return new \WP_Error( 'bxc_db', 'No se pudo crear la tarea.', array( 'status' => 500 ) );
		}
		$id = (int) $wpdb->insert_id;
		$this->set_collaborators( $id, (array) ( $in['collaborators'] ?? array() ), true );
		foreach ( (array) ( $in['depends_on'] ?? array() ) as $dep ) {
			$this->add_dependency( $id, (int) $dep );
		}
		$this->sync_links( $id, $d, null );
		bxc_core_service( 'audit' )->log( Module::ID, 'created', 'Tarea creada: ' . $d['title'], 'bxc_task', $id );
		bxc_core_service( 'events' )->emit( 'task.created', array( 'id' => $id, 'origin_module' => $d['origin_module'], 'origin_id' => $d['origin_id'] ) );
		if ( $d['owner_id'] ) {
			$this->notify( $id, array( $d['owner_id'] ), 'Nueva tarea asignada: ' . $d['title'], 'Se le asignó como responsable.' . ( $d['due_date'] ? ' Vence el ' . $d['due_date'] . '.' : '' ) );
		}
		$this->invalidate();
		return $id;
	}

	public function update( int $id, array $in ): int|\WP_Error {
		global $wpdb;
		$cur = $this->get( $id );
		if ( ! $cur ) {
			return new \WP_Error( 'bxc_not_found', 'Tarea no encontrada.', array( 'status' => 404 ) );
		}
		$d = $this->sanitize( $in, $cur );
		if ( is_wp_error( $d ) ) {
			return $d;
		}
		$row               = $this->row( $d );
		$row['updated_at'] = current_time( 'mysql', true );
		if ( in_array( $d['status'], self::SATISFIED, true ) && ! in_array( $cur['status'], self::SATISFIED, true ) ) {
			$row['completed_at'] = $row['updated_at'];
		} elseif ( ! in_array( $d['status'], self::SATISFIED, true ) ) {
			$row['completed_at'] = null;
		}
		if ( $d['due_date'] !== $cur['due_date'] ) {
			$row['reminded_at'] = null; // Nuevo vencimiento: nuevo recordatorio.
		}
		$wpdb->update( $this->t(), $row, array( 'id' => $id ) );

		$changed = array();
		foreach ( $row as $k => $v ) {
			if ( in_array( $k, array( 'updated_at', 'completed_at', 'reminded_at' ), true ) ) {
				continue;
			}
			$old = 'tags' === $k ? wp_json_encode( $cur['tags'], JSON_UNESCAPED_UNICODE ) : ( $cur[ $k ] ?? null );
			if ( (string) $old !== (string) $v ) {
				$changed[] = $k;
			}
		}
		if ( array_key_exists( 'collaborators', $in ) ) {
			$added = $this->set_collaborators( $id, (array) $in['collaborators'] );
			if ( $added || count( $cur['collaborators'] ) !== count( $this->collaborators( $id ) ) ) {
				$changed[] = 'collaborators';
			}
		}
		$this->sync_links( $id, $d, $cur );
		if ( $changed ) {
			$status_changed = in_array( 'status', $changed, true );
			bxc_core_service( 'audit' )->log(
				Module::ID,
				$status_changed ? 'status_changed' : 'updated',
				$status_changed ? sprintf( 'Estado: %s → %s', self::STATUSES[ $cur['status'] ], self::STATUSES[ $d['status'] ] ) : 'Modificado: ' . implode( ', ', array_map( array( self::class, 'field_label' ), $changed ) ),
				'bxc_task',
				$id,
				array( 'fields' => $changed )
			);
			bxc_core_service( 'events' )->emit( 'task.updated', array( 'id' => $id, 'fields' => $changed, 'previous_status' => $cur['status'], 'status' => $d['status'] ) );
		}
		// Notificaciones relevantes.
		if ( $d['owner_id'] && $d['owner_id'] !== $cur['owner_id'] ) {
			$this->notify( $id, array( $d['owner_id'] ), 'Tarea reasignada: ' . $d['title'], 'Ahora es responsable de esta tarea.' );
		}
		if ( in_array( 'status', $changed, true ) ) {
			$level = in_array( $d['status'], array( 'rejected' ), true ) ? 'warning' : 'info';
			$this->notify( $id, $this->participants( $id ), 'Tarea "' . $d['title'] . '": ' . self::STATUSES[ $d['status'] ], 'Estado anterior: ' . self::STATUSES[ $cur['status'] ] . '.', $level );
			if ( in_array( $d['status'], self::SATISFIED, true ) ) {
				$this->unblocked_notify( $id );
				bxc_core_service( 'events' )->emit( 'task.completed', array( 'id' => $id, 'origin_module' => $cur['origin_module'], 'origin_id' => $cur['origin_id'] ) );
			}
		}
		if ( in_array( 'due_date', $changed, true ) && $d['due_date'] ) {
			$this->notify( $id, $this->participants( $id ), 'Cambio de vencimiento: ' . $d['title'], 'Nueva fecha: ' . $d['due_date'] . '.' );
		}
		$this->invalidate();
		return $id;
	}

	public static function field_label( string $k ): string {
		return array(
			'title'         => 'nombre',
			'description'   => 'descripción',
			'priority'      => 'prioridad',
			'client_id'     => 'cliente',
			'campaign_id'   => 'campaña',
			'project'       => 'proyecto',
			'owner_id'      => 'responsable',
			'collaborators' => 'colaboradores',
			'start_date'    => 'inicio',
			'due_date'      => 'vencimiento',
			'progress'      => 'avance',
			'tags'          => 'etiquetas',
			'parent_id'     => 'tarea principal',
			'origin_module' => 'origen',
			'origin_id'     => 'origen',
		)[ $k ] ?? $k;
	}

	/** Mueve en Kanban: nuevo estado y orden de la columna. */
	public function move( int $id, string $status, array $order = array() ): int|\WP_Error {
		global $wpdb;
		$cur = $this->get( $id );
		if ( ! $cur ) {
			return new \WP_Error( 'bxc_not_found', 'Tarea no encontrada.', array( 'status' => 404 ) );
		}
		if ( $status !== $cur['status'] ) {
			$res = $this->update( $id, array( 'status' => $status ) );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}
		$pos = 1;
		foreach ( array_slice( array_map( 'absint', $order ), 0, 500 ) as $tid ) {
			$wpdb->update( $this->t(), array( 'position' => $pos++ ), array( 'id' => $tid, 'status' => $status ) );
		}
		return $id;
	}

	public function duplicate( int $id, bool $with_subtasks = true ): int|\WP_Error {
		$t = $this->get( $id );
		if ( ! $t ) {
			return new \WP_Error( 'bxc_not_found', 'Tarea no encontrada.', array( 'status' => 404 ) );
		}
		$copy = array_merge(
			$t,
			array(
				'title'         => mb_substr( $t['title'] . ' (copia)', 0, 255 ),
				'status'        => 'pending',
				'progress'      => 0,
				'depends_on'    => wp_list_pluck( $this->dependencies( $id ), 'id' ),
			)
		);
		$new = $this->create( $copy );
		if ( ! is_wp_error( $new ) && $with_subtasks ) {
			foreach ( $this->query( array( 'parent_id' => $id ), 200, 0 )[0] as $s ) {
				$this->create( array_merge( $s, array( 'parent_id' => $new, 'status' => 'pending', 'progress' => 0 ) ) );
			}
		}
		return $new;
	}

	public function delete( int $id ): bool|\WP_Error {
		global $wpdb;
		$t = $this->get( $id );
		if ( ! $t ) {
			return new \WP_Error( 'bxc_not_found', 'Tarea no encontrada.', array( 'status' => 404 ) );
		}
		$ids = array_merge( array( $id ), array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$this->t()} WHERE parent_id = %d", $id ) ) ) ); // phpcs:ignore
		$in  = implode( ',', $ids );
		$wpdb->query( "DELETE FROM {$this->t()} WHERE id IN ($in)" ); // phpcs:ignore
		$wpdb->query( "DELETE FROM {$this->t( 'bxc_task_users' )} WHERE task_id IN ($in)" ); // phpcs:ignore
		$wpdb->query( "DELETE FROM {$this->t( 'bxc_task_deps' )} WHERE task_id IN ($in) OR depends_on IN ($in)" ); // phpcs:ignore
		$wpdb->query( "DELETE FROM {$this->t( 'bxc_task_comments' )} WHERE task_id IN ($in)" ); // phpcs:ignore
		foreach ( $ids as $tid ) {
			bxc_core_service( 'relations' )->delete_for_record( Module::ID, $tid );
		}
		bxc_core_service( 'audit' )->log( Module::ID, 'deleted', 'Tarea eliminada: ' . $t['title'] . ( count( $ids ) > 1 ? sprintf( ' (y %d subtarea/s)', count( $ids ) - 1 ) : '' ), 'bxc_task', $id );
		bxc_core_service( 'events' )->emit( 'task.deleted', array( 'id' => $id ) );
		$this->invalidate();
		return true;
	}

	/* ================================================================ Colaboradores, dependencias */

	/** @return int[] */
	public function collaborators( int $id ): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM {$this->t( 'bxc_task_users' )} WHERE task_id = %d", $id ) ) ); // phpcs:ignore
	}

	/** Sustituye el conjunto de colaboradores. Devuelve los añadidos (notificados). @return int[] */
	public function set_collaborators( int $id, array $users, bool $is_new = false ): array {
		global $wpdb;
		$want  = array_values( array_unique( array_filter( array_map( 'absint', $users ), static fn( $u ) => $u && user_can( $u, 'bxc_access_suite' ) ) ) );
		$have  = $is_new ? array() : $this->collaborators( $id );
		$added = array_values( array_diff( $want, $have ) );
		foreach ( array_diff( $have, $want ) as $u ) {
			$wpdb->delete( $this->t( 'bxc_task_users' ), array( 'task_id' => $id, 'user_id' => $u ) );
		}
		foreach ( $added as $u ) {
			$wpdb->insert( $this->t( 'bxc_task_users' ), array( 'task_id' => $id, 'user_id' => $u ) );
		}
		if ( $added ) {
			$t = $this->brief( $id );
			$this->notify( $id, $added, 'Colaboración en tarea: ' . $t['title'], 'Se le agregó como colaborador.' );
		}
		return $added;
	}

	/** @return list<array<string,mixed>> tareas de las que depende. */
	public function dependencies( int $id ): array {
		global $wpdb;
		$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT depends_on FROM {$this->t( 'bxc_task_deps' )} WHERE task_id = %d", $id ) ) ); // phpcs:ignore
		return array_values( array_filter( array_map( array( $this, 'brief' ), $ids ) ) );
	}

	/** @return list<array<string,mixed>> tareas que esperan a esta. */
	public function blocking( int $id ): array {
		global $wpdb;
		$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT task_id FROM {$this->t( 'bxc_task_deps' )} WHERE depends_on = %d", $id ) ) ); // phpcs:ignore
		return array_values( array_filter( array_map( array( $this, 'brief' ), $ids ) ) );
	}

	public function open_dependencies( int $id ): int {
		return count( array_filter( $this->dependencies( $id ), static fn( $d ) => ! in_array( $d['status'], self::SATISFIED, true ) ) );
	}

	public function add_dependency( int $id, int $depends_on ): bool|\WP_Error {
		global $wpdb;
		if ( $id === $depends_on || ! $this->exists( $depends_on ) || ! $this->exists( $id ) ) {
			return new \WP_Error( 'bxc_dep', 'Dependencia no válida.', array( 'status' => 400 ) );
		}
		// Detección de ciclos: ¿$id es alcanzable desde $depends_on?
		$seen  = array();
		$stack = array( $depends_on );
		while ( $stack ) {
			$cur = array_pop( $stack );
			if ( $cur === $id ) {
				return new \WP_Error( 'bxc_dep_cycle', 'La dependencia crearía un ciclo.', array( 'status' => 400 ) );
			}
			if ( isset( $seen[ $cur ] ) ) {
				continue;
			}
			$seen[ $cur ] = true;
			foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT depends_on FROM {$this->t( 'bxc_task_deps' )} WHERE task_id = %d", $cur ) ) as $n ) { // phpcs:ignore
				$stack[] = (int) $n;
			}
		}
		$wpdb->replace( $this->t( 'bxc_task_deps' ), array( 'task_id' => $id, 'depends_on' => $depends_on ) );
		bxc_core_service( 'audit' )->log( Module::ID, 'dependency_added', 'Dependencia agregada: #' . $depends_on, 'bxc_task', $id );
		return true;
	}

	public function remove_dependency( int $id, int $depends_on ): void {
		global $wpdb;
		if ( $wpdb->delete( $this->t( 'bxc_task_deps' ), array( 'task_id' => $id, 'depends_on' => $depends_on ) ) ) {
			bxc_core_service( 'audit' )->log( Module::ID, 'dependency_removed', 'Dependencia eliminada: #' . $depends_on, 'bxc_task', $id );
		}
	}

	/* ================================================================ Comentarios y avances */

	public function comments( int $id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->t( 'bxc_task_comments' )} WHERE task_id = %d ORDER BY id ASC LIMIT 500", $id ), ARRAY_A ); // phpcs:ignore
		return array_map(
			static function ( $r ) {
				$u = get_userdata( (int) $r['user_id'] );
				return array(
					'id'         => (int) $r['id'],
					'user_id'    => (int) $r['user_id'],
					'user'       => $u ? $u->display_name : 'Usuario eliminado',
					'avatar'     => $u ? get_avatar_url( $u->ID, array( 'size' => 48 ) ) : '',
					'kind'       => $r['kind'],
					'body'       => $r['body'],
					'progress'   => null === $r['progress'] ? null : (int) $r['progress'],
					'created_at' => mysql_to_rfc3339( $r['created_at'] ),
					'edited'     => (bool) $r['updated_at'],
				);
			},
			(array) $rows
		);
	}

	/** Comentario o registro de avance (kind=progress actualiza el % de la tarea). */
	public function add_comment( int $id, string $body, string $kind = 'comment', ?int $progress = null ): int|\WP_Error {
		global $wpdb;
		$t = $this->get( $id );
		if ( ! $t ) {
			return new \WP_Error( 'bxc_not_found', 'Tarea no encontrada.', array( 'status' => 404 ) );
		}
		$body = mb_substr( sanitize_textarea_field( $body ), 0, 5000 );
		$kind = 'progress' === $kind ? 'progress' : 'comment';
		if ( '' === trim( $body ) && 'progress' !== $kind ) {
			return new \WP_Error( 'bxc_required', 'Escriba un comentario.', array( 'status' => 400 ) );
		}
		$progress = 'progress' === $kind ? max( 0, min( 100, (int) $progress ) ) : null;
		$wpdb->insert( $this->t( 'bxc_task_comments' ), array( 'task_id' => $id, 'user_id' => get_current_user_id(), 'kind' => $kind, 'body' => $body, 'progress' => $progress, 'created_at' => current_time( 'mysql', true ) ) );
		$cid = (int) $wpdb->insert_id;
		if ( 'progress' === $kind ) {
			$wpdb->update( $this->t(), array( 'progress' => $progress, 'updated_at' => current_time( 'mysql', true ), 'status' => 'pending' === $t['status'] && $progress > 0 ? 'in_progress' : $t['status'] ), array( 'id' => $id ) );
			bxc_core_service( 'audit' )->log( Module::ID, 'progress', sprintf( 'Avance registrado: %d%%', $progress ), 'bxc_task', $id );
		}
		// Menciones @usuario → notificación directa.
		$mentioned = array();
		if ( preg_match_all( '/@([A-Za-z0-9._-]{3,60})/', $body, $m ) ) {
			foreach ( $m[1] as $login ) {
				$u = get_user_by( 'login', $login );
				if ( $u ) {
					$mentioned[] = (int) $u->ID;
				}
			}
		}
		$this->notify( $id, array_unique( array_merge( $this->participants( $id ), $mentioned ) ), ( 'progress' === $kind ? 'Avance' : 'Comentario' ) . ' en: ' . $t['title'], wp_trim_words( $body, 24 ) );
		bxc_core_service( 'events' )->emit( 'task.commented', array( 'id' => $id, 'comment_id' => $cid ) );
		return $cid;
	}

	public function get_comment( int $cid ): ?array {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->t( 'bxc_task_comments' )} WHERE id = %d", $cid ), ARRAY_A ) ?: null; // phpcs:ignore
	}

	public function update_comment( int $cid, string $body ): bool|\WP_Error {
		global $wpdb;
		$body = mb_substr( sanitize_textarea_field( $body ), 0, 5000 );
		if ( '' === trim( $body ) ) {
			return new \WP_Error( 'bxc_required', 'Escriba un comentario.', array( 'status' => 400 ) );
		}
		return (bool) $wpdb->update( $this->t( 'bxc_task_comments' ), array( 'body' => $body, 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $cid ) );
	}

	public function delete_comment( int $cid ): bool {
		global $wpdb;
		return (bool) $wpdb->delete( $this->t( 'bxc_task_comments' ), array( 'id' => $cid ) );
	}

	/* ================================================================ Archivos adjuntos */

	/** Adjuntos: recursos de ASSETS (relación uses) y archivos del Media Manager (relación attachment). */
	public function attachments( int $id ): array {
		$out = array();
		if ( bxc_core()->modules()->is_active( 'assets' ) ) {
			$svc = bxc_core_service( 'assets.service' );
			foreach ( $svc->used_by( Module::ID, $id ) as $aid ) {
				$a = $svc->get( $aid );
				if ( $a ) {
					$out[] = array( 'type' => 'asset', 'id' => $aid, 'name' => $a['name'], 'url' => $a['download'], 'thumb_url' => $a['thumb_url'], 'size' => $a['size'], 'route' => 'assets/' . $aid );
				}
			}
		}
		[ $rels ] = bxc_core_service( 'relations' )->for_record( Module::ID, $id, 'media', 100, 0 );
		foreach ( $rels as $r ) {
			if ( 'attachment' !== $r['relation_type'] ) {
				continue;
			}
			$mid = (int) $r['record_id'];
			$m   = bxc_core_service( 'media' )->get( $mid );
			if ( $m ) {
				$out[] = array( 'type' => 'media', 'id' => $mid, 'relation_id' => (int) $r['id'], 'name' => $m['title'], 'url' => $m['download'], 'thumb_url' => $m['thumb_url'], 'size' => $m['size'], 'route' => '' );
			}
		}
		return $out;
	}

	public function attach_asset( int $id, int $asset_id ): int|\WP_Error {
		if ( ! bxc_core()->modules()->is_active( 'assets' ) ) {
			return new \WP_Error( 'bxc_assets_off', 'ASSETS no está activo.', array( 'status' => 400 ) );
		}
		$r = bxc_core_service( 'assets.service' )->use( $asset_id, Module::ID, $id );
		if ( ! is_wp_error( $r ) ) {
			bxc_core_service( 'audit' )->log( Module::ID, 'attached', 'Archivo adjuntado (recurso #' . $asset_id . ')', 'bxc_task', $id );
		}
		return $r;
	}

	/** Sube un archivo: a ASSETS si está activo (para reutilizarlo), si no al Media Manager privado. */
	public function attach_file( int $id, string $path, string $filename ): int|\WP_Error {
		$t = $this->get( $id );
		if ( bxc_core()->modules()->is_active( 'assets' ) ) {
			$aid = bxc_core_service( 'assets.service' )->import_file( $path, $filename, array( 'client_id' => $t['client_id'], 'campaign_id' => $t['campaign_id'], 'shared' => false ), true );
			return is_wp_error( $aid ) ? $aid : $this->attach_asset( $id, $aid );
		}
		$mid = bxc_core_service( 'media' )->store_file( $path, array( 'module' => Module::ID, 'client_id' => $t['client_id'], 'filename' => $filename, 'title' => $filename ), true );
		if ( is_wp_error( $mid ) ) {
			return $mid;
		}
		bxc_core_service( 'audit' )->log( Module::ID, 'attached', 'Archivo adjuntado: ' . $filename, 'bxc_task', $id );
		return bxc_core_service( 'relations' )->relate( Module::ID, $id, 'media', $mid, 'attachment' );
	}

	public function detach( int $id, string $type, int $ref ): bool {
		if ( 'asset' === $type && bxc_core()->modules()->is_active( 'assets' ) ) {
			bxc_core_service( 'assets.service' )->release( $ref, Module::ID, $id );
			return true;
		}
		$rel = bxc_core_service( 'relations' )->find( Module::ID, $id, 'media', $ref, 'attachment' );
		if ( $rel ) {
			bxc_core_service( 'relations' )->unrelate( $rel );
			bxc_core_service( 'media' )->delete( $ref );
			return true;
		}
		return false;
	}

	/* ================================================================ Origen y relaciones */

	/** Referencia al registro de origen resuelta por su módulo (sin duplicar datos). */
	public function origin( string $module, int $id ): ?array {
		if ( ! $module || ! $id ) {
			return null;
		}
		$reg = bxc_core()->modules();
		$m   = $reg->get( $module );
		if ( 'clients' === $module ) {
			$c = bxc_core_service( 'clients' )->get( $id );
			return array( 'module' => 'clients', 'module_name' => 'Clientes', 'id' => $id, 'title' => $c['trade_name'] ?? ( '#' . $id ), 'route' => 'clients/' . $id, 'available' => (bool) $c );
		}
		$res = $m && $m->resolver && $reg->is_active( $module ) ? ( call_user_func( $m->resolver, array( $id ) )[ $id ] ?? null ) : null;
		return array( 'module' => $module, 'module_name' => $m ? $m->name : $module, 'id' => $id, 'title' => $res['title'] ?? ( '#' . $id ), 'route' => $res['route'] ?? '', 'available' => (bool) $res );
	}

	/** Relaciones Core: tarea↔cliente, tarea↔campaña, tarea↔origen (trazabilidad bidireccional). */
	private function sync_links( int $id, array $d, ?array $old ): void {
		$rel = bxc_core_service( 'relations' );
		$map = array( 'client_id' => array( 'clients', 'client' ), 'campaign_id' => array( 'campaigns', 'campaign' ) );
		foreach ( $map as $field => [ $target, $type ] ) {
			$prev = (int) ( $old[ $field ] ?? 0 );
			$new  = (int) $d[ $field ];
			if ( $prev === $new ) {
				continue;
			}
			if ( $prev && ( $rid = $rel->find( Module::ID, $id, $target, $prev, $type ) ) ) {
				$rel->unrelate( $rid );
			}
			if ( $new && ( 'clients' === $target || bxc_core()->modules()->is_active( 'campaigns' ) ) ) {
				$rel->relate( Module::ID, $id, $target, $new, $type );
			}
		}
		$po = ( $old['origin_module'] ?? '' ) . ':' . ( $old['origin_id'] ?? 0 );
		$no = $d['origin_module'] . ':' . $d['origin_id'];
		if ( $po !== $no ) {
			if ( ! empty( $old['origin_module'] ) && ( $rid = $rel->find( Module::ID, $id, $old['origin_module'], (int) $old['origin_id'], 'origin' ) ) ) {
				$rel->unrelate( $rid );
			}
			if ( $d['origin_module'] && $d['origin_id'] && ! in_array( $d['origin_module'], array( 'clients', 'campaigns' ), true ) ) {
				$rel->relate( Module::ID, $id, $d['origin_module'], $d['origin_id'], 'origin' );
			}
		}
	}

	/* ================================================================ Indicadores */

	/**
	 * @param array<string,mixed> $f client_id, campaign_id, owner_id, origin_module, origin_id
	 * @return array{total:int,pending:int,in_progress:int,overdue:int,done:int,due_today:int,by_status:array<string,int>,upcoming:list<array>}
	 */
	public function stats( array $f = array() ): array {
		global $wpdb;
		$where = array( "status <> 'archived'" );
		$args  = array();
		foreach ( array( 'client_id', 'campaign_id', 'owner_id', 'origin_id' ) as $k ) {
			if ( ! empty( $f[ $k ] ) ) {
				$where[] = "$k = %d";
				$args[]  = (int) $f[ $k ];
			}
		}
		if ( ! empty( $f['origin_module'] ) ) {
			$where[] = 'origin_module = %s';
			$args[]  = (string) $f['origin_module'];
		}
		$w     = implode( ' AND ', $where );
		$today = self::today();
		$sql   = "SELECT status, COUNT(*) n, SUM(due_date < %s AND status NOT IN ('approved','done','rejected')) o, SUM(due_date = %s AND status NOT IN ('approved','done','rejected')) dt FROM {$this->t()} WHERE $w GROUP BY status";
		$rows  = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( $today, $today ), $args ) ), ARRAY_A ); // phpcs:ignore
		$by    = array_fill_keys( array_keys( self::STATUSES ), 0 );
		$over  = 0;
		$dtod  = 0;
		foreach ( (array) $rows as $r ) {
			$by[ $r['status'] ] = (int) $r['n'];
			$over              += (int) $r['o'];
			$dtod              += (int) $r['dt'];
		}
		$up = $wpdb->get_results( $wpdb->prepare( "SELECT id, title, due_date, status FROM {$this->t()} WHERE $w AND due_date >= %s AND status NOT IN ('approved','done','rejected') ORDER BY due_date ASC LIMIT 10", array_merge( $args, array( $today ) ) ), ARRAY_A ); // phpcs:ignore
		return array(
			'total'       => array_sum( $by ),
			'pending'     => $by['pending'] + $by['in_progress'] + $by['review'],
			'in_progress' => $by['in_progress'],
			'review'      => $by['review'],
			'overdue'     => $over,
			'due_today'   => $dtod,
			'done'        => $by['done'] + $by['approved'],
			'by_status'   => $by,
			'upcoming'    => array_map( static fn( $r ) => array( 'id' => (int) $r['id'], 'title' => $r['title'], 'due_date' => $r['due_date'], 'status' => $r['status'] ), (array) $up ),
		);
	}

	/* ================================================================ Notificaciones y recordatorios */

	/** @return int[] responsable + colaboradores + creador, sin el usuario actual. */
	public function participants( int $id ): array {
		global $wpdb;
		$r   = $wpdb->get_row( $wpdb->prepare( "SELECT owner_id, created_by FROM {$this->t()} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore
		$ids = array_merge( array( (int) ( $r['owner_id'] ?? 0 ), (int) ( $r['created_by'] ?? 0 ) ), $this->collaborators( $id ) );
		return array_values( array_diff( array_unique( array_filter( $ids ) ), array( get_current_user_id() ) ) );
	}

	private function notify( int $id, array $users, string $title, string $message, string $level = 'info' ): void {
		$users = array_values( array_diff( array_unique( array_filter( array_map( 'intval', $users ) ) ), array( get_current_user_id() ) ) );
		if ( ! $users ) {
			return;
		}
		bxc_core_service( 'notifications' )->notify(
			array(
				'module'    => Module::ID,
				'level'     => $level,
				'title'     => $title,
				'message'   => $message,
				'link'      => '/' . Router::base() . '/tasks/' . $id,
				'user_ids'  => $users,
				'group_key' => 'task:' . $id . ':' . md5( $title ),
			)
		);
	}

	/** Al completar una tarea, avisa a los responsables de tareas que quedan desbloqueadas. */
	private function unblocked_notify( int $id ): void {
		foreach ( $this->blocking( $id ) as $b ) {
			if ( ! $this->open_dependencies( (int) $b['id'] ) ) {
				$t = $this->get( (int) $b['id'] );
				$this->notify( (int) $b['id'], array( $t['owner_id'] ), 'Tarea desbloqueada: ' . $t['title'], 'Sus dependencias se completaron.' );
			}
		}
	}

	/** Tarea programada: recordatorio de vencimiento (24 h) y aviso de atraso, una vez por fecha. */
	public function run_reminders(): array {
		global $wpdb;
		$today    = self::today();
		$tomorrow = gmdate( 'Y-m-d', strtotime( $today . ' +1 day' ) );
		$rows     = $wpdb->get_results( $wpdb->prepare( "SELECT id, title, owner_id, due_date FROM {$this->t()} WHERE due_date IS NOT NULL AND due_date <= %s AND status NOT IN ('approved','done','archived','rejected') AND (reminded_at IS NULL OR (due_date < %s AND DATE(reminded_at) <= due_date)) LIMIT 500", $tomorrow, $today ), ARRAY_A ); // phpcs:ignore
		$sent     = array( 'due' => 0, 'overdue' => 0 );
		foreach ( (array) $rows as $r ) {
			$overdue = $r['due_date'] < $today;
			$users   = array_merge( array( (int) $r['owner_id'] ), $this->collaborators( (int) $r['id'] ) );
			if ( ! array_filter( $users ) ) {
				$users = array( (int) $wpdb->get_var( $wpdb->prepare( "SELECT created_by FROM {$this->t()} WHERE id = %d", $r['id'] ) ) ); // phpcs:ignore
			}
			bxc_core_service( 'notifications' )->notify(
				array(
					'module'    => Module::ID,
					'level'     => $overdue ? 'warning' : 'info',
					'title'     => ( $overdue ? 'Tarea atrasada: ' : 'Vence pronto: ' ) . $r['title'],
					'message'   => 'Vencimiento: ' . $r['due_date'] . '.',
					'link'      => '/' . Router::base() . '/tasks/' . $r['id'],
					'user_ids'  => $users,
					'group_key' => 'task-due:' . $r['id'] . ':' . ( $overdue ? 'o' : 'd' ),
				)
			);
			$wpdb->update( $this->t(), array( 'reminded_at' => current_time( 'mysql', true ) ), array( 'id' => $r['id'] ) );
			++$sent[ $overdue ? 'overdue' : 'due' ];
		}
		if ( array_sum( $sent ) ) {
			$this->invalidate();
		}
		return $sent;
	}

	private function invalidate(): void {
		bxc_core_service( 'summary' )->invalidate( Module::ID );
	}
}
