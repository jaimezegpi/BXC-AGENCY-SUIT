<?php
namespace BXC\Stats;

use BXC\Stats\Lib\Http;
use BXC\Stats\Lib\Icons;
use BXC\Stats\Lib\RecordsRest;

defined( 'ABSPATH' ) || exit;

/**
 * Modo independiente (sin BXC Agency Core): panel propio en /{slug}/stats con la misma interfaz que en la suite
 * (copia del framework Front-End del Core en assets/app), rutas REST mínimas que ese framework espera,
 * menú en el escritorio y capacidades para administradores.
 */
final class App {
	public const QV = 'bxc_stats_app';

	public static function slug(): string {
		$s = sanitize_title( (string) apply_filters( 'bxc_stats_app_slug', 'bxc-stats' ) );
		return '' !== $s ? $s : 'bxc-stats';
	}

	public static function url( string $route = 'stats' ): string {
		return home_url( '/' . self::slug() . '/' . ltrim( $route, '/' ) );
	}

	public static function boot(): void {
		add_action( 'init', array( self::class, 'rewrite' ), 10 );
		add_action( 'init', array( self::class, 'maybe_flush' ), 99 );
		add_filter( 'query_vars', static fn( $v ) => array_merge( $v, array( self::QV, 'bxc_stats_route' ) ) );
		add_action( 'template_redirect', array( self::class, 'dispatch' ), 0 );
		add_action( 'rest_api_init', array( self::class, 'rest' ) );
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_notices', array( self::class, 'notices' ) );
		Http::boot();
		self::grant_caps();
	}

	/** Concede las capacidades de STATS a los administradores la primera vez (si luego se retiran, no se reponen). */
	public static function grant_caps(): void {
		$granted = (array) get_option( 'bxc_stats_granted_caps', array() );
		$new     = array_values( array_diff( array_keys( Module::CAPS ), $granted ) );
		if ( ! $new ) {
			return;
		}
		$role = get_role( 'administrator' );
		if ( $role ) {
			foreach ( $new as $cap ) {
				$role->add_cap( $cap );
			}
		}
		update_option( 'bxc_stats_granted_caps', array_values( array_unique( array_merge( $granted, $new ) ) ), false );
	}

	public static function rewrite(): void {
		$b = preg_quote( self::slug(), '#' );
		add_rewrite_rule( '^' . $b . '/?$', 'index.php?' . self::QV . '=1&bxc_stats_route=', 'top' );
		add_rewrite_rule( '^' . $b . '/(.+?)/?$', 'index.php?' . self::QV . '=1&bxc_stats_route=$matches[1]', 'top' );
	}

	public static function maybe_flush(): void {
		if ( get_option( 'bxc_stats_flush_rewrite' ) ) {
			delete_option( 'bxc_stats_flush_rewrite' );
			flush_rewrite_rules( false );
		}
	}

	public static function dispatch(): void {
		if ( ! get_query_var( self::QV ) ) {
			return;
		}
		if ( ! is_user_logged_in() ) {
			auth_redirect();
			exit;
		}
		nocache_headers();
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		if ( ! current_user_can( 'bxc_stats_view' ) ) {
			status_header( 403 );
			printf( '<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Sin acceso</title><p style="font-family:system-ui;padding:40px">%s</p>', esc_html( 'No tiene permisos para ver las estadísticas.' ) );
			exit;
		}
		status_header( 200 );
		self::render( trim( (string) get_query_var( 'bxc_stats_route' ), '/' ) );
		exit;
	}

	private static function render( string $route ): void {
		$v = BXC_STATS_VERSION;
		wp_register_style( 'bxc-design-system', BXC_STATS_URL . 'assets/app/design-system.css', array(), $v );
		wp_register_style( 'bxc-app', BXC_STATS_URL . 'assets/app/app.css', array( 'bxc-design-system' ), $v );
		wp_register_style( 'bxc-mod-stats', BXC_STATS_URL . 'assets/stats.css', array( 'bxc-design-system' ), $v );
		wp_register_script( 'bxc-core', BXC_STATS_URL . 'assets/app/bxc-core.js', array(), $v, true );
		wp_register_script( 'bxc-mod-stats', BXC_STATS_URL . 'assets/stats.js', array( 'bxc-core' ), $v, true );
		// La raíz del panel abre el resumen.
		wp_add_inline_script( 'bxc-mod-stats', "window.BXC&&BXC.registerView('',{title:'Estadísticas',render:function(){BXC.navigate('stats'+location.search,{replace:true});}});" );
		$boot   = self::boot_data( $route );
		$theme  = $boot['user']['theme'];
		$title  = esc_html( 'Estadísticas · ' . $boot['brand'] );
		$styles = array( 'bxc-design-system', 'bxc-app', 'bxc-mod-stats' );
		$scripts = array( 'bxc-core', 'bxc-mod-stats' );
		include BXC_STATS_DIR . 'templates/app.php';
	}

