<?php
namespace BXC\Qr;

use BXC\Core\Rest\RestApi;
use BXC\Core\Security\Access;
use BXC\Core\Security\RateLimiter;
use BXC\Core\Url\UrlEngine;

defined( 'ABSPATH' ) || exit;

final class Rest {
	public function register(): void {
		$ns = 'bxc/v1';
		$id = array( 'id' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ) );
		register_rest_route( $ns, '/qr/preview', array( 'methods' => 'POST', 'callback' => array( $this, 'preview' ), 'permission_callback' => Access::rest( 'bxc_qr_edit' ) ) );
		register_rest_route( $ns, '/qr/logo', array( 'methods' => 'POST', 'callback' => array( $this, 'logo' ), 'permission_callback' => Access::rest( 'bxc_qr_edit' ) ) );
		register_rest_route( $ns, '/qr/stats', array( 'methods' => 'GET', 'callback' => array( $this, 'stats' ), 'permission_callback' => Access::rest( 'bxc_qr_view' ) ) );
		register_rest_route( $ns, '/qr/items/(?P<id>\d+)/image', array( 'methods' => 'GET', 'callback' => array( $this, 'image' ), 'permission_callback' => Access::rest( 'bxc_qr_view', 'media' ), 'args' => $id ) );
		register_rest_route( $ns, '/qr/items/(?P<id>\d+)/zip', array( 'methods' => 'GET', 'callback' => array( $this, 'zip' ), 'permission_callback' => Access::rest( 'bxc_qr_view' ), 'args' => $id ) );
		register_rest_route( $ns, '/qr/items/(?P<id>\d+)/validate', array( 'methods' => 'POST', 'callback' => array( $this, 'validate' ), 'permission_callback' => Access::rest( 'bxc_qr_edit' ), 'args' => $id ) );
	}

	/** Vista previa en vivo del editor (sin guardar; validación rápida sin decodificar). */
	public function preview( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		if ( ! RateLimiter::hit( 'qrprev:' . get_current_user_id(), 150 ) ) {
			return new \WP_Error( 'bxc_rate_limited', 'Demasiadas vistas previas. Espere un momento.', array( 'status' => 429 ) );
		}
		$p = $r->get_json_params() ?: $r->get_params();
		$d = array(
			'content_type'     => isset( Payload::TYPES[ $p['content_type'] ?? '' ] ) ? $p['content_type'] : 'url',
			'destination'      => mb_substr( trim( wp_strip_all_tags( (string) ( $p['destination'] ?? '' ) ) ), 0, 2000 ),
			'utm'              => UrlEngine::sanitize_utm( $p['utm'] ?? array() ),
			'custom_params'    => UrlEngine::sanitize_custom( $p['custom_params'] ?? array() ),
			'inherit_campaign' => ! isset( $p['inherit_campaign'] ) || ! empty( $p['inherit_campaign'] ),
			'campaign_id'      => absint( $p['campaign_id'] ?? 0 ),
			'url_id'           => absint( $p['url_id'] ?? 0 ),
			'payload'          => Payload::sanitize( $p['payload'] ?? array() ),
		);
		$ecc   = in_array( $p['ecc'] ?? '', Renderer::ECC, true ) ? $p['ecc'] : 'M';
		$style = Module::resolve_logo( Renderer::normalize_style( $p['style'] ?? array() ) );
		if ( is_wp_error( $style ) ) {
			return $style;
		}
		$c = Module::compute( $d );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		if ( $style['logo_media_id'] ) {
			$ecc = 'H';
		}
		$rend = bxc_core_service( 'qr.renderer' );
		$svg  = $rend->svg( $c['data'], $ecc, $style, 400 );
		if ( is_wp_error( $svg ) ) {
			return $svg;
		}
		return new \WP_REST_Response(
			array(
				'svg'        => $svg,
				'data'       => $c['data'],
				'final_url'  => $c['final_url'],
				'warnings'   => $c['warnings'],
				'ecc'        => $ecc,
				'validation' => $rend->validate( $c['data'], $ecc, $style, false ),
			)
		);
	}

	public function image( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$format = 'png' === $r->get_param( 'format' ) ? 'png' : 'svg';
		$img    = bxc_core_service( 'qr.service' )->image( (int) $r['id'], $format, absint( $r->get_param( 'size' ) ) );
		if ( is_wp_error( $img ) ) {
			return $img;
		}
		return RestApi::raw( $img['content'], $img['mime'], $img['filename'], ! $r->get_param( 'download' ) );
	}

	public function zip( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$z = bxc_core_service( 'qr.service' )->zip( (int) $r['id'] );
		return is_wp_error( $z ) ? $z : RestApi::raw( $z['content'], $z['mime'], $z['filename'] );
	}

	public function validate( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$q = bxc_core_service( 'qr.service' )->revalidate( (int) $r['id'] );
		return is_wp_error( $q ) ? $q : new \WP_REST_Response( $q );
	}

	/** Logotipo propio (cuando no se usa ASSETS): imagen ráster privada del módulo, máx. 2 MB. */
	public function logo( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$f = $r->get_file_params()['file'] ?? null;
		if ( ! $f || ! empty( $f['error'] ) || empty( $f['tmp_name'] ) ) {
			return new \WP_Error( 'bxc_upload', 'No se recibió el archivo.', array( 'status' => 400 ) );
		}
		if ( ! is_uploaded_file( $f['tmp_name'] ) && ! apply_filters( 'bxc_qr_allow_local_upload', false, $f ) ) {
			return new \WP_Error( 'bxc_upload', 'Carga no válida.', array( 'status' => 400 ) );
		}
		if ( (int) $f['size'] > 2 * MB_IN_BYTES ) {
			return new \WP_Error( 'bxc_upload', 'El logotipo supera 2 MB.', array( 'status' => 400 ) );
		}
		$name = sanitize_file_name( (string) $f['name'] );
		if ( ! in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), array( 'png', 'jpg', 'jpeg', 'webp', 'gif' ), true ) ) {
			return new \WP_Error( 'bxc_upload', 'El logotipo debe ser PNG, JPG, WebP o GIF.', array( 'status' => 400 ) );
		}
		$id = bxc_core_service( 'media' )->store_file( $f['tmp_name'], array( 'module' => Module::ID, 'filename' => $name, 'title' => $name, 'visibility' => 'private' ), true );
		if ( is_wp_error( $id ) ) {
			$id->add_data( array( 'status' => 400 ) );
			return $id;
		}
		$m = bxc_core_service( 'media' )->get( $id );
		return new \WP_REST_Response( array( 'media_id' => $id, 'url' => $m['url'] ?? '', 'title' => $m['title'] ?? $name ), 201 );
	}

	public function stats(): \WP_REST_Response {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT m.meta_value s, COUNT(*) n FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_bxc_qr_valid' WHERE p.post_type = 'bxc_qr' AND p.post_status = 'publish' GROUP BY m.meta_value", ARRAY_A ); // phpcs:ignore
		$out  = array_fill_keys( array_keys( Module::VSTATES ), 0 );
		foreach ( (array) $rows as $row ) {
			if ( isset( $out[ $row['s'] ] ) ) {
				$out[ $row['s'] ] = (int) $row['n'];
			}
		}
		return new \WP_REST_Response( $out );
	}
}
