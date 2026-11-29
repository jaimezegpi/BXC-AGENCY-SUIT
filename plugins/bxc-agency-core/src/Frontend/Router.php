<?php
namespace BXC\Core\Frontend;

use BXC\Core\Install\Settings;
use BXC\Core\Security\Access;
use BXC\Core\Security\Capabilities;
use BXC\Core\Support\Container;

defined( 'ABSPATH' ) || exit;

/**
 * Front-End independiente del escritorio de WordPress en /{base_slug}.
 */
final class Router {
	public function __construct( private Container $c ) {}

	public function boot(): void {
		add_action( 'init', array( self::class, 'add_rewrite_rules' ), 10 );
		add_action( 'init', array( $this, 'maybe_flush' ), 99 );
		add_filter( 'query_vars', static fn( $v ) => array_merge( $v, array( 'bxc_app', 'bxc_route' ) ) );
		add_action( 'template_redirect', array( $this, 'dispatch' ), 0 );
	}

	public static function base(): string {
		return (string) Settings::get( 'base_slug' );
	}

	public static function url( string $route = '' ): string {
		return home_url( '/' . self::base() . '/' . ltrim( $route, '/' ) );
	}

	public static function add_rewrite_rules(): void {
		$b = preg_quote( self::base(), '#' );
		add_rewrite_rule( '^' . $b . '/?$', 'index.php?bxc_app=1&bxc_route=', 'top' );
		add_rewrite_rule( '^' . $b . '/(.+?)/?$', 'index.php?bxc_app=1&bxc_route=$matches[1]', 'top' );
	}

	public function maybe_flush(): void {
		if ( get_option( 'bxc_core_flush_rewrite' ) ) {
			delete_option( 'bxc_core_flush_rewrite' );
			flush_rewrite_rules( false );
		}
	}

	private function dispatch_public( string $module_id, string $token, string $variant ): void {
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: no-referrer' );
		$ip = \BXC\Core\Security\Crypto::client_ip();
		if ( ! \BXC\Core\Security\RateLimiter::hit( 'public:' . $ip, 240 ) ) {
			status_header( 429 );
			echo 'Demasiadas solicitudes.';
			return;
		}
		$reg    = $this->c->get( 'modules' );
		$module = $reg->get( $module_id );
		if ( ! $module || ! $reg->is_active( $module_id ) || ! $module->public || ! call_user_func( $module->public, $token, $variant ) ) {
			status_header( 404 );
			nocache_headers();
			echo '<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>No disponible</title><p style="font-family:system-ui;padding:40px">Este enlace no existe o fue revocado.</p>';
		}
	}

	/** URL pública de un módulo. */
	public static function public_url( string $module, string $token, string $variant = '' ): string {
		return self::url( 'p/' . $module . '/' . $token . ( $variant ? '/' . $variant : '' ) );
	}

	public function dispatch(): void {
		if ( ! get_query_var( 'bxc_app' ) ) {
			return;
		}
		$route = trim( (string) get_query_var( 'bxc_route' ), '/' );

		// Enlaces públicos de módulos: /{base}/p/{modulo}/{token}[/{variante}] — token aleatorio y revocable.
		if ( preg_match( '#^p/([a-z0-9_]+)/([A-Za-z0-9_-]{20,64})(?:/([a-z0-9_-]{1,20}))?$#', $route, $pm ) ) {
			$this->dispatch_public( $pm[1], $pm[2], $pm[3] ?? 'view' );
			exit;
		}

		// Permite a módulos atender rutas públicas propias con sus propios controles.
		$public = apply_filters( 'bxc_core_public_route', null, $route );
		if ( null !== $public ) {
			exit;
		}

		if ( ! is_user_logged_in() ) {
			auth_redirect();
			exit;
		}

		nocache_headers();
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );

		if ( ! Access::can( Capabilities::ACCESS ) ) {
			status_header( 403 );
			$this->c->get( 'audit' )->log( 'core', 'access_denied', 'Intento de acceso a la suite sin permisos.', 'route', substr( $route, 0, 60 ) );
			( new Shell( $this->c ) )->render_forbidden();
			exit;
		}

		if ( preg_match( '#^file/(\d+)(?:/(original|thumb|download))?$#', $route, $m ) ) {
			$media = $this->c->get( 'media' );
			$item  = $media->get( (int) $m[1] );
			$mod   = $item ? $this->c->get( 'modules' )->get( $item['module'] ) : null;
			if ( ! $item || ( 'core' !== $item['module'] && ( ! $mod || ! current_user_can( $mod->access_cap ) ) ) ) {
				status_header( 404 );
				exit;
			}
			$media->serve( (int) $m[1], $m[2] ?? 'original' );
		}

		status_header( 200 );
		( new Shell( $this->c ) )->render( $route );
		exit;
	}
}
