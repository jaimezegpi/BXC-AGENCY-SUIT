<?php
namespace BXC\Timeup;

defined( 'ABSPATH' ) || exit;

/**
 * Análisis de contenido: normalización, huellas, comparación y patrones sospechosos.
 * Es un análisis heurístico: no es una certificación de seguridad ni un antivirus.
 */
final class Content {
	/** Patrones heurísticos (clave => [descripción, regex]). */
	public const PATTERNS = array(
		'eval_base64'   => array( 'Código ofuscado (eval + base64)', '/eval\s*\(\s*(?:atob|base64_decode|unescape)\s*\(/i' ),
		'doc_write_esc' => array( 'document.write con texto escapado', '/document\.write\s*\(\s*unescape\s*\(/i' ),
		'hidden_iframe' => array( 'Iframe oculto', '/<iframe\b[^>]*(?:width\s*=\s*["\']?0["\'\s>]|height\s*=\s*["\']?0["\'\s>]|display\s*:\s*none|visibility\s*:\s*hidden)/i' ),
		'cryptominer'   => array( 'Script de minería de criptomonedas', '/coinhive|cryptonight|coin-hive|minero\.cc|webminepool|cryptoloot|\bminer\.start\s*\(/i' ),
		'spam_keywords' => array( 'Palabras típicas de spam inyectado', '/\b(?:viagra|cialis|levitra|payday\s+loans?|replica\s+watches|casino\s+online|online\s+casino)\b/i' ),
		'js_redirect'   => array( 'Redirección por script a otro dominio', '/(?:window|document|top)\.location(?:\.href)?\s*=\s*["\']https?:\/\/(?!{HOST})[^"\']+/i' ),
		'script_ip'     => array( 'Script cargado desde una IP', '/<script\b[^>]*src\s*=\s*["\']https?:\/\/\d{1,3}(?:\.\d{1,3}){3}/i' ),
		'fromcharcode'  => array( 'Cadena construida con fromCharCode extensa', '/String\.fromCharCode\s*\((?:\s*\d+\s*,){20,}/i' ),
	);

