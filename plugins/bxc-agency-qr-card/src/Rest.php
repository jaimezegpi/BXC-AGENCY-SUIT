<?php
namespace BXC\QrCard;

use BXC\Core\Rest\RestApi;
use BXC\Core\Security\Access;
use BXC\Core\Security\RateLimiter;
use BXC\Qr\Payload;

defined( 'ABSPATH' ) || exit;

final class Rest {
	public function register(): void {
		$ns = 'bxc/v1';
		$id = array( 'id' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ) );
		register_rest_route( $ns, '/qrcard/preview', array( 'methods' => 'POST', 'callback' => array( $this, 'preview' ), 'permission_callback' => Access::rest( 'bxc_qrcard_edit' ) ) );
		register_rest_route( $ns, '/qrcard/image', array( 'methods' => 'POST', 'callback' => array( $this, 'upload' ), 'permission_callback' => Access::rest( 'bxc_qrcard_edit' ) ) );
		register_rest_route( $ns, '/qrcard/items/(?P<id>\d+)/download', array( 'methods' => 'GET', 'callback' => array( $this, 'download' ), 'permission_callback' => Access::rest( 'bxc_qrcard_view' ), 'args' => $id ) );
		register_rest_route( $ns, '/qrcard/items/(?P<id>\d+)/zip', array( 'methods' => 'GET', 'callback' => array( $this, 'zip' ), 'permission_callback' => Access::rest( 'bxc_qrcard_view' ), 'args' => $id ) );
		register_rest_route( $ns, '/qrcard/items/(?P<id>\d+)/validate', array( 'methods' => 'POST', 'callback' => array( $this, 'validate' ), 'permission_callback' => Access::rest( 'bxc_qrcard_edit' ), 'args' => $id ) );
	}

	/** Vista previa del QR (vCard compacta) sin guardar. */
	public function preview( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		if ( ! RateLimiter::hit( 'qrcardprev:' . get_current_user_id(), 150 ) ) {
			return new \WP_Error( 'bxc_rate_limited', 'Demasiadas vistas previas. Espere un momento.', array( 'status' => 429 ) );
		}
		$p   = $r->get_json_params() ?: $r->get_params();
		$txt = static fn( string $k, int $max ) => mb_substr( sanitize_text_field( (string) ( $p[ $k ] ?? '' ) ), 0, $max );
		$d   = array(
			'first_name'  => $txt( 'first_name', 80 ),
			'last_name'   => $txt( 'last_name', 80 ),
			'job_title'   => $txt( 'job_title', 120 ),
			'company'     => $txt( 'company', 120 ),
			'phone'       => Payload::phone( (string) ( $p['phone'] ?? '' ) ),
			'mobile'      => Payload::phone( (string) ( $p['mobile'] ?? '' ) ),
			'email'       => sanitize_email( (string) ( $p['email'] ?? '' ) ),
			'website'     => esc_url_raw( trim( (string) ( $p['website'] ?? '' ) ), array( 'http', 'https' ) ),
			'street'      => $txt( 'street', 150 ),
			'city'        => $txt( 'city', 80 ),
			'region'      => $txt( 'region', 80 ),
			'postal_code' => $txt( 'postal_code', 20 ),
			'country'     => $txt( 'country', 80 ),
			'socials'     => Module::sanitize_socials( $p['socials'] ?? array() ),
			'about'       => mb_substr( sanitize_textarea_field( (string) ( $p['about'] ?? '' ) ), 0, 600 ),
			'qr_style'    => Module::sanitize_qr_style( $p['qr_style'] ?? array() ),
			'qr_ecc'      => in_array( $p['qr_ecc'] ?? '', array( 'L', 'M', 'Q', 'H' ), true ) ? $p['qr_ecc'] : 'M',
		);
		if ( '' === $d['first_name'] ) {
			$d['first_name'] = 'Nombre';
		}
		$c = Module::compute( $d, false );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$svg = bxc_core_service( 'qr.renderer' )->svg( $c['vcard'], $d['qr_ecc'], $d['qr_style'], 320 );
		return is_wp_error( $svg ) ? $svg : new \WP_REST_Response( array( 'svg' => $svg, 'vcard' => $c['vcard'], 'validation' => $c['validation'] ) );
	}

	/** Foto o logotipo propios (sin ASSETS): imagen ráster privada del módulo, máx. 3 MB. */
	public function upload( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$f = $r->get_file_params()['file'] ?? null;
		if ( ! $f || ! empty( $f['error'] ) || empty( $f['tmp_name'] ) ) {
			return new \WP_Error( 'bxc_upload', 'No se recibió el archivo.', array( 'status' => 400 ) );
		}
		if ( ! is_uploaded_file( $f['tmp_name'] ) && ! apply_filters( 'bxc_qrcard_allow_local_upload', false, $f ) ) {
			return new \WP_Error( 'bxc_upload', 'Carga no válida.', array( 'status' => 400 ) );
		}
		if ( (int) $f['size'] > 3 * MB_IN_BYTES ) {
			return new \WP_Error( 'bxc_upload', 'La imagen supera 3 MB.', array( 'status' => 400 ) );
		}
		$name = sanitize_file_name( (string) $f['name'] );
		if ( ! in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), array( 'png', 'jpg', 'jpeg', 'webp', 'gif' ), true ) ) {
			return new \WP_Error( 'bxc_upload', 'Use una imagen PNG, JPG, WebP o GIF.', array( 'status' => 400 ) );
		}
		$id = bxc_core_service( 'media' )->store_file( $f['tmp_name'], array( 'module' => Module::ID, 'filename' => $name, 'title' => $name, 'visibility' => 'private' ), true );
		if ( is_wp_error( $id ) ) {
			$id->add_data( array( 'status' => 400 ) );
			return $id;
		}
		$m = bxc_core_service( 'media' )->get( $id );
		return new \WP_REST_Response( array( 'media_id' => $id, 'url' => $m['url'] ?? '', 'thumb_url' => $m['thumb_url'] ?? '', 'title' => $m['title'] ?? $name ), 201 );
	}

	public function download( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$fmt = (string) $r->get_param( 'format' );
		$svc = bxc_core_service( 'qrcard.service' );
		$out = 'vcf' === $fmt ? $svc->vcf( (int) $r['id'] ) : $svc->image( (int) $r['id'], 'png' === $fmt ? 'png' : 'svg', max( 128, min( 2048, absint( $r->get_param( 'size' ) ) ?: 1024 ) ) );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		return RestApi::raw( $out['content'], $out['mime'], $out['filename'], 'vcf' !== $fmt && ! $r->get_param( 'download' ) );
	}

	public function zip( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$z = bxc_core_service( 'qrcard.service' )->zip( (int) $r['id'] );
		return is_wp_error( $z ) ? $z : RestApi::raw( $z['content'], $z['mime'], $z['filename'] );
	}

	public function validate( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$c = Module::type()->get( (int) $r['id'] );
		if ( ! $c ) {
			return new \WP_Error( 'bxc_not_found', 'Tarjeta no encontrada.', array( 'status' => 404 ) );
		}
		$res = Module::type()->update( (int) $r['id'], array( 'first_name' => $c['first_name'] ) );
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( Module::type()->get( (int) $r['id'] ) );
	}
}
