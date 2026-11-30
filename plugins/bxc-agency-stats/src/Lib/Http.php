<?php
namespace BXC\Stats\Lib;

defined( 'ABSPATH' ) || exit;

/**
 * Respuestas binarias desde REST en modo independiente (equivalente a RestApi::raw del Core, misma cabecera X-BXC-Raw).
 */
final class Http {
	public static function boot(): void {
		add_filter( 'rest_pre_serve_request', array( self::class, 'serve_raw' ), 10, 4 );
	}

	public static function raw( string $content, string $mime, string $filename = '', bool $inline = false ): \WP_REST_Response {
		$res = new \WP_REST_Response( $content, 200 );
		$res->header( 'Content-Type', $mime );
		$res->header( 'X-Content-Type-Options', 'nosniff' );
		$res->header( 'Content-Security-Policy', "default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox" );
		$res->header( 'Cache-Control', 'private, no-store' );
		$res->header( 'X-BXC-Raw', '1' );
		if ( '' !== $filename ) {
			$res->header( 'Content-Disposition', sprintf( '%s; filename="%s"', $inline ? 'inline' : 'attachment', str_replace( array( '"', "\r", "\n" ), '', $filename ) ) );
		}
		return $res;
	}

	/** @param mixed $served */
	public static function serve_raw( $served, $result, $request, $server ) {
		if ( $served || ! $result instanceof \WP_HTTP_Response || empty( $result->get_headers()['X-BXC-Raw'] ) || ! is_string( $result->get_data() ) ) {
			return $served;
		}
		$data = $result->get_data();
		if ( ! headers_sent() ) {
			header( 'Content-Length: ' . strlen( $data ) );
		}
		echo $data; // phpcs:ignore WordPress.Security.EscapeOutput -- contenido binario generado por el servidor.
		return true;
	}
}
