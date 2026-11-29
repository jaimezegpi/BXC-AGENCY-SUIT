<?php
namespace BXC\Emms;

defined( 'ABSPATH' ) || exit;

/** Vista pública: /{base}/p/emms/{token}. Muestra exactamente el HTML final del emailing. */
final class PublicView {
	public static function render( string $token, string $variant ): bool {
		if ( 'view' !== $variant ) {
			return false;
		}
		$id = Module::type()->find_by_token( $token );
		$e  = $id ? Module::type()->get( $id ) : null;
		if ( ! $e || 'archived' === $e['status'] ) {
			return false;
		}
		$html = bxc_core_service( 'emms.service' )->html( $id );
		if ( is_wp_error( $html ) ) {
			return false;
		}
		header( 'Content-Type: text/html; charset=utf-8' );
		// Sin scripts; imágenes externas permitidas (como en un cliente de correo); enlaces abren en pestaña nueva.
		header( "Content-Security-Policy: default-src 'none'; img-src * data:; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'; sandbox allow-popups allow-popups-to-escape-sandbox allow-top-navigation-by-user-activation" );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- HTML generado por el motor a partir de datos saneados.
		return true;
	}
}
