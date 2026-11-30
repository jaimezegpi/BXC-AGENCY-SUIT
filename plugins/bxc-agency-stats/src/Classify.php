<?php
namespace BXC\Stats;

defined( 'ABSPATH' ) || exit;

/**
 * Clasificación ligera sin librerías externas: bots, dispositivo, navegador, sistema y canal de adquisición.
 * El agente de usuario nunca se guarda: solo las categorías resultantes.
 */
final class Classify {
	public const BOTS = '/bot|crawl|spider|slurp|mediapartners|facebookexternalhit|embedly|quora link|outbrain|pinterest\/|vkshare|w3c_validator|whatsapp|telegram|skype|preview|monitor|uptime|pingdom|statuscake|headless|phantom|puppeteer|playwright|selenium|lighthouse|pagespeed|gtmetrix|curl|wget|python|httpclient|okhttp|java\/|go-http|axios|node-fetch|bxc-agency|semrush|ahrefs|mj12|dotbot|petal|bytespider|gptbot|claudebot|ccbot|amazonbot/i';

	public const CHANNELS = array(
		'direct'   => 'Directo',
		'organic'  => 'Búsqueda orgánica',
		'paid'     => 'Búsqueda pagada',
		'social'   => 'Redes sociales',
		'paid_social' => 'Social pagado',
		'email'    => 'Email',
		'referral' => 'Referencia',
		'display'  => 'Display',
		'affiliate'=> 'Afiliados',
		'qr'       => 'QR / Offline',
		'ai'       => 'Asistentes IA',
		'campaign' => 'Otras campañas',
	);

	private const SEARCH  = '/(^|\.)(google|bing|yahoo|duckduckgo|yandex|baidu|ecosia|ask|naver|seznam|qwant|startpage|brave)\./i';
	private const SOCIAL  = '/(^|\.)(facebook|fb|instagram|t\.co|twitter|x\.com|linkedin|lnkd|pinterest|tiktok|youtube|youtu\.be|reddit|tumblr|whatsapp|wa\.me|telegram|threads|snapchat|vk|messenger)\b/i';
	private const AI      = '/(^|\.)(chatgpt|openai|perplexity|claude|gemini|copilot|you\.com|phind)\b/i';
	private const MAILERS = '/(^|\.)(mail\.google|outlook|mail\.yahoo|webmail|mail\.)/i';

	public static function is_bot( string $ua ): bool {
		return '' === trim( $ua ) || strlen( $ua ) < 20 || (bool) preg_match( self::BOTS, $ua );
	}

