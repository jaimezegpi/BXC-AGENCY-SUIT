<?php
namespace BXC\Core\Rest;

use BXC\Core\Support\Container;

defined( 'ABSPATH' ) || exit;

/**
 * API REST del Core: namespace bxc/v1. Todas las rutas exigen sesión, capacidad y nonce (X-WP-Nonce).
 */
final class RestApi {
	public const NS = 'bxc/v1';

	public function __construct( private Container $c ) {}

	public function boot(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_filter( 'rest_pre_serve_request', array( self::class, 'serve_raw' ), 10, 4 );
	}

	/**
	 * Respuesta binaria (descargas, imágenes generadas) desde un endpoint REST.
	 * El contenido viaja en data; serve_raw() lo envía sin serializar a JSON.
	 */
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

	public function routes(): void {
		( new SystemController( $this->c ) )->register();
		( new ClientsController( $this->c ) )->register();
		( new RelationsController( $this->c ) )->register();
		( new UrlController( $this->c ) )->register();
		( new NotificationsController( $this->c ) )->register();
		( new AuditController( $this->c ) )->register();
		( new MediaController( $this->c ) )->register();
		/** Permite a los módulos registrar rutas en el mismo namespace con los helpers del Core. */
		do_action( 'bxc_core_rest_init', self::NS );
	}
}
