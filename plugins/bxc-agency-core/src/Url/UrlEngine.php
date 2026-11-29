<?php
namespace BXC\Core\Url;

use BXC\Core\Contracts\UrlContract;

defined( 'ABSPATH' ) || exit;

/**
 * URL & UTM Engine: construcción, validación y comprobación de destinos (con protección SSRF).
 */
final class UrlEngine implements UrlContract {
	public const UTM_KEYS = array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' );

	/** Estados de comprobación de destino. */
	public const STATE_INVALID      = 'invalid';      // Sintaxis no válida.
	public const STATE_REACHABLE    = 'reachable';    // Respondió 2xx/3xx.
	public const STATE_ERROR        = 'error';        // DNS inexistente o respuesta 4xx/5xx.
	public const STATE_UNVERIFIABLE = 'unverifiable'; // Bloqueado por política, timeout o protección anti-bots.

	/** Presets del generador asistido de campañas. */
	public static function presets(): array {
		return array(
			array( 'label' => 'Google Ads', 'utm_source' => 'google', 'utm_medium' => 'cpc' ),
			array( 'label' => 'Meta Ads', 'utm_source' => 'facebook', 'utm_medium' => 'paid_social' ),
			array( 'label' => 'Instagram orgánico', 'utm_source' => 'instagram', 'utm_medium' => 'social' ),
			array( 'label' => 'LinkedIn', 'utm_source' => 'linkedin', 'utm_medium' => 'social' ),
			array( 'label' => 'Emailing', 'utm_source' => 'newsletter', 'utm_medium' => 'email' ),
			array( 'label' => 'Código QR', 'utm_source' => 'qr', 'utm_medium' => 'offline' ),
			array( 'label' => 'Tarjeta digital', 'utm_source' => 'qr_card', 'utm_medium' => 'referral' ),
			array( 'label' => 'WhatsApp', 'utm_source' => 'whatsapp', 'utm_medium' => 'messaging' ),
		);
	}

