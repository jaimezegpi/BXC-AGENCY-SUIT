<?php
namespace BXC\Stats;

use BXC\Core\Security\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Escritura de páginas vistas, eventos y tiempo de interacción. Todas las consultas preparadas.
 * Identificadores: siempre hash con la sal del sitio (nunca se guarda el identificador del navegador, la IP ni el UA).
 */
final class Ingest {
	public const AUTO_KEYS = array(
		'outbound_click' => 'outbound',
		'file_download'  => 'downloads',
		'contact_click'  => 'contact',
		'scroll_depth'   => 'scroll',
		'form_submit'    => 'forms',
		'search'         => 'search',
		'not_found'      => 'not_found',
	);
	public const CLICK_IDS = array( 'gclid', 'gbraid', 'wbraid', 'msclkid', 'fbclid', 'ttclid', 'li_fat', 'twclid' );
	private const MAX_ENGAGED = 1800000;

	public static function h( string ...$parts ): string {
		return md5( Settings::salt() . '|' . implode( '|', $parts ) );
	}

	public static function now(): string {
		return current_time( 'mysql', true );
	}

	public static function today(): string {
		return current_time( 'Y-m-d' );
	}

	public static function session_hash( string $sid ): string {
		return self::h( 's', $sid );
	}

	public static function fingerprint( string $ip, string $ua, ?string $day = null ): string {
		return self::h( 'f', $day ?? self::today(), $ip, $ua );
	}

	private static function visitor( array $ctx ): string {
		if ( 'first_party' === Settings::get( 'identity' ) && strlen( (string) $ctx['vid'] ) >= 16 ) {
			return self::h( 'v', $ctx['vid'] );
		}
		return self::h( 'd', self::today(), $ctx['ip'], $ctx['ua'] );
	}

	/** @return array<string,string> */
	public static function utm( array $in ): array {
		$out = array();
		foreach ( array( 'utm_source' => 100, 'utm_medium' => 100, 'utm_campaign' => 150, 'utm_term' => 100, 'utm_content' => 100 ) as $k => $max ) {
			$out[ $k ] = mb_substr( strtolower( trim( sanitize_text_field( (string) ( $in[ $k ] ?? '' ) ) ) ), 0, $max );
		}
		return $out;
	}

