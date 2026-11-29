<?php
namespace BXC\Campaigns;

use BXC\Core\Security\Access;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoints propios: dashboard de campaña y asociación de registros.
 */
final class Rest {
	/** Módulos que una campaña puede agrupar (orden del dashboard). */
	public const LINKABLE = array( 'emms', 'qr', 'url', 'qrcard', 'assets', 'tasks', 'timeup', 'dataviewer', 'reports' );

	public function register(): void {
		$id = array( 'id' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ) );
		register_rest_route( 'bxc/v1', '/campaigns/items/(?P<id>\d+)/dashboard', array( 'methods' => 'GET', 'callback' => array( $this, 'dashboard' ), 'permission_callback' => Access::rest( 'bxc_campaigns_view' ), 'args' => $id ) );
		register_rest_route( 'bxc/v1', '/campaigns/items/(?P<id>\d+)/links', array( 'methods' => 'POST', 'callback' => array( $this, 'attach' ), 'permission_callback' => Access::rest( 'bxc_campaigns_edit' ), 'args' => $id ) );
		register_rest_route( 'bxc/v1', '/campaigns/items/(?P<id>\d+)/links/(?P<rel>\d+)', array( 'methods' => 'DELETE', 'callback' => array( $this, 'detach' ), 'permission_callback' => Access::rest( 'bxc_campaigns_edit' ), 'args' => $id ) );
		register_rest_route( 'bxc/v1', '/campaigns/items/(?P<id>\d+)/utm', array( 'methods' => 'GET', 'callback' => static fn( $r ) => new \WP_REST_Response( bxc_core_service( 'campaigns.service' )->utm_defaults( (int) $r['id'] ) ), 'permission_callback' => Access::rest(), 'args' => $id ) );
	}

	public function dashboard( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$id = (int) $r['id'];
		$c  = Module::type()->get( $id );
		if ( ! $c ) {
			return new \WP_Error( 'bxc_not_found', 'Campaña no encontrada.', array( 'status' => 404 ) );
		}
		$rel     = bxc_core_service( 'relations' );
		$reg     = bxc_core()->modules();
		$counts  = $rel->count_by_module( Module::ID, $id );
		$groups  = array();
		$modules = array_unique( array_merge( self::LINKABLE, array_keys( $counts ) ) );
		foreach ( $modules as $mod ) {
			if ( 'clients' === $mod || ! $reg->is_active( $mod ) ) {
				continue;
			}
			$m        = $reg->get( $mod );
			$rows     = array();
			$total    = (int) ( $counts[ $mod ] ?? 0 );
			if ( $total ) {
				[ $rows ] = $rel->for_record( Module::ID, $id, $mod, 10, 0 );
				$rows     = $rel->hydrate( $rows, static fn() => array() );
			}
			$groups[] = array( 'module' => $mod, 'name' => $m->name, 'icon' => $m->icon, 'total' => $total, 'items' => $rows, 'can_view' => current_user_can( $m->access_cap ) );
		}

		$tasks = null;
		if ( $reg->is_active( 'tasks' ) && current_user_can( 'bxc_tasks_view' ) ) {
			$tasks = bxc_core_service( 'tasks.service' )->stats( array( 'campaign_id' => $id ) );
		}

		$timeline = array();
		foreach ( array( 'start_date' => 'Inicio de campaña', 'end_date' => 'Fin de campaña' ) as $k => $label ) {
			if ( $c[ $k ] ) {
				$timeline[] = array( 'date' => $c[ $k ], 'type' => 'milestone', 'title' => $label, 'future' => $c[ $k ] > gmdate( 'Y-m-d' ) );
			}
		}
		[ $audit ] = bxc_core_service( 'audit' )->query( array( 'object_type' => 'bxc_campaign', 'object_id' => (string) $id ), 30, 0 );
		foreach ( $audit as $a ) {
			$timeline[] = array( 'date' => $a['created_at'], 'type' => 'change', 'title' => $a['message'] );
		}
		[ $links ] = $rel->for_record( Module::ID, $id, null, 30, 0 );
		$links     = $rel->hydrate( $links, static fn() => array() );
		foreach ( $links as $l ) {
			if ( 'clients' === $l['module'] ) {
				continue;
			}
			$name       = $reg->get( $l['module'] ) ? $reg->get( $l['module'] )->name : $l['module'];
			$timeline[] = array( 'date' => $l['created_at'], 'type' => 'resource', 'title' => $name . ': ' . ( $l['record']['title'] ?? '' ), 'route' => $l['record']['route'] ?? '' );
		}
		if ( $tasks ) {
			foreach ( $tasks['upcoming'] as $t ) {
				$timeline[] = array( 'date' => $t['due_date'], 'type' => 'task', 'title' => 'Vence tarea: ' . $t['title'], 'route' => 'tasks/' . $t['id'], 'future' => true );
			}
		}
		usort( $timeline, static fn( $a, $b ) => strcmp( $b['date'], $a['date'] ) );

		$owner = $c['owner_id'] ? get_userdata( (int) $c['owner_id'] ) : null;
		return new \WP_REST_Response(
			array(
				'campaign'  => array_merge( $c, array( 'owner_name' => $owner ? $owner->display_name : '', 'client_name' => $c['client_id'] ? get_the_title( $c['client_id'] ) : '' ) ),
				'groups'    => $groups,
				'tasks'     => $tasks,
				'timeline'  => array_slice( $timeline, 0, 60 ),
				'utm'       => bxc_core_service( 'campaigns.service' )->utm_defaults( $id ),
			)
		);
	}

	public function attach( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$module = sanitize_key( (string) $r->get_param( 'module' ) );
		$record = absint( $r->get_param( 'record_id' ) );
		$m      = bxc_core()->modules()->get( $module );
		if ( ! $m || ! bxc_core()->modules()->is_active( $module ) || ! current_user_can( $m->access_cap ) ) {
			return new \WP_Error( 'bxc_forbidden', 'Módulo no disponible.', array( 'status' => 403 ) );
		}
		$rid = bxc_core_service( 'campaigns.service' )->attach( (int) $r['id'], $module, $record, 'campaign' );
		if ( is_wp_error( $rid ) ) {
			return $rid;
		}
		bxc_core_service( 'audit' )->log( Module::ID, 'linked', sprintf( 'Asociado %s #%d', $m->name, $record ), 'bxc_campaign', (int) $r['id'] );
		return new \WP_REST_Response( array( 'relation_id' => $rid ), 201 );
	}

	public function detach( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$rel = bxc_core_service( 'relations' )->get( (int) $r['rel'] );
		$id  = (int) $r['id'];
		if ( ! $rel || ! ( ( 'campaigns' === $rel['source_module'] && (int) $rel['source_id'] === $id ) || ( 'campaigns' === $rel['target_module'] && (int) $rel['target_id'] === $id ) ) ) {
			return new \WP_Error( 'bxc_not_found', 'Asociación no encontrada.', array( 'status' => 404 ) );
		}
		bxc_core_service( 'relations' )->unrelate( (int) $r['rel'] );
		bxc_core_service( 'audit' )->log( Module::ID, 'unlinked', 'Asociación eliminada', 'bxc_campaign', $id, $rel );
		return new \WP_REST_Response( array( 'deleted' => true ) );
	}
}
