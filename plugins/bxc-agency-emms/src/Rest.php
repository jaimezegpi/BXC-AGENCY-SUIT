<?php
namespace BXC\Emms;

use BXC\Core\Rest\RestApi;
use BXC\Core\Security\Access;
use BXC\Core\Security\RateLimiter;
use BXC\Core\Url\UrlEngine;

defined( 'ABSPATH' ) || exit;

final class Rest {
	public function register(): void {
		$ns = 'bxc/v1';
		$id = array( 'id' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ) );
		register_rest_route( $ns, '/emms/render', array( 'methods' => 'POST', 'callback' => array( $this, 'render' ), 'permission_callback' => Access::rest( 'bxc_emms_edit' ) ) );
		register_rest_route( $ns, '/emms/stats', array( 'methods' => 'GET', 'callback' => array( $this, 'stats' ), 'permission_callback' => Access::rest( 'bxc_emms_view' ) ) );
		register_rest_route( $ns, '/emms/items/(?P<id>\d+)/html', array( 'methods' => 'GET', 'callback' => array( $this, 'html' ), 'permission_callback' => Access::rest( 'bxc_emms_view' ), 'args' => $id ) );
		register_rest_route( $ns, '/emms/items/(?P<id>\d+)/zip', array( 'methods' => 'GET', 'callback' => array( $this, 'zip' ), 'permission_callback' => Access::rest( 'bxc_emms_view' ), 'args' => $id ) );
		register_rest_route( $ns, '/emms/items/(?P<id>\d+)/thumbnail', array( 'methods' => 'GET', 'callback' => array( $this, 'thumbnail' ), 'permission_callback' => Access::rest( 'bxc_emms_view', 'media' ), 'args' => $id ) );
		register_rest_route( $ns, '/emms/items/(?P<id>\d+)/validate', array( 'methods' => 'POST', 'callback' => array( $this, 'validate' ), 'permission_callback' => Access::rest( 'bxc_emms_edit' ), 'args' => $id ) );
	}

	/** Render en vivo del editor: HTML de vista previa (con marcadores) + validación del HTML final. */
	public function render( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		if ( ! RateLimiter::hit( 'emmsrender:' . get_current_user_id(), 240 ) ) {
			return new \WP_Error( 'bxc_rate_limited', 'Demasiadas actualizaciones de vista previa. Espere un momento.', array( 'status' => 429 ) );
		}
		$p = $r->get_json_params() ?: array();
		$d = array(
			'name'             => sanitize_text_field( (string) ( $p['name'] ?? '' ) ),
			'subject'          => mb_substr( sanitize_text_field( (string) ( $p['subject'] ?? '' ) ), 0, 200 ),
			'preheader'        => mb_substr( sanitize_text_field( (string) ( $p['preheader'] ?? '' ) ), 0, 200 ),
			'general_url'      => mb_substr( trim( wp_strip_all_tags( (string) ( $p['general_url'] ?? '' ) ) ), 0, 2000 ),
			'utm'              => UrlEngine::sanitize_utm( $p['utm'] ?? array() ),
			'custom_params'    => UrlEngine::sanitize_custom( $p['custom_params'] ?? array() ),
			'inherit_campaign' => ! isset( $p['inherit_campaign'] ) || ! empty( $p['inherit_campaign'] ),
			'campaign_id'      => absint( $p['campaign_id'] ?? 0 ),
			'design'           => Design::sanitize( $p['design'] ?? array() ),
		);
		$final = Module::build( $d );
		if ( is_wp_error( $final ) ) {
			return $final;
		}
		$prev = Module::build( $d, true );
		return new \WP_REST_Response(
			array(
				'preview'    => $prev['html'],
				'final_url'  => $final['final_url'],
				'design'     => $d['design'],
				'validation' => Checker::check( $final['html'], $d['design'], $final['warnings'], $d ),
			)
		);
	}

	public function html( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$h = bxc_core_service( 'emms.service' )->html( (int) $r['id'] );
		if ( is_wp_error( $h ) ) {
			return $h;
		}
		$e = Module::type()->get( (int) $r['id'] );
		if ( $r->get_param( 'download' ) ) {
			return RestApi::raw( $h, 'text/html; charset=utf-8', Service::slug( $e ) . '.html' );
		}
		// Vista dentro de la suite: HTML como texto para mostrarlo en un iframe aislado (srcdoc + sandbox).
		return new \WP_REST_Response( array( 'html' => $h ) );
	}

	public function zip( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$z = bxc_core_service( 'emms.service' )->zip( (int) $r['id'] );
		return is_wp_error( $z ) ? $z : RestApi::raw( $z['content'], $z['mime'], $z['filename'] );
	}

	public function thumbnail( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$t = bxc_core_service( 'emms.service' )->thumbnail( (int) $r['id'] );
		if ( is_wp_error( $t ) ) {
			return $t;
		}
		$res = RestApi::raw( $t['content'], $t['mime'], $t['filename'], true );
		$res->header( 'Cache-Control', 'private, max-age=300' );
		return $res;
	}

	public function validate( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$e = Module::type()->get( (int) $r['id'] );
		if ( ! $e ) {
			return new \WP_Error( 'bxc_not_found', 'Emailing no encontrado.', array( 'status' => 404 ) );
		}
		$res = Module::type()->update( (int) $r['id'], array( 'name' => $e['name'] ) );
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( Module::type()->get( (int) $r['id'] ) );
	}

	public function stats(): \WP_REST_Response {
		$c = Module::type()->counts();
		return new \WP_REST_Response( array( 'by_status' => $c, 'total' => array_sum( $c ) ) );
	}
}