	public static function pageview( array $ctx, array $in ): string {
		global $wpdb;
		$pv = $ctx['pv'] ?: substr( bin2hex( random_bytes( 8 ) ), 0, 16 );
		if ( $ctx['pv'] && $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Installer::t( 'hits' ) . ' WHERE pv = %s AND type = 1 LIMIT 1', $pv ) ) ) { // phpcs:ignore
			return 'duplicate';
		}
		$now   = self::now();
		$day   = self::today();
		$sess  = self::session_hash( $ctx['sid'] );
		$title = mb_substr( sanitize_text_field( (string) ( $in['title'] ?? '' ) ), 0, 200 );
		$home  = Classify::host( home_url() );
		$ref   = Classify::host( (string) ( $in['ref'] ?? '' ) );
		if ( $ref === $home || Tracker::host_allowed( $ref ) ) {
			$ref = '';
		}
		$utm   = self::utm( (array) ( $in['utm'] ?? array() ) );
		$cid   = in_array( $in['cid'] ?? '', self::CLICK_IDS, true ) ? (string) $in['cid'] : '';
		$agent = Classify::agent( $ctx['ua'] );
		$lang  = substr( preg_replace( '/[^a-zA-Z\-]/', '', (string) ( $in['lang'] ?? '' ) ), 0, 10 );
		$pid   = absint( $in['pid'] ?? 0 );
		$s     = Installer::t( 'sessions' );
		// Atribución solo en la primera página de la sesión; después se actualizan totales y página de salida.
		$wpdb->query( // phpcs:ignore
			$wpdb->prepare(
				"INSERT INTO $s (sid, visitor, fp, day, started_at, last_at, entry_path, exit_path, pageviews, referrer, channel, utm_source, utm_medium, utm_campaign, utm_term, utm_content, click_id, device, browser, os, country, lang, is_new, user_logged)
				VALUES (%s, %s, %s, %s, %s, %s, %s, %s, 1, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %d, %d)
				ON DUPLICATE KEY UPDATE pageviews = pageviews + 1, last_at = VALUES(last_at), exit_path = VALUES(exit_path)", // phpcs:ignore
				$sess,
				self::visitor( $ctx ),
				self::fingerprint( $ctx['ip'], $ctx['ua'] ),
				$day,
				$now,
				$now,
				$ctx['path'],
				$ctx['path'],
				$ref,
				Classify::channel( $utm, $ref, $cid ),
				$utm['utm_source'],
				$utm['utm_medium'],
				$utm['utm_campaign'],
				$utm['utm_term'],
				$utm['utm_content'],
				$cid,
				$agent['device'],
				$agent['browser'],
				$agent['os'],
				Classify::country(),
				$lang,
				'first_party' === Settings::get( 'identity' ) && $ctx['nv'] ? 1 : 0,
				is_user_logged_in() ? 1 : 0
			)
		);
		$wpdb->insert(
			Installer::t( 'hits' ),
			array(
				'created_at' => $now,
				'day'        => $day,
				'session'    => $sess,
				'visitor'    => self::visitor( $ctx ),
				'pv'         => $pv,
				'type'       => 1,
				'path'       => $ctx['path'],
				'title'      => $title,
				'post_id'    => $pid,
			)
		);
		return 'recorded';
	}

	/** Clave y definición válidas para un evento del navegador; null si no se acepta. */
	public static function definition( string $key ): ?array {
		if ( isset( self::AUTO_KEYS[ $key ] ) ) {
			return Settings::auto( self::AUTO_KEYS[ $key ] ) ? array( 'key' => $key, 'conversion' => false, 'value' => 0, 'once' => 'none', 'trigger' => 'auto' ) : null;
		}
		$defs = Events::by_key();
		return isset( $defs[ $key ] ) && 'server' !== $defs[ $key ]['trigger'] ? $defs[ $key ] : null;
	}

	/** @return array<string,string> Propiedades acotadas, sin claves sensibles. */
	public static function props( $in ): array {
		$out = array();
		if ( ! is_array( $in ) ) {
			return $out;
		}
		foreach ( array_slice( $in, 0, 10, true ) as $k => $v ) {
			$k = substr( preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $k ) ), 0, 40 );
			if ( '' === $k || ! is_scalar( $v ) || preg_match( Settings::SENSITIVE, $k ) || preg_match( '/mail|phone|tel|fono|nombre|name/', $k ) ) {
				continue;
			}
			$out[ $k ] = mb_substr( sanitize_text_field( (string) $v ), 0, 200 );
		}
		return $out;
	}

	public static function event( array $ctx, array $ev ): string {
		$key = Events::sanitize_key( (string) ( $ev['k'] ?? '' ) );
		$def = self::definition( $key );
		if ( ! $def ) {
			return 'ignored';
		}
		$sess = self::session_hash( $ctx['sid'] );
		return self::store_event( $sess, self::visitor( $ctx ), $ctx['path'], $def, $ev ) ? 'recorded' : 'duplicate';
	}

	/** @param array $ev {l: etiqueta, v: valor, p: propiedades} */
	private static function store_event( string $sess, string $visitor, string $path, array $def, array $ev ): bool {
		global $wpdb;
		$h = Installer::t( 'hits' );
		if ( 'session' === ( $def['once'] ?? 'none' ) && '' !== $sess && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $h WHERE session = %s AND type = 2 AND event_key = %s LIMIT 1", $sess, $def['key'] ) ) ) { // phpcs:ignore
			return false;
		}
		$value = isset( $ev['v'] ) && is_numeric( $ev['v'] ) ? (float) $ev['v'] : (float) ( $def['value'] ?? 0 );
		$value = max( -1e9, min( 1e9, $value ) );
		$conv  = ! empty( $def['conversion'] ) || ! empty( $ev['conv'] );
		$props = self::props( $ev['p'] ?? array() );
		$now   = self::now();
		$wpdb->insert(
			$h,
			array(
				'created_at' => $now,
				'day'        => self::today(),
				'session'    => $sess,
				'visitor'    => $visitor,
				'type'       => 2,
				'event_key'  => $def['key'],
				'path'       => $path,
				'label'      => mb_substr( sanitize_text_field( (string) ( $ev['l'] ?? '' ) ), 0, 190 ),
				'value'      => $value,
				'conversion' => $conv ? 1 : 0,
				'props'      => $props ? wp_json_encode( $props ) : null,
			)
		);
		if ( '' !== $sess ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . Installer::t( 'sessions' ) . ' SET events = events + 1, conversions = conversions + %d, value = value + %f, last_at = %s WHERE sid = %s', $conv ? 1 : 0, $conv ? $value : 0, $now, $sess ) ); // phpcs:ignore
		}
		if ( $conv ) {
			$row = '' !== $sess ? self::session_row( $sess ) : null;
			bxc_core_service( 'events' )->emit(
				'stats.conversion',
				array(
					'key'          => $def['key'],
					'name'         => Events::label( $def['key'] ),
					'value'        => $value,
					'channel'      => $row['channel'] ?? '',
					'utm_source'   => $row['utm_source'] ?? '',
					'utm_campaign' => $row['utm_campaign'] ?? '',
					'path'         => $path,
				)
			);
		}
		return true;
	}

	public static function engagement( array $ctx, int $ms ): string {
		global $wpdb;
		$ms = max( 0, min( self::MAX_ENGAGED, $ms ) );
		if ( '' === $ctx['pv'] || $ms < 500 || ! Settings::auto( 'engaged' ) ) {
			return 'ignored';
		}
		$h    = Installer::t( 'hits' );
		$sess = self::session_hash( $ctx['sid'] );
		$row  = $wpdb->get_row( $wpdb->prepare( "SELECT id, engaged_ms FROM $h WHERE pv = %s AND session = %s AND type = 1 LIMIT 1", $ctx['pv'], $sess ), ARRAY_A ); // phpcs:ignore
		if ( ! $row || $ms <= (int) $row['engaged_ms'] ) {
			return 'duplicate';
		}
		$delta = $ms - (int) $row['engaged_ms'];
		$wpdb->update( $h, array( 'engaged_ms' => $ms ), array( 'id' => (int) $row['id'] ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . Installer::t( 'sessions' ) . ' SET engaged_ms = LEAST(engaged_ms + %d, 86400000), last_at = %s WHERE sid = %s', $delta, self::now(), $sess ) ); // phpcs:ignore
		return 'recorded';
	}

	public static function session_row( string $sess ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Installer::t( 'sessions' ) . ' WHERE sid = %s', $sess ), ARRAY_A ); // phpcs:ignore
		return $r ?: null;
	}

	/**
	 * Sesión de la petición actual en el servidor (formularios, hooks): primero el campo oculto `_bxc_stats`
	 * (identificador de sesión del navegador), después la huella diaria del dispositivo dentro del tiempo de sesión.
	 */
	public static function current_session(): ?array {
		static $memo = false;
		if ( false !== $memo && ! defined( 'BXC_STATS_TESTING' ) ) {
			return $memo;
		}
		$memo = null;
		$hint = isset( $_POST['_bxc_stats'] ) ? json_decode( wp_unslash( (string) $_POST['_bxc_stats'] ), true ) : null; // phpcs:ignore
		$sid  = is_array( $hint ) ? preg_replace( '/[^a-f0-9]/', '', strtolower( (string) ( $hint['sid'] ?? '' ) ) ) : '';
		if ( strlen( $sid ) >= 16 ) {
			$memo = self::session_row( self::session_hash( $sid ) );
			if ( $memo ) {
				return $memo;
			}
		}
		global $wpdb;
		$fp    = self::fingerprint( Crypto::client_ip(), (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ); // phpcs:ignore
		$since = gmdate( 'Y-m-d H:i:s', time() - (int) Settings::get( 'session_timeout' ) * MINUTE_IN_SECONDS );
		$r     = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Installer::t( 'sessions' ) . ' WHERE fp = %s AND last_at >= %s ORDER BY last_at DESC LIMIT 1', $fp, $since ), ARRAY_A ); // phpcs:ignore
		$memo  = $r ?: null;
		return $memo;
	}

	/**
	 * Evento registrado desde el servidor (hooks de WordPress, formularios, compras).
	 * @param array{label?:string,value?:float,props?:array,conversion?:bool,path?:string} $opts
	 */
	public static function server_event( string $key, array $opts = array() ): bool {
		if ( ! Settings::get( 'tracking' ) ) {
			return false;
		}
		$ua = (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ); // phpcs:ignore
		if ( '' !== $ua && Classify::is_bot( $ua ) ) {
			return false;
		}
		$key  = Events::sanitize_key( $key );
		$defs = Events::by_key();
		$def  = $defs[ $key ] ?? ( isset( Events::RESERVED[ $key ] ) ? array( 'key' => $key, 'conversion' => in_array( $key, array( 'lead', 'purchase' ), true ), 'value' => 0, 'once' => 'none' ) : null );
		if ( ! $def ) {
			return false;
		}
		if ( isset( $opts['conversion'] ) ) {
			$def['conversion'] = (bool) $opts['conversion'];
		}
		$row  = self::current_session();
		$path = $opts['path'] ?? '';
		if ( '' === $path ) {
			$ref  = (string) wp_get_referer();
			$path = Classify::path( wp_doing_ajax() || defined( 'REST_REQUEST' ) ? ( $ref ?: '/' ) : (string) ( $_SERVER['REQUEST_URI'] ?? '/' ) ); // phpcs:ignore
		}
		return self::store_event( $row['sid'] ?? '', $row['visitor'] ?? '', $path, $def, array( 'l' => $opts['label'] ?? '', 'v' => $opts['value'] ?? null, 'p' => $opts['props'] ?? array() ) );
	}
}