	public static function text( string $html, string $ignore = '' ): string {
		$h = preg_replace( '#<(script|style|noscript|template|svg)\b[^>]*>.*?</\1>#is', ' ', $html );
		$h = preg_replace( '#<!--.*?-->#s', ' ', (string) $h );
		$t = html_entity_decode( wp_strip_all_tags( (string) $h ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$t = preg_replace( '/\s+/u', ' ', $t );
		if ( '' !== $ignore ) {
			$t = (string) @preg_replace( '~' . str_replace( '~', '\~', $ignore ) . '~u', '', (string) $t ); // phpcs:ignore
		}
		return trim( (string) $t );
	}

	/** HTML sin elementos que cambian en cada carga (nonces, tokens CSRF, versiones de recursos, marcas de tiempo). */
	public static function stable_html( string $html, string $ignore = '' ): string {
		$h = preg_replace( '/(nonce|_wpnonce|csrf[-_]?token|token|ver|v|timestamp|ts)(["\']?\s*[:=]\s*["\']?)[A-Za-z0-9._\-]{6,}/i', '$1$2*', $html );
		$h = preg_replace( '/\b\d{10,13}\b/', '*', (string) $h );
		$h = preg_replace( '/\s+/', ' ', (string) $h );
		if ( '' !== $ignore ) {
			$h = (string) @preg_replace( '~' . str_replace( '~', '\~', $ignore ) . '~u', '', (string) $h ); // phpcs:ignore
		}
		return trim( (string) $h );
	}

	public static function title( string $html ): string {
		return preg_match( '#<title[^>]*>(.*?)</title>#is', $html, $m ) ? mb_substr( trim( html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES, 'UTF-8' ) ), 0, 200 ) : '';
	}

	/** Dominios externos de scripts e iframes (para detectar inyecciones nuevas). @return string[] */
	public static function external_domains( string $html, string $own_host ): array {
		preg_match_all( '#<(?:script|iframe)\b[^>]*\ssrc\s*=\s*["\']((?:https?:)?//[^"\'/]+)#i', $html, $m );
		$out = array();
		foreach ( $m[1] as $src ) {
			$host = strtolower( (string) wp_parse_url( ( str_starts_with( $src, '//' ) ? 'https:' : '' ) . $src, PHP_URL_HOST ) );
			if ( $host && $host !== $own_host && ! str_ends_with( $host, '.' . $own_host ) ) {
				$out[] = $host;
			}
		}
		$out = array_values( array_unique( $out ) );
		sort( $out );
		return array_slice( $out, 0, 60 );
	}

	/** Porcentaje de cambio entre dos textos (0–100), por líneas/frases. */
	public static function change_ratio( string $a, string $b ): float {
		if ( $a === $b ) {
			return 0.0;
		}
		if ( '' === $a || '' === $b ) {
			return 100.0;
		}
		$sa = self::chunks( $a );
		$sb = self::chunks( $b );
		$ca = array_count_values( $sa );
		$cb = array_count_values( $sb );
		$common = 0;
		foreach ( $ca as $k => $n ) {
			$common += min( $n, $cb[ $k ] ?? 0 );
		}
		$total = max( count( $sa ), count( $sb ) );
		return round( 100 * ( 1 - $common / max( 1, $total ) ), 1 );
	}

	/** @return string[] */
	private static function chunks( string $t ): array {
		$parts = preg_split( '/(?<=[.!?…])\s+|\s{2,}/u', $t ) ?: array();
		$out   = array();
		foreach ( $parts as $p ) {
			// Fragmentos de ~12 palabras para que cambios pequeños pesen poco.
			$w = preg_split( '/\s+/u', trim( $p ) ) ?: array();
			foreach ( array_chunk( $w, 12 ) as $c ) {
				$out[] = implode( ' ', $c );
			}
		}
		return array_values( array_filter( $out, 'strlen' ) );
	}

	/** Fragmentos añadidos y eliminados (muestra breve para el historial). */
	public static function diff_sample( string $a, string $b, int $max = 5 ): array {
		$sa = array_unique( self::chunks( $a ) );
		$sb = array_unique( self::chunks( $b ) );
		$add = array_slice( array_values( array_diff( $sb, $sa ) ), 0, $max );
		$del = array_slice( array_values( array_diff( $sa, $sb ) ), 0, $max );
		$cut = static fn( $s ) => mb_substr( $s, 0, 160 );
		return array( 'added' => array_map( $cut, $add ), 'removed' => array_map( $cut, $del ) );
	}

	/** @return array<int,array{key:string,label:string,sample:string}> */
	public static function suspicious( string $html, string $own_host ): array {
		$found = array();
		foreach ( self::PATTERNS as $key => [ $label, $re ] ) {
			$re = str_replace( '{HOST}', preg_quote( $own_host, '/' ), $re );
			if ( preg_match( $re, $html, $m ) ) {
				$found[] = array( 'key' => $key, 'label' => $label, 'sample' => mb_substr( preg_replace( '/\s+/', ' ', $m[0] ), 0, 120 ) );
			}
		}
		return $found;
	}

	/** Cabeceras de seguridad recomendadas. @return array{present:string[],missing:string[],score:int} */
	public static function security_headers( array $headers, bool $https ): array {
		$checks = array(
			'Content-Security-Policy'   => isset( $headers['content-security-policy'] ),
			'X-Content-Type-Options'    => 'nosniff' === strtolower( trim( $headers['x-content-type-options'] ?? '' ) ),
			'X-Frame-Options'           => isset( $headers['x-frame-options'] ) || str_contains( strtolower( $headers['content-security-policy'] ?? '' ), 'frame-ancestors' ),
			'Referrer-Policy'           => isset( $headers['referrer-policy'] ),
			'Permissions-Policy'        => isset( $headers['permissions-policy'] ),
		);
		if ( $https ) {
			$checks = array( 'Strict-Transport-Security' => isset( $headers['strict-transport-security'] ) ) + $checks;
		}
		$present = array_keys( array_filter( $checks ) );
		$missing = array_keys( array_filter( $checks, static fn( $v ) => ! $v ) );
		return array( 'present' => $present, 'missing' => $missing, 'score' => (int) round( 100 * count( $present ) / count( $checks ) ) );
	}
}
