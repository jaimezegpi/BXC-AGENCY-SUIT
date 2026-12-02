<?php
namespace BXC\Stats;

use BXC\Stats\Lib\Http;
use BXC\Stats\Lib\Icons;
use BXC\Stats\Lib\RecordsRest;
use BXC\Stats\Lib\ScopedCss;

defined( 'ABSPATH' ) || exit;

/**
 * Modo independiente (sin BXC Agency Core): el panel es una página normal del escritorio de WordPress
 * (Escritorio → Estadísticas), con el menú y la barra de WordPress intactos. La interfaz es la misma que en la suite
 * (copia del framework Front-End del Core en assets/app, en modo «incrustado») y sus estilos quedan aislados dentro
 * de #bxc-stats-root, de modo que no alteran el diseño del escritorio. Rutas internas: admin.php?page=bxc-stats&r=…
 */
final class App {
	public const PAGE = 'bxc-stats';
	public const ROOT = 'bxc-stats-root';

	private static string $hook = '';

	public static function url( string $route = 'stats' ): string {
		$route = trim( $route, '/' );
		$url   = admin_url( 'admin.php?page=' . self::PAGE );
		if ( '' === $route || 'stats' === $route ) {
			return $url;
		}
		[ $path, $query ] = array_pad( explode( '?', $route, 2 ), 2, '' );
		return $url . '&r=' . str_replace( '%2F', '/', rawurlencode( $path ) ) .( '' !== $query ? '&' . $query : '' );
	}

