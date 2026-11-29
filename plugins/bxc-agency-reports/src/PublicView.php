<?php
namespace BXC\Reports;

defined( 'ABSPATH' ) || exit;

/**
 * Vista pública: /{base}/p/reports/{token}[/pdf]. Muestra la última versión generada (no datos en vivo).
 * El enlace se crea y revoca con el permiso bxc_reports_publish; sin scripts (CSP estricta).
 */
final class PublicView {
	public static function render( string $token, string $variant ): bool {
		if ( ! in_array( $variant, array( '', 'view', 'pdf' ), true ) ) {
			return false;
		}
		$id  = Module::type()->find_by_token( $token );
		$rec = $id ? Module::type()->get( $id ) : null;
		if ( ! $rec || 'archived' === $rec['status'] ) {
			return false;
		}
		$last = Versions::latest( $id, true );
		if ( ! $last ) {
			return false;
		}
		$f = ( new Service() )->file( $last['id'], 'pdf' === $variant ? 'pdf' : 'html' );
		if ( is_wp_error( $f ) ) {
			return false;
		}
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Referrer-Policy: no-referrer' );
			header( 'X-Robots-Tag: noindex, nofollow' );
			if ( 'pdf' === $variant ) {
				header( 'Content-Type: application/pdf' );
				header( 'Content-Disposition: inline; filename="' . str_replace( '"', '', $f['filename'] ) . '"' );
				header( 'Content-Length: ' . strlen( $f['bytes'] ) );
			} else {
				header( 'Content-Type: text/html; charset=utf-8' );
				header( "Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'" );
			}
		}
		echo $f['bytes']; // phpcs:ignore WordPress.Security.EscapeOutput -- archivo generado por el renderizador a partir de datos escapados.
		return true;
	}
}
