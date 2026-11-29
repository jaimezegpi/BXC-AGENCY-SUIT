<?php
namespace BXC\DataViewer;

use BXC\Core\Security\Access;
use BXC\Core\Security\RateLimiter;

defined( 'ABSPATH' ) || exit;

final class Rest {
	public function register(): void {
		$ns   = 'bxc/v1';
		$id   = array( 'id' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ) );
		$view = Access::rest( 'bxc_dataviewer_view' );
		$edit = Access::rest( 'bxc_dataviewer_edit' );
		register_rest_route( $ns, '/dataviewer/overview', array( 'methods' => 'GET', 'callback' => array( $this, 'overview' ), 'permission_callback' => $view ) );
		register_rest_route( $ns, '/dataviewer/test', array( 'methods' => 'POST', 'callback' => array( $this, 'test_new' ), 'permission_callback' => $edit ) );
		register_rest_route( $ns, '/dataviewer/items/(?P<id>\d+)/test', array( 'methods' => 'POST', 'callback' => array( $this, 'test' ), 'permission_callback' => $edit, 'args' => $id ) );
		register_rest_route( $ns, '/dataviewer/items/(?P<id>\d+)/sync', array( 'methods' => 'POST', 'callback' => array( $this, 'sync' ), 'permission_callback' => $edit, 'args' => $id ) );
		register_rest_route( $ns, '/dataviewer/items/(?P<id>\d+)/revoke', array( 'methods' => 'POST', 'callback' => array( $this, 'revoke' ), 'permission_callback' => $edit, 'args' => $id ) );
		register_rest_route( $ns, '/dataviewer/items/(?P<id>\d+)/report', array( 'methods' => 'GET', 'callback' => array( $this, 'report' ), 'permission_callback' => $view, 'args' => $id ) );
		register_rest_route( $ns, '/dataviewer/items/(?P<id>\d+)/syncs', array( 'methods' => 'GET', 'callback' => array( $this, 'syncs' ), 'permission_callback' => $view, 'args' => $id ) );
		register_rest_route( $ns, '/dataviewer/items/(?P<id>\d+)/task', array( 'methods' => 'POST', 'callback' => array( $this, 'task' ), 'permission_callback' => $edit, 'args' => $id ) );
	}

	public function overview( \WP_REST_Request $r ): \WP_REST_Response {
		return new \WP_REST_Response( bxc_core_service( 'dataviewer.service' )->overview( $r->get_param( 'from' ), $r->get_param( 'to' ), absint( $r->get_param( 'client_id' ) ) ) );
	}

	private static function limited( string $what ): ?\WP_Error {
		return RateLimiter::hit( 'dv' . $what . ':' . get_current_user_id(), 20 ) ? null : new \WP_Error( 'bxc_rate_limited', 'Demasiadas solicitudes seguidas. Espere un minuto.', array( 'status' => 429 ) );
	}

	public function test_new( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		if ( $e = self::limited( 'test' ) ) { // phpcs:ignore
			return $e;
		}
		$p   = $r->get_json_params() ?: array();
		$url = untrailingslashit( esc_url_raw( trim( (string) ( $p['url'] ?? '' ) ), array( 'http', 'https' ) ) );
		$t   = \BXC\Core\Url\SafeHttp::target( $url );
		if ( '' === $url || is_wp_error( $t ) ) {
			return new \WP_Error( 'bxc_invalid', is_wp_error( $t ) ? $t->get_error_message() : 'URL no válida.', array( 'status' => 400 ) );
		}
		$conn = array( 'url' => $url, 'site_uid' => strtolower( trim( (string) ( $p['site_uid'] ?? '' ) ) ), 'keypass' => (string) ( $p['keypass'] ?? '' ) );
		// Editando: si no se escribe una nueva KEYPASS se prueba con la guardada.
		if ( '' === $conn['keypass'] && ! empty( $p['id'] ) && current_user_can( 'bxc_dataviewer_edit' ) ) {
			$saved = Sync::connection( absint( $p['id'] ) );
			$conn['keypass'] = $saved ? $saved['keypass'] : '';
		}
		$res = bxc_core_service( 'dataviewer.service' )->test( $conn );
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( $res );
	}

	public function test( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		if ( $e = self::limited( 'test' ) ) { // phpcs:ignore
			return $e;
		}
		$conn = Sync::connection( (int) $r['id'] );
		if ( ! $conn ) {
			return new \WP_Error( 'bxc_not_found', 'Sitio no encontrado.', array( 'status' => 404 ) );
		}
		$res = bxc_core_service( 'dataviewer.service' )->test( $conn, (int) $r['id'] );
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( $res );
	}

	public function sync( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		if ( $e = self::limited( 'sync' ) ) { // phpcs:ignore
			return $e;
		}
		$res = bxc_core_service( 'dataviewer.service' )->sync( (int) $r['id'], 'manual' );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		bxc_core_service( 'audit' )->log( Module::ID, 'manual_sync', sprintf( 'Sincronización manual: %d días, %d formularios, %d eventos nuevos.', $res['stats']['days'], $res['stats']['forms_new'], $res['stats']['activity_new'] ), 'bxc_dlsite', (int) $r['id'] );
		return new \WP_REST_Response( array( 'result' => array_diff_key( $res, array( 'remote' => 1 ) ), 'site' => Module::type()->get( (int) $r['id'] ) ) );
	}

	public function revoke( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$res = bxc_core_service( 'dataviewer.service' )->revoke( (int) $r['id'] );
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( Module::type()->get( (int) $r['id'] ) );
	}

	public function report( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$res = bxc_core_service( 'dataviewer.service' )->report( (int) $r['id'], $r->get_param( 'from' ), $r->get_param( 'to' ) );
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( $res );
	}

	public function syncs( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		if ( ! Module::type()->get( (int) $r['id'] ) ) {
			return new \WP_Error( 'bxc_not_found', 'Sitio no encontrado.', array( 'status' => 404 ) );
		}
		$per              = min( 100, max( 1, (int) ( $r->get_param( 'per_page' ) ?: 20 ) ) );
		$page             = max( 1, (int) ( $r->get_param( 'page' ) ?: 1 ) );
		[ $items, $total ] = Repository::syncs( (int) $r['id'], $per, ( $page - 1 ) * $per );
		return new \WP_REST_Response( array( 'items' => $items, 'total' => $total, 'page' => $page, 'pages' => (int) ceil( $total / $per ) ) );
	}

	public function task( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		if ( ! current_user_can( 'bxc_tasks_edit' ) ) {
			return new \WP_Error( 'bxc_forbidden', 'No tiene permiso para crear tareas.', array( 'status' => 403 ) );
		}
		$res = bxc_core_service( 'dataviewer.service' )->create_task( (int) $r['id'], $r->get_json_params() ?: array() );
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( $res, 201 );
	}
}
