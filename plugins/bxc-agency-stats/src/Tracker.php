<?php
namespace BXC\Stats;

use BXC\Core\Security\Crypto;
use BXC\Core\Security\RateLimiter;

defined( 'ABSPATH' ) || exit;

/**
 * Medición en el navegador: script ligero (sin dependencias, defer) + endpoint público de recolección.
 * Privacidad por defecto: sin cookies, identificador de sesión por pestaña, visitante como hash diario rotativo,
 * sin IP ni agente de usuario guardados, solo la ruta de la URL. Respeta DNT/GPC y el consentimiento configurado.
 */
final class Tracker {
	public const NS        = 'bxc-stats/v1';
	public const MAX_BODY  = 8192;
	private const CFG_OPT  = 'bxc_stats_js_config';

	public static function boot(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ), 5 );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	public static function routes(): void {
		register_rest_route(
			self::NS,
			'/collect',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'collect' ),
				'permission_callback' => '__return_true', // Público por diseño: responde siempre 204, sin datos.
			)
		);
	}

	public static function flush_config(): void {
		delete_option( self::CFG_OPT );
		Events::reset();
		Settings::reset();
	}

	/** Configuración del script (cacheada en una opción; se regenera al cambiar ajustes o eventos). */
	public static function config(): array {
		$c = get_option( self::CFG_OPT );
		if ( ! is_array( $c ) || ( $c['v'] ?? '' ) !== BXC_STATS_VERSION ) {
			$s = Settings::all();
			$c = array(
				'v'        => BXC_STATS_VERSION,
				'identity' => $s['identity'],
				'consent'  => $s['consent'],
				'dnt'      => (bool) $s['respect_dnt'],
				'timeout'  => (int) $s['session_timeout'],
				'auto'     => array_keys( array_filter( $s['auto'] ) ),
				'dl'       => Settings::csv( 'download_ext' ),
				'fill'     => (bool) $s['fill_utm_fields'],
				'events'   => Events::js_config(),
				'hosts'    => Settings::lines( 'allowed_hosts' ),
			);
			update_option( self::CFG_OPT, $c, false );
		}
		return $c;
	}

	public static function excluded_request(): bool {
		if ( ! Settings::get( 'tracking' ) || is_admin() || is_feed() || is_preview() || is_customize_preview() || is_robots() || is_trackback() || wp_doing_ajax() ) {
			return true;
		}
		if ( Settings::get( 'exclude_logged_in' ) && is_user_logged_in() ) {
			return true;
		}
		$path = Classify::path( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ) ); // phpcs:ignore
		return self::path_excluded( $path ) || self::ip_excluded( Crypto::client_ip() );
	}

	public static function path_excluded( string $path ): bool {
		foreach ( Settings::lines( 'exclude_paths' ) as $p ) {
			if ( '' !== $p && 0 === strpos( $path, $p ) ) {
				return true;
			}
		}
		return false;
	}

	/** Lista de IP o prefijos (192.168.1., 10.0.) y rangos CIDR IPv4. */
	public static function ip_excluded( string $ip ): bool {
		if ( '' === $ip ) {
			return false;
		}
		foreach ( Settings::lines( 'exclude_ips' ) as $rule ) {
			if ( str_contains( $rule, '/' ) && filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
				[ $net, $bits ] = explode( '/', $rule, 2 );
				$bits           = (int) $bits;
				if ( filter_var( $net, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) && $bits >= 0 && $bits <= 32 ) {
					$mask = 0 === $bits ? 0 : ( ~0 << ( 32 - $bits ) ) & 0xFFFFFFFF;
					if ( ( ip2long( $ip ) & $mask ) === ( ip2long( $net ) & $mask ) ) {
						return true;
					}
				}
			} elseif ( $rule === $ip || ( str_ends_with( $rule, '.' ) || str_ends_with( $rule, ':' ) ) && 0 === strpos( $ip, $rule ) ) {
				return true;
			}
		}
		return false;
	}

	public static function enqueue(): void {
		if ( self::excluded_request() ) {
			return;
		}
		wp_enqueue_script( 'bxc-stats', BXC_STATS_URL . 'assets/tracker.js', array(), BXC_STATS_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
		$page = array(
			'pid' => is_singular() ? (int) get_queried_object_id() : 0,
		);
		if ( is_search() && Settings::auto( 'search' ) ) {
			$page['search'] = mb_substr( (string) get_search_query( false ), 0, 100 );
		}
		if ( is_404() && Settings::auto( 'not_found' ) ) {
			$page['nf'] = 1;
		}
		wp_localize_script( 'bxc-stats', 'BXC_STATS', array( 'endpoint' => esc_url_raw( rest_url( self::NS . '/collect' ) ), 'page' => $page ) + self::config() );
	}

	/** Endpoint público: siempre 204 (no revela si se registró ni por qué se descartó). */
	public static function collect( \WP_REST_Request $r ): \WP_REST_Response {
		$raw = (string) $r->get_body();
		if ( strlen( $raw ) <= self::MAX_BODY ) {
			$body = json_decode( $raw, true );
			if ( is_array( $body ) ) {
				try {
					self::accept( $body, (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ), Crypto::client_ip() ); // phpcs:ignore
				} catch ( \Throwable $e ) {
					\BXC\Core\Audit\ErrorLog::write( 'error', Module::ID, 'Recolección: ' . $e->getMessage() );
				}
			}
		}
		$res = new \WP_REST_Response( null, 204 );
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	/**
	 * Valida y despacha un envío del navegador.
	 * @return string Resultado (pruebas): recorded|duplicate|bot|ignored|invalid|excluded|rate_limited
	 */
	public static function accept( array $in, string $ua, string $ip ): string {
		if ( ! Settings::get( 'tracking' ) ) {
			return 'ignored';
		}
		if ( Classify::is_bot( $ua ) || ! empty( $in['wd'] ) ) {
			return 'bot';
		}
		if ( self::ip_excluded( $ip ) ) {
			return 'excluded';
		}
		if ( Settings::get( 'exclude_logged_in' ) && is_user_logged_in() ) {
			return 'excluded';
		}
		if ( ! RateLimiter::hit( 'statsc:' . md5( $ip ), (int) apply_filters( 'bxc_stats_collect_limit', 240 ) ) ) {
			return 'rate_limited';
		}
		$url = (string) ( $in['url'] ?? '' );
		if ( '' === $url || ! self::host_allowed( Classify::host( $url ) ) ) {
			return 'invalid';
		}
		$sid = preg_replace( '/[^a-f0-9]/', '', strtolower( (string) ( $in['sid'] ?? '' ) ) );
		if ( strlen( $sid ) < 16 ) {
			return 'invalid';
		}
		$ctx = array(
			'sid'  => $sid,
			'vid'  => preg_replace( '/[^a-f0-9]/', '', strtolower( (string) ( $in['vid'] ?? '' ) ) ),
			'nv'   => ! empty( $in['nv'] ),
			'pv'   => substr( preg_replace( '/[^a-z0-9]/', '', strtolower( (string) ( $in['pv'] ?? '' ) ) ), 0, 16 ),
			'url'  => $url,
			'path' => Classify::path( $url ),
			'ua'   => $ua,
			'ip'   => $ip,
		);
		if ( self::path_excluded( $ctx['path'] ) ) {
			return 'excluded';
		}
		switch ( (string) ( $in['t'] ?? 'pv' ) ) {
			case 'pv':
				return Ingest::pageview( $ctx, $in );
			case 'ev':
				return Ingest::event( $ctx, (array) ( $in['ev'] ?? array() ) );
			case 'eng':
				return Ingest::engagement( $ctx, (int) ( $in['ms'] ?? 0 ) );
		}
		return 'invalid';
	}

	public static function host_allowed( string $host ): bool {
		if ( '' === $host ) {
			return false;
		}
		$allowed = array_merge( array( Classify::host( home_url() ), Classify::host( site_url() ) ), array_map( static fn( $h ) => Classify::host( 'https://' . preg_replace( '#^https?://#', '', $h ) ), Settings::lines( 'allowed_hosts' ) ) );
		return in_array( $host, array_filter( $allowed ), true );
	}
}
