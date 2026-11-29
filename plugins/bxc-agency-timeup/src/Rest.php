<?php
namespace BXC\Timeup;

use BXC\Core\Security\Access;
use BXC\Core\Security\RateLimiter;

defined( 'ABSPATH' ) || exit;

final class Rest {
	public function register(): void {
		$ns   = 'bxc/v1';
		$id   = array( 'id' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ) );
		$view = Access::rest( 'bxc_timeup_view' );
		$edit = Access::rest( 'bxc_timeup_edit' );
		register_rest_route( $ns, '/timeup/overview', array( 'methods' => 'GET', 'callback' => array( $this, 'overview' ), 'permission_callback' => $view ) );
		register_rest_route( $ns, '/timeup/meta', array( 'methods' => 'GET', 'callback' => array( $this, 'meta' ), 'permission_callback' => $view ) );
		register_rest_route( $ns, '/timeup/preview', array( 'methods' => 'POST', 'callback' => array( $this, 'preview' ), 'permission_callback' => $edit ) );
		register_rest_route( $ns, '/timeup/items/(?P<id>\d+)/run', array( 'methods' => 'POST', 'callback' => array( $this, 'run' ), 'permission_callback' => $edit, 'args' => $id ) );
		register_rest_route( $ns, '/timeup/items/(?P<id>\d+)/report', array( 'methods' => 'GET', 'callback' => array( $this, 'report' ), 'permission_callback' => $view, 'args' => $id ) );
		register_rest_route( $ns, '/timeup/items/(?P<id>\d+)/checks', array( 'methods' => 'GET', 'callback' => array( $this, 'checks' ), 'permission_callback' => $view, 'args' => $id ) );
		register_rest_route( $ns, '/timeup/items/(?P<id>\d+)/events', array( 'methods' => 'GET', 'callback' => array( $this, 'events' ), 'permission_callback' => $view, 'args' => $id ) );
		register_rest_route( $ns, '/timeup/items/(?P<id>\d+)/baseline', array( 'methods' => 'DELETE', 'callback' => array( $this, 'reset_baseline' ), 'permission_callback' => $edit, 'args' => $id ) );
		register_rest_route( $ns, '/timeup/checks/(?P<id>\d+)', array( 'methods' => 'GET', 'callback' => array( $this, 'check' ), 'permission_callback' => $view, 'args' => $id ) );
		register_rest_route( $ns, '/timeup/incidents', array( 'methods' => 'GET', 'callback' => array( $this, 'incidents' ), 'permission_callback' => $view ) );
		register_rest_route( $ns, '/timeup/incidents/(?P<id>\d+)/(?P<action>resolve|ack|task)', array( 'methods' => 'POST', 'callback' => array( $this, 'incident_action' ), 'permission_callback' => $edit, 'args' => $id ) );
	}

	private static function monitor( int $id ): ?array {
		return Module::type()->get( $id );
	}

	private static function page( \WP_REST_Request $r, int $max = 100 ): array {
		$per  = min( $max, max( 1, (int) ( $r->get_param( 'per_page' ) ?: 25 ) ) );
		$page = max( 1, (int) ( $r->get_param( 'page' ) ?: 1 ) );
		return array( $per, ( $page - 1 ) * $per, $page );
	}

	private static function paged( array $items, int $total, int $per, int $page ): \WP_REST_Response {
		return new \WP_REST_Response( array( 'items' => $items, 'total' => $total, 'page' => $page, 'pages' => (int) ceil( $total / $per ) ) );
	}

	public function overview( \WP_REST_Request $r ): \WP_REST_Response {
		return new \WP_REST_Response( bxc_core_service( 'timeup.service' )->overview( absint( $r->get_param( 'client_id' ) ) ) );
	}

	/** Catálogo para el editor: controles, frecuencias, severidades y valores por defecto. */
	public function meta(): \WP_REST_Response {
		$min = Checks::seconds( (string) apply_filters( 'bxc_timeup_min_frequency', '5m' ) );
		$fq  = array();
		foreach ( Checks::FREQUENCIES as $k => $f ) {
			if ( $f[1] >= $min ) {
				$fq[] = array( 'value' => $k, 'label' => $f[0] );
			}
		}
		$checks = array();
		foreach ( Checks::ALL as $k => $c ) {
			$checks[] = array( 'key' => $k ) + $c;
		}
		return new \WP_REST_Response(
			array(
				'checks'      => $checks,
				'frequencies' => $fq,
				'severities'  => Checks::SEVERITIES,
				'states'      => Module::STATES,
				'defaults'    => array( 'checks' => Checks::defaults(), 'config' => Checks::config_defaults(), 'alerts' => Checks::alerts_defaults() ),
				'tasks'       => bxc_core()->modules()->is_active( 'tasks' ),
			)
		);
	}

	public function preview( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		if ( ! RateLimiter::hit( 'timeupprev:' . get_current_user_id(), 20 ) ) {
			return new \WP_Error( 'bxc_rate_limited', 'Demasiadas pruebas seguidas. Espere un minuto.', array( 'status' => 429 ) );
		}
		$res = bxc_core_service( 'timeup.service' )->preview( $r->get_json_params() ?: array() );
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( $res );
	}

	public function run( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		if ( ! self::monitor( (int) $r['id'] ) ) {
			return new \WP_Error( 'bxc_not_found', 'Monitor no encontrado.', array( 'status' => 404 ) );
		}
		if ( ! RateLimiter::hit( 'timeuprun:' . get_current_user_id(), 30 ) ) {
			return new \WP_Error( 'bxc_rate_limited', 'Demasiadas inspecciones manuales. Espere un minuto.', array( 'status' => 429 ) );
		}
		$res = bxc_core_service( 'timeup.service' )->run( (int) $r['id'], true );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		bxc_core_service( 'audit' )->log( Module::ID, 'manual_check', 'Inspección manual: ' . Module::STATES[ $res['state'] ], 'bxc_monitor', (int) $r['id'] );
		return new \WP_REST_Response( array( 'result' => $res, 'monitor' => self::monitor( (int) $r['id'] ) ) );
	}

	public function report( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$res = bxc_core_service( 'timeup.service' )->report( (int) $r['id'], (int) ( $r->get_param( 'days' ) ?: 30 ) );
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( $res );
	}

	public function checks( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		if ( ! self::monitor( (int) $r['id'] ) ) {
			return new \WP_Error( 'bxc_not_found', 'Monitor no encontrado.', array( 'status' => 404 ) );
		}
		[ $per, $off, $page ] = self::page( $r );
		[ $items, $total ]    = Repository::checks( (int) $r['id'], array( 'state' => sanitize_key( (string) $r->get_param( 'state' ) ) ), $per, $off );
		$items                = array_map( static fn( $c ) => array_diff_key( $c, array( 'results' => 1 ) ), $items );
		return self::paged( $items, $total, $per, $page );
	}

	public function check( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . $wpdb->prefix . 'bxc_timeup_checks WHERE id = %d', (int) $r['id'] ), ARRAY_A ); // phpcs:ignore
		if ( ! $row || ! self::monitor( (int) $row['monitor_id'] ) ) {
			return new \WP_Error( 'bxc_not_found', 'Inspección no encontrada.', array( 'status' => 404 ) );
		}
		return new \WP_REST_Response( Repository::check_row( $row ) );
	}

	public function events( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		if ( ! self::monitor( (int) $r['id'] ) ) {
			return new \WP_Error( 'bxc_not_found', 'Monitor no encontrado.', array( 'status' => 404 ) );
		}
		[ $per, $off, $page ] = self::page( $r );
		$kinds                = array_filter( array_map( 'sanitize_key', explode( ',', (string) $r->get_param( 'kind' ) ) ) );
		[ $items, $total ]    = Repository::events( (int) $r['id'], $kinds, $per, $off );
		return self::paged( $items, $total, $per, $page );
	}

	/** Acepta el contenido actual como referencia (tras un cambio legítimo). */
	public function reset_baseline( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		if ( ! self::monitor( (int) $r['id'] ) ) {
			return new \WP_Error( 'bxc_not_found', 'Monitor no encontrado.', array( 'status' => 404 ) );
		}
		delete_post_meta( (int) $r['id'], '_bxc_timeup_baseline' );
		Repository::event( (int) $r['id'], 'baseline', 'Referencia de contenido reiniciada' );
		bxc_core_service( 'audit' )->log( Module::ID, 'baseline_reset', 'Referencia de contenido reiniciada.', 'bxc_monitor', (int) $r['id'] );
		return new \WP_REST_Response( array( 'ok' => true ) );
	}

	public function incidents( \WP_REST_Request $r ): \WP_REST_Response {
		[ $per, $off, $page ] = self::page( $r );
		$f                    = array(
			'status'     => sanitize_key( (string) $r->get_param( 'status' ) ),
			'severity'   => sanitize_key( (string) $r->get_param( 'severity' ) ),
			'monitor_id' => absint( $r->get_param( 'monitor_id' ) ),
		);
		[ $items, $total ] = Repository::incidents( $f, $per, $off );
		$names             = array();
		foreach ( $items as &$i ) {
			$mid               = $i['monitor_id'];
			$names[ $mid ]   ??= ( get_the_title( $mid ) ?: '#' . $mid );
			$i['monitor_name'] = $names[ $mid ];
		}
		return self::paged( $items, $total, $per, $page );
	}

	public function incident_action( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$i = Repository::incident( (int) $r['id'] );
		if ( ! $i ) {
			return new \WP_Error( 'bxc_not_found', 'Incidente no encontrado.', array( 'status' => 404 ) );
		}
		switch ( $r['action'] ) {
			case 'task':
				$res = bxc_core_service( 'timeup.service' )->create_task( $i['id'] );
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				return new \WP_REST_Response( $res );
			case 'ack':
				if ( 'open' !== $i['status'] ) {
					return new \WP_Error( 'bxc_invalid', 'El incidente ya está resuelto.', array( 'status' => 409 ) );
				}
				Repository::update_incident( $i['id'], array( 'acknowledged_by' => get_current_user_id() ) );
				Repository::event( $i['monitor_id'], 'ack', 'Incidente reconocido: ' . $i['check_label'], array( 'incident_id' => $i['id'], 'user_id' => get_current_user_id() ) );
				break;
			default:
				if ( 'open' !== $i['status'] ) {
					return new \WP_Error( 'bxc_invalid', 'El incidente ya está resuelto.', array( 'status' => 409 ) );
				}
				Repository::update_incident( $i['id'], array( 'status' => 'resolved', 'resolved_at' => Repository::now() ) );
				Repository::event( $i['monitor_id'], 'resolved', 'Incidente cerrado manualmente: ' . $i['check_label'], array( 'incident_id' => $i['id'], 'user_id' => get_current_user_id() ) );
				bxc_core_service( 'summary' )->invalidate( Module::ID );
		}
		bxc_core_service( 'audit' )->log( Module::ID, 'incident_' . $r['action'], $i['title'], 'bxc_timeup_incident', $i['id'] );
		return new \WP_REST_Response( Repository::incident( $i['id'] ) );
	}
}