	/** @return array<string,mixed> Misma forma que los datos de arranque del Shell del Core. */
	private static function boot_data( string $route ): array {
		$user = wp_get_current_user();
		$caps = array_values( array_filter( array_keys( Module::CAPS ), static fn( $c ) => $user->has_cap( $c ) ) );
		$nav  = array(
			array(
				'id'    => 'stats',
				'label' => 'Analítica',
				'items' => array( array( 'route' => 'stats', 'label' => 'Estadísticas', 'icon' => 'activity', 'module' => Module::ID ) ),
			),
		);
		return array(
			'version'  => BXC_STATS_VERSION,
			'footer'   => 'BXC STATS v' . BXC_STATS_VERSION,
			'dashboard' => false, // Sin el dashboard de la suite: la raíz abre el resumen de estadísticas.
			'brand'    => Host::brand(),
			'base'     => '/' . trim( (string) wp_parse_url( home_url( '/' . self::slug() ), PHP_URL_PATH ), '/' ),
			'route'    => $route,
			'rest'     => esc_url_raw( rest_url( RecordsRest::NS . '/' ) ),
			'restRoot' => esc_url_raw( rest_url() ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'logout'   => wp_logout_url( self::url() ),
			'adminUrl' => current_user_can( 'edit_posts' ) ? admin_url() : '',
			'perPage'  => 25,
			'user'     => array(
				'id'     => $user->ID,
				'name'   => $user->display_name,
				'avatar' => get_avatar_url( $user->ID, array( 'size' => 64 ) ),
				'theme'  => get_user_meta( $user->ID, 'bxc_theme', true ) ?: 'system',
				'caps'   => $caps,
			),
			'modules'  => array(
				array(
					'id'           => Module::ID,
					'name'         => 'Estadísticas',
					'version'      => BXC_STATS_VERSION,
					'icon'         => 'activity',
					'route'        => 'stats',
					'group'        => 'stats',
					'capabilities' => array_keys( Module::CAPS ),
					'status'       => 'active',
				),
			),
			'nav'      => $nav,
			'icons'    => Icons::all(),
			'unread'   => 0,
		);
	}

	/* ------------------------------------------------------------------ REST mínima que espera el framework */

	public static function rest(): void {
		$ns     = RecordsRest::NS;
		$logged = static fn() => is_user_logged_in() && current_user_can( 'bxc_stats_view' ) ? true : new \WP_Error( 'bxc_forbidden', 'No tiene permisos para esta operación.', array( 'status' => 403 ) );
		// Campana de avisos: avisos del registro de actividad (sin estado leído/no leído).
		register_rest_route(
			$ns,
			'/notifications',
			array(
				'methods'             => 'GET',
				'permission_callback' => $logged,
				'callback'            => static function ( \WP_REST_Request $r ) {
					[ $page, $per ]  = RecordsRest::paging( $r );
					[ $items, $tot ] = Activity::query( 'notice', $per, ( $page - 1 ) * $per );
					$res = RecordsRest::paged( $items, $tot, $page, $per );
					$res->header( 'X-BXC-Unread', '0' );
					return $res;
				},
			)
		);
		register_rest_route(
			$ns,
			'/me/preferences',
			array(
				'methods'             => 'PUT',
				'permission_callback' => $logged,
				'callback'            => static function ( \WP_REST_Request $r ) {
					$t = (string) $r->get_param( 'theme' );
					if ( in_array( $t, array( 'system', 'light', 'dark' ), true ) ) {
						update_user_meta( get_current_user_id(), 'bxc_theme', $t );
					}
					return new \WP_REST_Response( array( 'theme' => get_user_meta( get_current_user_id(), 'bxc_theme', true ) ?: 'system' ) );
				},
			)
		);
		// Sin la suite no hay clientes ni equipo.
		foreach ( array( '/clients/lookup', '/team' ) as $path ) {
			register_rest_route( $ns, $path, array( 'methods' => 'GET', 'permission_callback' => $logged, 'callback' => static fn() => new \WP_REST_Response( array() ) ) );
		}
		register_rest_route(
			$ns,
			'/stats/activity',
			array(
				'methods'             => 'GET',
				'permission_callback' => Host::rest_permission( 'bxc_stats_edit' ),
				'args'                => RecordsRest::page_args() + array( 'kind' => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ) ),
				'callback'            => static function ( \WP_REST_Request $r ) {
					[ $page, $per ]  = RecordsRest::paging( $r );
					[ $items, $tot ] = Activity::query( (string) $r->get_param( 'kind' ), $per, ( $page - 1 ) * $per );
					return RecordsRest::paged( $items, $tot, $page, $per );
				},
			)
		);
	}

	/* ------------------------------------------------------------------ Escritorio */

	public static function menu(): void {
		add_menu_page( 'Estadísticas', 'Estadísticas', 'bxc_stats_view', 'bxc-stats', array( self::class, 'menu_page' ), 'dashicons-chart-area', 3 );
	}

	/** La entrada de menú abre el panel (pantalla completa, fuera del escritorio). */
	public static function menu_page(): void {
		$url = self::url();
		printf(
			'<div class="wrap"><h1>Estadísticas</h1><p>%s</p><p><a class="button button-primary button-hero" href="%s">%s</a></p><script>location.href=%s;</script></div>',
			esc_html( 'El panel de estadísticas se abre en su propia pantalla.' ),
			esc_url( $url ),
			esc_html( 'Abrir estadísticas' ),
			wp_json_encode( $url )
		);
	}

	public static function notices(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			printf( '<div class="notice notice-warning"><p><strong>BXC STATS:</strong> %s <a href="%s">%s</a></p></div>', esc_html( 'el panel necesita enlaces permanentes distintos de «Simple». La medición funciona igualmente.' ), esc_url( admin_url( 'options-permalink.php' ) ), esc_html( 'Ajustes → Enlaces permanentes' ) );
		}
		$cv = Host::core_version();
		if ( '' !== $cv && version_compare( $cv, BXC_STATS_REQUIRES_CORE, '<' ) ) {
			printf( '<div class="notice notice-info"><p><strong>BXC STATS:</strong> %s</p></div>', esc_html( sprintf( 'BXC Agency Core %s es anterior a %s: STATS funciona en modo independiente. Actualice el Core para integrarlo en la suite.', $cv, BXC_STATS_REQUIRES_CORE ) ) );
		}
	}
}