	public function validate( string $url ): array {
		$errors   = array();
		$warnings = array();
		$url      = trim( $url );
		if ( '' === $url ) {
			return array( 'valid' => false, 'errors' => array( 'La URL está vacía.' ), 'warnings' => array(), 'normalized' => '' );
		}
		if ( ! preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $url ) ) {
			$url        = 'https://' . $url;
			$warnings[] = 'Se agregó https:// porque la URL no tenía protocolo.';
		}
		$parts = wp_parse_url( $url );
		if ( ! $parts || empty( $parts['host'] ) ) {
			$errors[] = 'La URL no tiene un dominio válido.';
		} else {
			$scheme = strtolower( $parts['scheme'] ?? '' );
			if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
				$errors[] = 'Solo se permiten URLs http o https.';
			} elseif ( 'http' === $scheme ) {
				$warnings[] = 'La URL usa http sin cifrado.';
			}
			$host  = strtolower( trim( $parts['host'], '[]' ) );
			$ascii = function_exists( 'idn_to_ascii' ) ? ( idn_to_ascii( $host ) ?: $host ) : $host;
			if ( ! filter_var( $host, FILTER_VALIDATE_IP ) && ! preg_match( '/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?)(\.[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?)*$/i', $ascii ) ) {
				$errors[] = 'El dominio no tiene un formato válido.';
			}
			if ( ! filter_var( $host, FILTER_VALIDATE_IP ) && ! str_contains( $host, '.' ) ) {
				$warnings[] = 'El dominio no tiene extensión pública (TLD).';
			}
			if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
				$errors[] = 'La URL no debe incluir credenciales.';
			}
			if ( preg_match( '/\s/', $url ) ) {
				$errors[] = 'La URL contiene espacios.';
			}
		}
		if ( strlen( $url ) > 2000 ) {
			$warnings[] = 'La URL supera 2000 caracteres y puede fallar en algunos clientes.';
		}
		return array( 'valid' => ! $errors, 'errors' => $errors, 'warnings' => $warnings, 'normalized' => $errors ? $url : esc_url_raw( $url ) );
	}

	public static function normalize_value( string $v ): string {
		$v = strtolower( remove_accents( trim( $v ) ) );
		$v = preg_replace( '/\s+/', '_', $v );
		return preg_replace( '/[^a-z0-9_\-.+]/', '', (string) $v );
	}

	public function build( string $destination, array $params ): array|\WP_Error {
		$v = $this->validate( $destination );
		if ( ! $v['valid'] ) {
			return new \WP_Error( 'bxc_url_invalid', implode( ' ', $v['errors'] ), array( 'status' => 400 ) );
		}
		$warnings  = $v['warnings'];
		$normalize = ! isset( $params['normalize'] ) || (bool) $params['normalize'];
		$url       = $v['normalized'];

		$fragment = '';
		if ( false !== ( $pos = strpos( $url, '#' ) ) ) {
			$fragment = substr( $url, $pos );
			$url      = substr( $url, 0, $pos );
		}
		$existing = array();
		$qs       = wp_parse_url( $url, PHP_URL_QUERY );
		if ( $qs ) {
			parse_str( $qs, $existing );
		}

		$add = array();
		foreach ( self::UTM_KEYS as $k ) {
			$val = isset( $params[ $k ] ) ? (string) $params[ $k ] : '';
			$val = $normalize ? self::normalize_value( $val ) : sanitize_text_field( $val );
			if ( '' !== $val ) {
				if ( isset( $existing[ $k ] ) && $existing[ $k ] !== $val ) {
					$warnings[] = sprintf( 'Se reemplazó %s existente (%s).', $k, sanitize_text_field( (string) $existing[ $k ] ) );
				}
				$add[ $k ] = $val;
			}
		}
		foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign' ) as $req ) {
			if ( empty( $add[ $req ] ) && empty( $existing[ $req ] ) ) {
				$warnings[] = sprintf( 'Falta %s: recomendado para atribución en analítica.', $req );
			}
		}
		foreach ( (array) ( $params['custom'] ?? array() ) as $row ) {
			$key = sanitize_key( (string) ( is_array( $row ) ? ( $row['key'] ?? '' ) : '' ) );
			$val = sanitize_text_field( (string) ( is_array( $row ) ? ( $row['value'] ?? '' ) : '' ) );
			if ( '' !== $key && '' !== $val ) {
				$add[ $key ] = $val;
			}
		}
		$final = add_query_arg( array_map( 'rawurlencode', $add ), $url ) . $fragment;
		if ( $fragment ) {
			$warnings[] = 'La URL tiene fragmento (#); los parámetros se colocaron antes del fragmento.';
		}
		return array( 'url' => $final, 'params' => $add, 'warnings' => array_values( array_unique( $warnings ) ) );
	}

	/**
	 * Compone la URL final para un módulo: UTM heredadas de la campaña (si se pide y CAMPAIGNS está activo),
	 * sobrescritas por las propias no vacías, más parámetros personalizados.
	 * @param array<string,string> $utm
	 * @param list<array{key:string,value:string}> $custom
	 * @return array{url:string,params:array,warnings:array,inherited:array<string,string>,effective:array<string,string>}|\WP_Error
	 */
	public function compose( string $url, array $utm, array $custom = array(), int $campaign_id = 0, bool $inherit = true ): array|\WP_Error {
		$inherited = array();
		if ( $inherit && $campaign_id && function_exists( 'bxc_core' ) && bxc_core()->modules()->is_active( 'campaigns' ) ) {
			$inherited = array_intersect_key( (array) bxc_core_service( 'campaigns.service' )->utm_defaults( $campaign_id ), array_flip( self::UTM_KEYS ) );
		}
		$own       = array_filter( array_intersect_key( $utm, array_flip( self::UTM_KEYS ) ), static fn( $v ) => '' !== trim( (string) $v ) );
		$effective = array_merge( $inherited, $own );
		$res       = $this->build( $url, $effective + array( 'custom' => $custom ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$res['inherited'] = array_diff_key( $inherited, $own );
		$res['effective'] = $effective;
		return $res;
	}

	/** Normaliza una lista de parámetros personalizados [{key,value}] (máx. 20, sin claves utm_). */
	public static function sanitize_custom( mixed $v ): array {
		$out = array();
		foreach ( array_slice( is_array( $v ) ? $v : array(), 0, 20 ) as $row ) {
			$key = sanitize_key( (string) ( $row['key'] ?? '' ) );
			$val = sanitize_text_field( (string) ( $row['value'] ?? '' ) );
			if ( '' !== $key && '' !== $val && ! str_starts_with( $key, 'utm_' ) ) {
				$out[] = array( 'key' => $key, 'value' => mb_substr( $val, 0, 200 ) );
			}
		}
		return $out;
	}

	/** Normaliza un mapa UTM (solo claves conocidas, valores normalizados). */
	public static function sanitize_utm( mixed $v ): array {
		$out = array();
		foreach ( self::UTM_KEYS as $k ) {
			$val = is_array( $v ) && isset( $v[ $k ] ) ? self::normalize_value( (string) $v[ $k ] ) : '';
			if ( '' !== $val ) {
				$out[ $k ] = $val;
			}
		}
		return $out;
	}

	/** ¿La IP es pública (no privada, reservada, loopback, link-local, CGNAT)? */
	public static function is_public_ip( string $ip ): bool {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return false;
		}
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$long = ip2long( $ip );
			// 100.64.0.0/10 (CGNAT) y 0.0.0.0/8.
			if ( ( $long & 0xFFC00000 ) === ( ip2long( '100.64.0.0' ) & 0xFFC00000 ) || ( $long >> 24 ) === 0 ) {
				return false;
			}
		} else {
			$lower = strtolower( $ip );
			if ( str_starts_with( $lower, 'fc' ) || str_starts_with( $lower, 'fd' ) || str_starts_with( $lower, 'fe80' ) || '::1' === $lower || str_starts_with( $lower, '::ffff:' ) ) {
				return false;
			}
		}
		return true;
	}

	/** @return string[]|\WP_Error IPs resueltas, todas públicas. */
	public static function resolve_public( string $host ): array|\WP_Error {
		$host = strtolower( trim( $host, '[]' ) );
		if ( in_array( $host, array( 'localhost', 'localhost.localdomain' ), true ) || str_ends_with( $host, '.localhost' ) || str_ends_with( $host, '.local' ) || str_ends_with( $host, '.internal' ) ) {
			return new \WP_Error( 'bxc_ssrf', 'Destino interno bloqueado por seguridad.' );
		}
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			$ips = array( $host );
		} else {
			$ips = array();
			$records = @dns_get_record( $host, DNS_A | DNS_AAAA ); // phpcs:ignore
			foreach ( (array) $records as $r ) {
				if ( ! empty( $r['ip'] ) ) {
					$ips[] = $r['ip'];
				} elseif ( ! empty( $r['ipv6'] ) ) {
					$ips[] = $r['ipv6'];
				}
			}
			if ( ! $ips ) {
				$fallback = gethostbynamel( $host );
				$ips      = $fallback ?: array();
			}
			if ( ! $ips ) {
				return new \WP_Error( 'bxc_dns', 'El dominio no se pudo resolver (DNS).' );
			}
		}
		foreach ( $ips as $ip ) {
			if ( ! self::is_public_ip( $ip ) ) {
				return new \WP_Error( 'bxc_ssrf', 'El destino resuelve a una dirección privada o reservada y fue bloqueado.' );
			}
		}
		return array_values( array_unique( $ips ) );
	}

	/**
	 * Comprueba conectividad del destino siguiendo hasta 5 redirecciones validadas una a una.
	 * Una respuesta correcta indica solo que el servidor responde; no garantiza el funcionamiento comercial.
	 */
	public function check( string $url ): array {
		$v = $this->validate( $url );
		if ( ! $v['valid'] ) {
			return array( 'state' => self::STATE_INVALID, 'message' => implode( ' ', $v['errors'] ), 'hops' => array() );
		}
		$current = $v['normalized'];
		$hops    = array();
		$start   = microtime( true );
		for ( $i = 0; $i <= 5; $i++ ) {
			$parts = wp_parse_url( $current );
			$port  = (int) ( $parts['port'] ?? ( 'https' === ( $parts['scheme'] ?? '' ) ? 443 : 80 ) );
			if ( ! in_array( $port, array( 80, 443, 8080, 8443 ), true ) ) {
				return $this->result( self::STATE_UNVERIFIABLE, 'Puerto no permitido para comprobación.', $hops, $start );
			}
			if ( ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true ) ) {
				return $this->result( self::STATE_UNVERIFIABLE, 'Redirección a protocolo no permitido.', $hops, $start );
			}
			$ips = self::resolve_public( trim( (string) $parts['host'], '[]' ) );
			if ( is_wp_error( $ips ) ) {
				$state = 'bxc_dns' === $ips->get_error_code() ? self::STATE_ERROR : self::STATE_UNVERIFIABLE;
				return $this->result( $state, $ips->get_error_message(), $hops, $start );
			}
			$response = $this->pinned_request( $current, (string) $parts['host'], $port, $ips[0] );
			if ( is_wp_error( $response ) ) {
				$msg = $response->get_error_message();
				return $this->result( self::STATE_UNVERIFIABLE, 'Sin respuesta verificable: ' . $msg, $hops, $start );
			}
			$code   = (int) wp_remote_retrieve_response_code( $response );
			$hops[] = array( 'url' => $current, 'status' => $code, 'ip' => $ips[0] );
			if ( $code >= 300 && $code < 400 ) {
				$location = (string) wp_remote_retrieve_header( $response, 'location' );
				if ( '' === $location ) {
					return $this->result( self::STATE_ERROR, 'Redirección sin destino.', $hops, $start );
				}
				$current = \WP_Http::make_absolute_url( $location, $current );
				continue;
			}
			if ( $code >= 200 && $code < 300 ) {
				return $this->result( self::STATE_REACHABLE, sprintf( 'El destino responde (HTTP %d). No garantiza el funcionamiento comercial de la página.', $code ), $hops, $start );
			}
			if ( in_array( $code, array( 401, 403, 405, 429 ), true ) ) {
				return $this->result( self::STATE_UNVERIFIABLE, sprintf( 'HTTP %d: el servidor restringe solicitudes automáticas; verifique manualmente.', $code ), $hops, $start );
			}
			return $this->result( self::STATE_ERROR, sprintf( 'El destino respondió con error HTTP %d.', $code ), $hops, $start );
		}
		return $this->result( self::STATE_ERROR, 'Demasiadas redirecciones.', $hops, $start );
	}

	/** Petición fijando la IP validada (evita DNS rebinding entre validación y conexión). */
	private function pinned_request( string $url, string $host, int $port, string $ip ): array|\WP_Error {
		$pin = static function ( $handle ) use ( $host, $port, $ip ) {
			if ( defined( 'CURLOPT_RESOLVE' ) ) {
				curl_setopt( $handle, CURLOPT_RESOLVE, array( sprintf( '%s:%d:%s', $host, $port, str_contains( $ip, ':' ) ? '[' . $ip . ']' : $ip ) ) ); // phpcs:ignore
			}
			curl_setopt( $handle, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS ); // phpcs:ignore
		};
		add_action( 'http_api_curl', $pin, 99 );
		$args = array(
			'timeout'     => 8,
			'redirection' => 0,
			'user-agent'  => 'BXC-Agency-LinkCheck/1.0 (+WordPress)',
			'sslverify'   => true,
			'headers'     => array( 'Accept' => 'text/html,*/*;q=0.8' ),
		);
		$response = wp_remote_head( $url, $args );
		if ( ! is_wp_error( $response ) && in_array( (int) wp_remote_retrieve_response_code( $response ), array( 405, 501 ), true ) ) {
			$args['limit_response_size'] = 65536;
			$response                    = wp_remote_get( $url, $args );
		}
		remove_action( 'http_api_curl', $pin, 99 );
		return $response;
	}

	private function result( string $state, string $message, array $hops, float $start ): array {
		return array(
			'state'       => $state,
			'message'     => $message,
			'hops'        => $hops,
			'final_url'   => $hops ? end( $hops )['url'] : '',
			'duration_ms' => (int) round( ( microtime( true ) - $start ) * 1000 ),
			'checked_at'  => gmdate( 'c' ),
		);
	}
}
