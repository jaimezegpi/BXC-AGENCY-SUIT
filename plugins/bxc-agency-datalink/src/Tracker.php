<?php
namespace BXC\DataLink;

defined( 'ABSPATH' ) || exit;

/**
 * Medición propia y ligera, sin cookies ni datos personales.
 * - Página vista: cada carga válida (deduplicada si se repite la misma página en la misma sesión en < 10 s).
 * - Sesión: identificador aleatorio en sessionStorage (pestaña), anonimizado con hash diario.
 * - Visitante: hash diario de IP + navegador con una sal del sitio que cambia cada día (no permite seguimiento entre días).
 * - Exclusión de bots (agente de usuario, navegadores automatizados, sin JavaScript) y de usuarios conectados.
 */
final class Tracker {
	public const BOTS = '/bot|crawl|spider|slurp|mediapartners|facebookexternalhit|embedly|quora link|outbrain|pinterest\/|vkshare|w3c_validator|whatsapp|telegram|skype|preview|monitor|uptime|pingdom|statuscake|headless|phantom|puppeteer|playwright|selenium|lighthouse|pagespeed|gtmetrix|curl|wget|python|httpclient|okhttp|java\/|go-http|axios|node-fetch|bxc-agency/i';

	public static function enqueue(): void {
		$traffic = Settings::get( 'traffic' ) && ! is_404();
		if ( ( ! $traffic && ! Settings::get( 'forms' ) ) || is_admin() || is_feed() || is_preview() || is_customize_preview() || is_robots() ) {
			return;
		}
		if ( Settings::get( 'exclude_logged_in' ) && is_user_logged_in() ) {
			return;
		}
		wp_enqueue_script( 'bxc-datalink', BXC_DATALINK_URL . 'assets/beacon.js', array(), BXC_DATALINK_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
		wp_localize_script(
			'bxc-datalink',
			'BXC_DL',
			array(
				'endpoint' => esc_url_raw( rest_url( 'bxc-datalink/v1/collect' ) ),
				'dnt'      => (bool) Settings::get( 'respect_dnt' ),
				'traffic'  => $traffic,
				'forms'    => (bool) Settings::get( 'forms' ),
			)
		);
	}

	public static function is_bot( string $ua ): bool {
		return '' === trim( $ua ) || strlen( $ua ) < 20 || (bool) preg_match( self::BOTS, $ua );
	}

	private static function h( string ...$parts ): string {
		return sha1( wp_salt( 'nonce' ) . '|' . Keys::site_id() . '|' . implode( '|', $parts ) );
	}

	/** Marca una huella; devuelve true si es nueva. */
	private static function first( string $hash, string $day ): bool {
		global $wpdb;
		return 1 === (int) $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . Installer::t( 'seen' ) . ' (hash, day) VALUES (%s, %s)', $hash, $day ) ); // phpcs:ignore
	}

	public static function clean_path( string $url ): string {
		$p    = wp_parse_url( $url );
		$path = '/' . ltrim( (string) ( $p['path'] ?? '/' ), '/' );
		$path = preg_replace( '#/+#', '/', $path );
		// Solo la ruta: los parámetros (que pueden contener datos personales) no se guardan.
		return mb_substr( sanitize_text_field( rawurldecode( $path ) ), 0, 190 ) ?: '/';
	}

	public static function host( string $url ): string {
		$h = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return mb_substr( preg_replace( '/^www\./', '', $h ), 0, 190 );
	}

	/**
	 * Registra una página vista. @param array $in {url, ref, title, sid, utm:{...}}
	 * @return string Resultado (para pruebas): recorded|duplicate|bot|ignored|invalid|rate_limited
	 */
	public static function record( array $in, string $ua, string $ip ): string {
		global $wpdb;
		if ( ! Settings::get( 'traffic' ) ) {
			return 'ignored';
		}
		if ( self::is_bot( $ua ) || ! empty( $in['wd'] ) ) {
			return 'bot';
		}
		if ( ! Auth::hit( 'collect|' . $ip, 120 ) ) {
			return 'rate_limited';
		}
		$url  = (string) ( $in['url'] ?? '' );
		$home = self::host( home_url() );
		if ( '' === $url || self::host( $url ) !== $home ) {
			return 'invalid';
		}
		$sid = preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $in['sid'] ?? '' ) );
		if ( strlen( $sid ) < 16 ) {
			return 'invalid';
		}
		$day   = current_time( 'Y-m-d' );
		$path  = self::clean_path( $url );
		$title = mb_substr( sanitize_text_field( (string) ( $in['title'] ?? '' ) ), 0, 200 );
		$sess  = self::h( 's', $sid, $day );
		// Misma página en la misma sesión en < 10 s: recarga o doble disparo.
		if ( ! self::first( self::h( 'pv', $sess, $path, (string) floor( time() / 10 ) ), $day ) ) {
			return 'duplicate';
		}
		$new_visitor = self::first( self::h( 'v', $ip, $ua, $day ), $day );
		$new_session = self::first( $sess, $day );
		$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . Installer::t( 'daily' ) . ' (day, pageviews, visitors, sessions) VALUES (%s, 1, %d, %d) ON DUPLICATE KEY UPDATE pageviews = pageviews + 1, visitors = visitors + VALUES(visitors), sessions = sessions + VALUES(sessions)', $day, $new_visitor ? 1 : 0, $new_session ? 1 : 0 ) ); // phpcs:ignore
		$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . Installer::t( 'pages' ) . ' (day, path, title, views) VALUES (%s, %s, %s, 1) ON DUPLICATE KEY UPDATE views = views + 1, title = IF(VALUES(title) <> \'\', VALUES(title), title)', $day, $path, $title ) ); // phpcs:ignore
		if ( $new_session ) {
			$ref = self::host( (string) ( $in['ref'] ?? '' ) );
			$ref = '' === $ref || $ref === $home ? '(directo)' : $ref;
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . Installer::t( 'referrers' ) . ' (day, host, sessions) VALUES (%s, %s, 1) ON DUPLICATE KEY UPDATE sessions = sessions + 1', $day, $ref ) ); // phpcs:ignore
			$utm = self::utm( (array) ( $in['utm'] ?? array() ) );
			if ( $utm['utm_source'] || $utm['utm_campaign'] ) {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . Installer::t( 'campaigns' ) . ' (day, ckey, source, medium, campaign, sessions) VALUES (%s, %s, %s, %s, %s, 1) ON DUPLICATE KEY UPDATE sessions = sessions + 1', $day, md5( $utm['utm_source'] . '|' . $utm['utm_medium'] . '|' . $utm['utm_campaign'] ), $utm['utm_source'], $utm['utm_medium'], $utm['utm_campaign'] ) ); // phpcs:ignore
			}
		}
		return 'recorded';
	}

	/** @return array<string,string> */
	public static function utm( array $in ): array {
		$out = array();
		foreach ( array( 'utm_source' => 100, 'utm_medium' => 100, 'utm_campaign' => 150, 'utm_term' => 100, 'utm_content' => 100 ) as $k => $max ) {
			$out[ $k ] = mb_substr( strtolower( sanitize_text_field( (string) ( $in[ $k ] ?? '' ) ) ), 0, $max );
		}
		return $out;
	}

	/** Endpoint público de recolección: responde siempre 204 (no revela si se registró). */
	public static function collect( \WP_REST_Request $r ): \WP_REST_Response {
		$body = json_decode( (string) $r->get_body(), true );
		if ( ! is_array( $body ) ) {
			$body = $r->get_params();
		}
		if ( strlen( (string) $r->get_body() ) <= 4096 ) {
			self::record( $body, (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ), Auth::client_ip() ); // phpcs:ignore
		}
		$res = new \WP_REST_Response( null, 204 );
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}
}
