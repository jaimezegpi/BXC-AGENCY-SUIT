<?php
namespace BXC\Core\Rest;

use BXC\Core\Audit\ErrorLog;
use BXC\Core\Install\Settings;
use BXC\Core\Security\Capabilities;
use BXC\Core\Support\Pagination;

defined( 'ABSPATH' ) || exit;

final class SystemController extends BaseController {
	public function register(): void {
		$this->route( '/dashboard', 'GET', array( $this, 'dashboard' ) );
		$this->route( '/modules', 'GET', array( $this, 'modules' ) );
		$this->route( '/me', 'GET', array( $this, 'me' ) );
		$this->route( '/me/preferences', 'PUT', array( $this, 'save_prefs' ) );
		$this->route( '/settings', 'GET', array( $this, 'settings' ), 'bxc_manage_settings' );
		$this->route( '/settings', 'PUT', array( $this, 'save_settings' ), 'bxc_manage_settings' );
		$this->route( '/access/users', 'GET', array( $this, 'users' ), 'bxc_manage_settings', Pagination::args() );
		$this->route( '/access/users/(?P<id>\d+)', 'PUT', array( $this, 'set_access' ), 'bxc_manage_settings', $this->id_arg() );
		$this->route( '/team', 'GET', array( $this, 'team' ) );
		$this->route( '/logs', 'GET', array( $this, 'logs' ), 'bxc_view_audit', Pagination::args() );
	}

	public function dashboard(): \WP_REST_Response {
		$data = $this->c->get( 'summary' )->dashboard( get_current_user_id() );
		return new \WP_REST_Response( $data );
	}

	public function modules(): \WP_REST_Response {
		$reg  = $this->c->get( 'modules' );
		$list = array_values( array_map( static fn( $m ) => $m->to_array(), $reg->all() ) );
		return new \WP_REST_Response( array( 'core_version' => BXC_CORE_VERSION, 'modules' => $list, 'errors' => current_user_can( 'bxc_manage_settings' ) ? $reg->errors() : array() ) );
	}

	public function me(): \WP_REST_Response {
		$u = wp_get_current_user();
		return new \WP_REST_Response(
			array(
				'id'           => $u->ID,
				'name'         => $u->display_name,
				'email'        => $u->user_email,
				'avatar'       => get_avatar_url( $u->ID, array( 'size' => 64 ) ),
				'theme'        => get_user_meta( $u->ID, 'bxc_theme', true ) ?: 'system',
				'capabilities' => array_values( array_filter( array_keys( $u->allcaps ), static fn( $c ) => str_starts_with( $c, 'bxc_' ) && $u->has_cap( $c ) ) ),
				'unread'       => $this->c->get( 'notifications' )->unread_count( $u->ID ),
			)
		);
	}

	public function save_prefs( \WP_REST_Request $r ): \WP_REST_Response {
		$theme = sanitize_key( (string) $r->get_param( 'theme' ) );
		if ( in_array( $theme, array( 'light', 'dark', 'system' ), true ) ) {
			update_user_meta( get_current_user_id(), 'bxc_theme', $theme );
		}
		return $this->me();
	}

	public function settings(): \WP_REST_Response {
		return new \WP_REST_Response( Settings::all() );
	}

	public function save_settings( \WP_REST_Request $r ): \WP_REST_Response {
		$before = Settings::all();
		$after  = Settings::update( (array) $r->get_json_params() );
		if ( $before['base_slug'] !== $after['base_slug'] ) {
			update_option( 'bxc_core_flush_rewrite', 1, false );
		}
		$this->c->get( 'audit' )->log( 'core', 'settings_updated', 'Configuración de la suite actualizada.', 'settings', '', array( 'changed' => array_keys( array_diff_assoc( array_map( 'strval', $after ), array_map( 'strval', $before ) ) ) ) );
		return new \WP_REST_Response( $after );
	}

	/** Equipo: usuarios con acceso efectivo a la suite (para selectores de responsable/asignación). */
	public function team(): \WP_REST_Response {
		return new \WP_REST_Response( self::team_members() );
	}

	/** @return list<array{id:int,name:string,avatar:string}> */
	public static function team_members(): array {
		$cached = wp_cache_get( 'bxc_team', 'bxc' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$out = array();
		foreach ( get_users( array( 'role__in' => array( 'administrator', Capabilities::ROLE ), 'orderby' => 'display_name', 'number' => 500 ) ) as $u ) {
			if ( user_can( $u, Capabilities::ACCESS ) ) {
				$out[] = array( 'id' => (int) $u->ID, 'name' => $u->display_name, 'avatar' => get_avatar_url( $u->ID, array( 'size' => 48 ) ) );
			}
		}
		wp_cache_set( 'bxc_team', $out, 'bxc', 60 );
		return $out;
	}

	public function users( \WP_REST_Request $r ): \WP_REST_Response {
		$p     = Pagination::from_request( $r );
		$query = new \WP_User_Query(
			array(
				'role__in'    => array( 'administrator', Capabilities::ROLE ),
				'number'      => $p->per_page,
				'offset'      => $p->offset(),
				'search'      => $r->get_param( 'search' ) ? '*' . $r->get_param( 'search' ) . '*' : '',
				'count_total' => true,
				'orderby'     => 'display_name',
			)
		);
		$items = array_map(
			static fn( \WP_User $u ) => array(
				'id'     => $u->ID,
				'name'   => $u->display_name,
				'email'  => $u->user_email,
				'roles'  => array_values( $u->roles ),
				'access' => $u->has_cap( Capabilities::ACCESS ),
			),
			$query->get_results()
		);
		return $p->response( $items, (int) $query->get_total() );
	}

	public function set_access( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$id      = (int) $r['id'];
		$allowed = (bool) $r->get_param( 'access' );
		if ( $id === get_current_user_id() && ! $allowed ) {
			return new \WP_Error( 'bxc_self_lock', 'No puede revocar su propio acceso.', array( 'status' => 400 ) );
		}
		$user = get_userdata( $id );
		if ( ! $user || ! array_intersect( array( 'administrator', Capabilities::ROLE ), $user->roles ) ) {
			return new \WP_Error( 'bxc_user', 'Solo se puede gestionar el acceso de administradores y developers.', array( 'status' => 400 ) );
		}
		Capabilities::set_user_access( $id, $allowed );
		$this->c->get( 'audit' )->log( 'core', $allowed ? 'access_granted' : 'access_revoked', sprintf( 'Acceso %s para %s', $allowed ? 'concedido' : 'revocado', $user->user_login ), 'user', $id );
		return new \WP_REST_Response( array( 'id' => $id, 'access' => user_can( $id, Capabilities::ACCESS ) ) );
	}

	public function logs( \WP_REST_Request $r ): \WP_REST_Response {
		$p             = Pagination::from_request( $r );
		[ $rows, $tot ] = ErrorLog::query( array( 'level' => sanitize_key( (string) $r->get_param( 'level' ) ), 'source' => sanitize_key( (string) $r->get_param( 'source' ) ) ), $p->per_page, $p->offset() );
		return $p->response( $rows, $tot );
	}
}