	/** @return array{device:string,browser:string,os:string} */
	public static function agent( string $ua ): array {
		$device = 'desktop';
		if ( preg_match( '/iPad|Tablet|PlayBook|Silk|(Android(?!.*Mobile))/i', $ua ) ) {
			$device = 'tablet';
		} elseif ( preg_match( '/Mobi|iPhone|iPod|Android.*Mobile|Windows Phone|BlackBerry|Opera Mini/i', $ua ) ) {
			$device = 'mobile';
		}
		$browser = 'Otro';
		foreach ( array( 'Edg' => 'Edge', 'OPR' => 'Opera', 'Opera' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'YaBrowser' => 'Yandex', 'Firefox' => 'Firefox', 'FxiOS' => 'Firefox', 'CriOS' => 'Chrome', 'Chrome' => 'Chrome', 'Safari' => 'Safari', 'MSIE' => 'Internet Explorer', 'Trident' => 'Internet Explorer' ) as $needle => $name ) {
			if ( false !== stripos( $ua, $needle ) ) {
				$browser = $name;
				break;
			}
		}
		$os = 'Otro';
		foreach ( array( 'Windows' => 'Windows', 'iPhone' => 'iOS', 'iPad' => 'iPadOS', 'iPod' => 'iOS', 'Android' => 'Android', 'Mac OS X' => 'macOS', 'Macintosh' => 'macOS', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux' ) as $needle => $name ) {
			if ( false !== stripos( $ua, $needle ) ) {
				$os = $name;
				break;
			}
		}
		return array( 'device' => $device, 'browser' => $browser, 'os' => $os );
	}

	public static function host( string $url ): string {
		$h = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return mb_substr( preg_replace( '/^(www|m|l|lm)\./', '', $h ), 0, 190 );
	}

	public static function path( string $url ): string {
		$p    = wp_parse_url( $url );
		$path = '/' . ltrim( (string) ( $p['path'] ?? '/' ), '/' );
		$path = preg_replace( '#/+#', '/', $path );
		// Solo la ruta: los parámetros pueden contener datos personales y no se guardan.
		return mb_substr( sanitize_text_field( rawurldecode( $path ) ), 0, 190 ) ?: '/';
	}

	/**
	 * Canal de adquisición a partir de UTM, identificadores de clic y referente.
	 * @param array<string,string> $utm
	 */
	public static function channel( array $utm, string $ref_host, string $click_id ): string {
		$src = strtolower( $utm['utm_source'] ?? '' );
		$med = strtolower( $utm['utm_medium'] ?? '' );
		if ( '' !== $med || '' !== $src ) {
			if ( preg_match( '/^(cpc|ppc|paid|paidsearch|sem|search_ads?)$/', $med ) ) {
				return preg_match( self::SOCIAL, $src . '.' ) || preg_match( '/facebook|instagram|meta|tiktok|linkedin|twitter|x$/', $src ) ? 'paid_social' : 'paid';
			}
			if ( preg_match( '/paid[_-]?social|social[_-]?paid|^cpm$/', $med ) ) {
				return 'paid_social';
			}
			if ( preg_match( '/^(e-?mail|newsletter|mailing|emailing)$/', $med ) || preg_match( '/newsletter|mailchimp|emms|brevo|sendinblue|mailjet/', $src ) ) {
				return 'email';
			}
			if ( preg_match( '/^(social|social-network|social-media|sm|rrss)$/', $med ) ) {
				return 'social';
			}
			if ( preg_match( '/^(display|banner|cpm|programmatic)$/', $med ) ) {
				return 'display';
			}
			if ( 'affiliate' === $med ) {
				return 'affiliate';
			}
			if ( preg_match( '/^(qr|print|offline|flyer|poster|impreso)$/', $med ) || 'qr' === $src ) {
				return 'qr';
			}
			if ( 'organic' === $med ) {
				return 'organic';
			}
			if ( 'referral' === $med ) {
				return 'referral';
			}
			return 'campaign';
		}
		if ( in_array( $click_id, array( 'gclid', 'msclkid', 'gbraid', 'wbraid' ), true ) ) {
			return 'paid';
		}
		if ( in_array( $click_id, array( 'fbclid', 'ttclid', 'li_fat' ), true ) ) {
			return '' === $ref_host ? 'paid_social' : 'social';
		}
		if ( '' === $ref_host ) {
			return 'direct';
		}
		if ( preg_match( self::SEARCH, $ref_host . '.' ) ) {
			return 'organic';
		}
		if ( preg_match( self::SOCIAL, $ref_host ) ) {
			return 'social';
		}
		if ( preg_match( self::AI, $ref_host ) ) {
			return 'ai';
		}
		if ( preg_match( self::MAILERS, $ref_host ) ) {
			return 'email';
		}
		return 'referral';
	}

	/** País desde cabecera del CDN/proxy (Cloudflare, CloudFront, Fastly) o la configurada. */
	public static function country(): string {
		$h = (string) Settings::get( 'country_header' );
		foreach ( array_filter( array( $h ? 'HTTP_' . $h : '', 'HTTP_CF_IPCOUNTRY', 'HTTP_CLOUDFRONT_VIEWER_COUNTRY', 'HTTP_FASTLY_COUNTRY_CODE', 'HTTP_X_COUNTRY_CODE', 'GEOIP_COUNTRY_CODE' ) ) as $k ) {
			if ( ! empty( $_SERVER[ $k ] ) ) { // phpcs:ignore
				$c = strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) $_SERVER[ $k ] ), 0, 2 ) ); // phpcs:ignore
				return in_array( $c, array( 'XX', 'T1', 'A1', 'A2' ), true ) ? '' : $c;
			}
		}
		return (string) apply_filters( 'bxc_stats_country', '' );
	}
}
