<?php
namespace BXC\Core\Rest;

use BXC\Core\Notifications\NotificationCenter;
use BXC\Core\Support\Pagination;

defined( 'ABSPATH' ) || exit;

final class NotificationsController extends BaseController {
	public function register(): void {
		$this->route( '/notifications', 'GET', array( $this, 'index' ), 'bxc_access_suite', Pagination::args() );
		$this->route( '/notifications/(?P<id>\d+)/read', 'POST', array( $this, 'read' ), 'bxc_access_suite', $this->id_arg() );
		$this->route( '/notifications/read-all', 'POST', array( $this, 'read_all' ) );
		$this->route( '/notifications/preferences', 'GET', static fn() => new \WP_REST_Response( NotificationCenter::preferences( get_current_user_id() ) ) );
		$this->route( '/notifications/preferences', 'PUT', array( $this, 'save_prefs' ) );
	}

	public function index( \WP_REST_Request $r ): \WP_REST_Response {
		$p              = Pagination::from_request( $r );
		[ $rows, $tot ] = $this->c->get( 'notifications' )->for_user(
			get_current_user_id(),
			array( 'unread' => (bool) $r->get_param( 'unread' ), 'level' => sanitize_key( (string) $r->get_param( 'level' ) ), 'module' => $r->get_param( 'module' ) ),
			$p->per_page,
			$p->offset()
		);
		$res = $p->response( $rows, $tot );
		$res->header( 'X-BXC-Unread', (string) $this->c->get( 'notifications' )->unread_count( get_current_user_id() ) );
		return $res;
	}

	public function read( \WP_REST_Request $r ): \WP_REST_Response {
		$this->c->get( 'notifications' )->mark_read( (int) $r['id'], get_current_user_id() );
		return new \WP_REST_Response( array( 'unread' => $this->c->get( 'notifications' )->unread_count( get_current_user_id() ) ) );
	}

	public function read_all(): \WP_REST_Response {
		$n = $this->c->get( 'notifications' )->mark_all_read( get_current_user_id() );
		return new \WP_REST_Response( array( 'updated' => $n, 'unread' => 0 ) );
	}

	public function save_prefs( \WP_REST_Request $r ): \WP_REST_Response {
		return new \WP_REST_Response( NotificationCenter::save_preferences( get_current_user_id(), (array) $r->get_json_params() ) );
	}
}
