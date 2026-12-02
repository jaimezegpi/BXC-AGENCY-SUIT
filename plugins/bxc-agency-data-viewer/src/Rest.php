<?php
namespace BXC\DataViewer;

use BXC\Core\Rest\RestApi;
use BXC\Core\Security\Access;
use BXC\Core\Security\RateLimiter;

defined( 'ABSPATH' ) || exit;

/**
 * API bxc/v1/dataviewer/*.
 * dataviewer/items/{id}/stats/{op} reproduce, en solo lectura, la API bxc/v1/stats/{op} del sitio conectado
 * (la interfaz de STATS se monta sobre este prefijo).
 */
final class Rest {
	public function register(): void {
		$ns   = 'bxc/v1';
		$id   = array( 'id' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ) );
		$view = Access::rest( 'bxc_dataviewer_view' );
		$edit = Access::rest( 'bxc_dataviewer_edit' );
		register_rest_route( $ns, '/dataviewer/overview', array( 'methods' => 'GET', 'callback' => array( $this, 'overview' ), 'permission_callback' => $view ) );
		register_rest_route( $ns, '/dataviewer/test', array( 'methods' => 'POST', 'callback' => array( $this, 'test' ), 'permission_callback' => $edit ) );
		register_rest_route( $ns, '/dataviewer/items/(?P<id>\d+)/check', array( 'methods' => 'POST', 'callback' => array( $this, 'check' ), 'permission_callback' => $edit, 'args' => $id ) );
		register_rest_route( $ns, '/dataviewer/items/(?P<id>\d+)/revoke', array( 'methods' => 'POST', 'callback' => array( $this, 'revoke' ), 'permission_callback' => $edit, 'args' => $id ) );
		register_rest_route(
			$ns,
			'/dataviewer/items/(?P<id>\d+)/stats/(?P<op>[a-z0-9/_-]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'stats' ),
				'permission_callback' => $view,
				'args'                => $id + array( 'op' => array( 'type' => 'string', 'required' => true ) ),
			)
		);
	}

	public function overview( \WP_REST_Request $r ): \WP_REST_Response {
		$res = new \WP_REST_Response( bxc_core_service( 'dataviewer.service' )->overview( absint( $r->get_param( 'client_id' ) ) ) );
		$res->header( 'Cache-Control', 'no-store, private' );
		return $res;
	}

	private static function limited( string $what ): ?\WP_Error {
		return RateLimiter::hit( 'dv' . $what . ':' . get_current_user_id(), 20 ) ? null : new \WP_Error( 'bxc_rate_limited', 'Demasiadas solicitudes seguidas. Espere un minuto.', array( 'status' => 429 ) );
	}

	/** Prueba una conexión sin guardarla (o la guardada, si no se escribe una clave nueva). */
	public function test( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		if ( $e = self::limited( 'test' ) ) { // phpcs:ignore
			return $e;
		}
		$p      = $r->get_json_params() ?: array();
		$source = 'local' === ( $p['source'] ?? '' ) ? 'local' : 'remote';
		$conn   = array( 'source' => $source, 'url' => '', 'site_uid' => '', 'keypass' => '' );
		if ( 'remote' === $source ) {
			$url = untrailingslashit( esc_url_raw( trim( (string) ( $p['url'] ?? '' ) ), array( 'http', 'https' ) ) );
			$t   = \BXC\Core\Url\SafeHttp::target( $url );
			if ( '' === $url || is_wp_error( $t ) ) {
				return new \WP_Error( 'bxc_invalid', is_wp_error( $t ) ? $t->get_error_message() : 'URL no válida.', array( 'status' => 400 ) );
			}
			$conn = array( 'source' => 'remote', 'url' => $url, 'site_uid' => strtolower( trim( (string) ( $p['site_uid'] ?? '' ) ) ), 'keypass' => trim( (string) ( $p['keypass'] ?? '' ) ) );
			if ( '' === $conn['keypass'] && ! empty( $p['id'] ) ) {
				$conn['keypass'] = Module::keypass( absint( $p['id'] ) );
			}
		}
		$res = bxc_core_service( 'dataviewer.service' )->test( $conn );
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( $res );
	}

	/** Comprobación manual: vacía la caché y actualiza el resumen. */
	public function check( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		if ( $e = self::limited( 'check' ) ) { // phpcs:ignore
			return $e;
		}
		if ( ! Module::type()->get( (int) $r['id'] ) ) {
			return new \WP_Error( 'bxc_not_found', 'Sitio no encontrado.', array( 'status' => 404 ) );
		}
		Service::flush( (int) $r['id'] );
		$res = bxc_core_service( 'dataviewer.service' )->check( (int) $r['id'] );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new \WP_REST_Response( array( 'result' => $res, 'site' => Module::type()->get( (int) $r['id'] ) ) );
	}

	public function revoke( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$res = bxc_core_service( 'dataviewer.service' )->revoke( (int) $r['id'] );
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( Module::type()->get( (int) $r['id'] ) );
	}

	/** Proxy de solo lectura hacia el STATS del sitio. */
	public function stats( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$id = (int) $r['id'];
		$op = trim( (string) $r['op'], '/' );
		$personal = (bool) preg_match( '#^leads#', $op );
		if ( $personal && ! current_user_can( 'bxc_dataviewer_personal' ) ) {
			return new \WP_Error( 'bxc_forbidden', 'No tiene permiso para ver leads de los sitios conectados.', array( 'status' => 403 ) );
		}
		$params = $r->get_query_params();
		unset( $params['_wpnonce'], $params['rest_route'], $params['op'], $params['id'] );
		$params = array_filter( $params, 'is_scalar' );
		$res    = bxc_core_service( 'dataviewer.service' )->fetch( $id, $op, $params );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( isset( $res['error'] ) ) {
			return new \WP_Error( (string) $res['error']['code'], (string) $res['error']['message'], array( 'status' => (int) $res['status'] ) );
		}
		if ( $personal ) {
			bxc_core_service( 'audit' )->log( Module::ID, 'leads_view', sprintf( 'Consulta de leads del sitio conectado (%s).', $op ), 'bxc_dlsite', $id );
		}
		if ( isset( $res['raw'] ) ) {
			$bin = base64_decode( (string) $res['raw']['b64'], true );
			if ( false === $bin ) {
				return new \WP_Error( 'bxc_dv_format', 'Archivo no válido.', array( 'status' => 502 ) );
			}
			$mime = (string) $res['raw']['mime'];
			// Solo tipos esperados (informes, hojas de cálculo, PDF, CSV).
			if ( ! preg_match( '#^(text/(html|csv|plain)|application/(pdf|vnd\.openxmlformats-officedocument\.spreadsheetml\.sheet|octet-stream|json))\b#', $mime ) ) {
				$mime = 'application/octet-stream';
			}
			return RestApi::raw( $bin, $mime, sanitize_file_name( (string) $res['raw']['filename'] ), ! empty( $res['raw']['inline'] ) );
		}
		$data = $res['data'] ?? null;
		if ( 'meta' === $op && is_array( $data ) ) {
			$data = self::meta( $id, $data );
		}
		$out = new \WP_REST_Response( $data, (int) $res['status'] );
		$out->header( 'Cache-Control', 'no-store, private' );
		return $out;
	}

	/** Ajusta los metadatos de STATS al modo de solo lectura del visor. */
	private static function meta( int $id, array $m ): array {
		$rec           = Module::type()->get( $id );
		$remote        = $rec['remote'] ?? array();
		$leads_shared  = 'local' === ( $rec['source'] ?? '' ) || ! empty( $remote['leads'] );
		$m['caps']     = array(
			'view'    => true,
			'edit'    => false,
			'reports' => false,
			'export'  => current_user_can( 'bxc_dataviewer_view' ),
			'leads'   => $leads_shared && current_user_can( 'bxc_dataviewer_personal' ),
		);
		$m['reports']   = array();
		$m['remote']    = true;
		$m['site_id']   = $id;
		$m['site_name'] = (string) ( $rec['name'] ?? '' );
		$m['site_url']  = (string) ( $rec['url'] ?? '' );
		return $m;
	}
}