	public static function boot(): void {
		add_action( 'rest_api_init', array( self::class, 'rest' ) );
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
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

	/** Regenera las reglas de reescritura una vez (2.1.0 tenía un panel en /bxc-stats/; su regla se retira). */
	public static function maybe_flush(): void {
		if ( get_option( 'bxc_stats_flush_rewrite' ) ) {
			delete_option( 'bxc_stats_flush_rewrite' );
			flush_rewrite_rules( false );
		}
	}

	/* ------------------------------------------------------------------ Página del escritorio */

	public static function menu(): void {
		self::$hook = (string) add_menu_page( 'Estadísticas', 'Estadísticas', 'bxc_stats_view', self::PAGE, array( self::class, 'page' ), 'dashicons-chart-area', 3 );
	}

	public static function assets( string $hook ): void {
		if ( '' === self::$hook || $hook !== self::$hook ) {
			return;
		}
		$v = BXC_STATS_VERSION;
		wp_register_style( 'bxc-stats-admin', false, array(), $v );
		wp_enqueue_style( 'bxc-stats-admin' );
		wp_add_inline_style( 'bxc-stats-admin', self::css() );
		wp_enqueue_script( 'bxc-core', BXC_STATS_URL . 'assets/app/bxc-core.js', array(), $v, true );
		wp_enqueue_script( 'bxc-mod-stats-lib', BXC_STATS_URL . 'assets/stats-ui.js', array( 'bxc-core' ), $v, true );
		wp_enqueue_script( 'bxc-mod-stats', BXC_STATS_URL . 'assets/stats.js', array( 'bxc-core', 'bxc-mod-stats-lib' ), $v, true );
	}

	/** Estilos del panel aislados en #bxc-stats-root (cacheados por versión y fecha de los archivos). */
	public static function css(): string {
		$files = array( 'assets/app/design-system.css', 'assets/app/app.css', 'assets/stats.css' );
		$sig   = BXC_STATS_VERSION;
		foreach ( $files as $f ) {
			$sig .= '|' . (int) @filemtime( BXC_STATS_DIR . $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$key    = 'bxc_stats_admin_css';
		$cached = get_transient( $key );
		if ( is_array( $cached ) && ( $cached['sig'] ?? '' ) === md5( $sig ) ) {
			return (string) $cached['css'];
		}
		$r   = '#' . self::ROOT;
		$css = self::resets( $r );
		foreach ( $files as $f ) {
			$css .= ScopedCss::scope( (string) file_get_contents( BXC_STATS_DIR . $f ), $r ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$css .= self::layout( $r );
		set_transient( $key, array( 'sig' => md5( $sig ), 'css' => $css ), WEEK_IN_SECONDS );
		return $css;
	}

	/** Neutraliza estilos globales de wp-admin sobre campos y textos dentro del panel (el sistema de diseño los redefine). */
	private static function resets( string $r ): string {
		return "{$r} :is(input,select,textarea,button){min-height:0;line-height:normal;box-shadow:none;margin:0;max-width:none;font-family:inherit;font-size:inherit}"
			. "{$r} select{background-image:none;-webkit-appearance:auto;appearance:auto;padding-right:8px}"
			. "{$r} :is(h1,h2,h3,h4){padding:0;color:inherit}"
			. "{$r} p{font-size:inherit;line-height:inherit}"
			. "{$r} code{background:none;padding:0;margin:0;font-size:inherit}";
	}

	/** Ajustes de maquetación para convivir con el escritorio (sin barra lateral propia, capas por encima de la barra de WP). */
	private static function layout( string $r ): string {
		return "{$r}{background:transparent;min-height:0;margin:12px 0 0;--bxc-z-overlay:100040;--bxc-z-modal:100050;--bxc-z-toast:100060;--bxc-z-tooltip:100070}"
			. "{$r} .bxc-app{display:block;min-height:0}"
			. "{$r} .bxc-main{padding:0 0 32px;max-width:none;margin:0}"
			. "{$r} .bxc-boot{padding:48px 0;display:flex;justify-content:center}"
			. "{$r} .bxc-toasts{bottom:24px;right:24px}"
			. "@media (max-width:782px){{$r}{margin-top:8px}{$r} .bxc-main{padding:0 0 24px}}";
	}

	public static function page(): void {
		if ( ! current_user_can( 'bxc_stats_view' ) ) {
			wp_die( esc_html( 'No tiene permisos para ver las estadísticas.' ), 403 );
		}
		$boot = self::boot_data();
		echo '<div class="wrap bxc-stats-wrap"><hr class="wp-header-end">';
		printf( '<div id="%s"><div id="bxc-app" class="bxc-app" aria-busy="true"><div class="bxc-boot"><div class="bxc-spinner" role="status" aria-label="Cargando"></div></div></div></div>', esc_attr( self::ROOT ) );
		echo '<script id="bxc-boot" type="application/json">' . wp_json_encode( $boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON codificado con escapes HEX.
		echo '<noscript><p>Las estadísticas necesitan JavaScript.</p></noscript></div>';
	}

	/** @return array<string,mixed> Misma forma que los datos de arranque del Shell del Core, en modo incrustado. */
	private static function boot_data(): array {
		$user = wp_get_current_user();
		return array(
			'version'  => BXC_STATS_VERSION,
			'footer'   => 'BXC STATS v' . BXC_STATS_VERSION,
			'embed'    => true,
			'routing'  => 'query',
			'pageUrl'  => admin_url( 'admin.php?page=' . self::PAGE ),
			'home'     => 'stats',
			'brand'    => Host::brand(),
			'base'     => '',
			'route'    => '',
			'rest'     => esc_url_raw( rest_url( RecordsRest::NS . '/' ) ),
			'restRoot' => esc_url_raw( rest_url() ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'logout'   => wp_logout_url(),
			'adminUrl' => admin_url(),
			'perPage'  => 25,
			'user'     => array(
				'id'     => $user->ID,
				'name'   => $user->display_name,
				'avatar' => '',
				'theme'  => 'light',
				'caps'   => array_values( array_filter( array_keys( Module::CAPS ), static fn( $c ) => $user->has_cap( $c ) ) ),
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
			'nav'      => array(),
			'icons'    => Icons::all(),
			'unread'   => 0,
		);
	}

	/* ------------------------------------------------------------------ REST mínima que espera el framework */

	public static function rest(): void {
		$ns     = RecordsRest::NS;
		$logged = static fn() => is_user_logged_in() && current_user_can( 'bxc_stats_view' ) ? true : new \WP_Error( 'bxc_forbidden', 'No tiene permisos para esta operación.', array( 'status' => 403 ) );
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

	public static function notices(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$cv = Host::core_version();
		if ( '' !== $cv && version_compare( $cv, BXC_STATS_REQUIRES_CORE, '<' ) ) {
			printf( '<div class="notice notice-info"><p><strong>BXC STATS:</strong> %s</p></div>', esc_html( sprintf( 'BXC Agency Core %s es anterior a %s: STATS funciona en modo independiente. Actualice el Core para integrarlo en la suite.', $cv, BXC_STATS_REQUIRES_CORE ) ) );
		}
	}
}
