<?php
namespace BXC\Core\Url;

defined( 'ABSPATH' ) || exit;

/**
 * Cliente HTTP saliente protegido contra SSRF (servicio `http`). Para módulos que consultan URLs
 * indicadas por usuarios (TIMEUP, DATA-VIEWER…):
 * - solo http/https y puertos 80, 443, 8080, 8443;
 * - el host debe resolver únicamente a IPs públicas; la conexión se fija a la IP validada (sin DNS rebinding);
 * - las redirecciones se siguen manualmente y cada salto se valida de nuevo;
 * - límite de tamaño de respuesta y de tiempo.
 * Excepción explícita para redes internas: filtro `bxc_core_http_allowed_private` (lista de `host` o `host:puerto`),
 * pensado para intranets y entornos de prueba; nunca se configura desde la interfaz.
 */
final class SafeHttp {
	public const PORTS = array( 80, 443, 8080, 8443 );

	/** @return string[] */
	public static function allowed_private(): array {
		return array_map( 'strtolower', array_filter( (array) apply_filters( 'bxc_core_http_allowed_private', array() ), 'is_string' ) );
	}

	private static function is_allowed_private( string $host, int $port ): bool {
		$list = self::allowed_private();
		return in_array( $host, $list, true ) || in_array( $host . ':' . $port, $list, true );
	}

	/**
	 * Valida y resuelve el destino.
	 * @return array{scheme:string,host:string,port:int,ips:string[],private:bool}|\WP_Error
	 */
	public static function target( string $url ): array|\WP_Error {
		$p = wp_parse_url( $url );
		if ( ! $p || empty( $p['host'] ) || ! in_array( strtolower( $p['scheme'] ?? '' ), array( 'http', 'https' ), true ) ) {
			return new \WP_Error( 'bxc_http_url', 'URL no válida: solo se admiten http y https.' );
		}
		if ( isset( $p['user'] ) || isset( $p['pass'] ) ) {
			return new \WP_Error( 'bxc_http_url', 'La URL no puede incluir credenciales.' );
		}
		$scheme = strtolower( $p['scheme'] );
		$host   = strtolower( trim( $p['host'], '[]' ) );
		$port   = (int) ( $p['port'] ?? ( 'https' === $scheme ? 443 : 80 ) );
		if ( self::is_allowed_private( $host, $port ) ) {
			$ips = filter_var( $host, FILTER_VALIDATE_IP ) ? array( $host ) : ( gethostbynamel( $host ) ?: array() );
			if ( ! $ips ) {
				return new \WP_Error( 'bxc_dns', 'El dominio no se pudo resolver (DNS).' );
			}
			return array( 'scheme' => $scheme, 'host' => $host, 'port' => $port, 'ips' => $ips, 'private' => true );
		}
		if ( ! in_array( $port, self::PORTS, true ) ) {
			return new \WP_Error( 'bxc_ssrf', 'Puerto no permitido (' . $port . ').' );
		}
		$ips = UrlEngine::resolve_public( $host );
		if ( is_wp_error( $ips ) ) {
			return $ips;
		}
		return array( 'scheme' => $scheme, 'host' => $host, 'port' => $port, 'ips' => $ips, 'private' => false );
	}

	/**
	 * @param array{method?:string,headers?:array,body?:string,timeout?:int,max_redirects?:int,max_bytes?:int,user_agent?:string,sslverify?:bool} $o
	 * @return array{ok:bool,status:int,headers:array<string,string>,body:string,final_url:string,hops:array,ip:string,duration_ms:int,error:string,error_code:string,truncated:bool}
	 */
	public static function request( string $url, array $o = array() ): array {
		$method   = strtoupper( (string) ( $o['method'] ?? 'GET' ) );
		$max_red  = max( 0, min( 10, (int) ( $o['max_redirects'] ?? 5 ) ) );
		$timeout  = max( 1, min( 30, (int) ( $o['timeout'] ?? 10 ) ) );
		$max_b    = max( 1024, min( 10 * MB_IN_BYTES, (int) ( $o['max_bytes'] ?? 2 * MB_IN_BYTES ) ) );
		$start    = microtime( true );
		$hops     = array();
		$current  = $url;
		$out      = array( 'ok' => false, 'status' => 0, 'headers' => array(), 'body' => '', 'final_url' => $url, 'hops' => array(), 'ip' => '', 'duration_ms' => 0, 'error' => '', 'error_code' => '', 'truncated' => false );
		for ( $i = 0; $i <= $max_red; $i++ ) {
			$t = self::target( $current );
			if ( is_wp_error( $t ) ) {
				$out['error']      = $t->get_error_message();
				$out['error_code'] = $t->get_error_code();
				break;
			}
			$ip  = $t['ips'][0];
			$pin = static function ( $handle ) use ( $t, $ip ) {
				if ( defined( 'CURLOPT_RESOLVE' ) ) {
					curl_setopt( $handle, CURLOPT_RESOLVE, array( sprintf( '%s:%d:%s', $t['host'], $t['port'], str_contains( $ip, ':' ) ? '[' . $ip . ']' : $ip ) ) ); // phpcs:ignore
				}
				curl_setopt( $handle, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS ); // phpcs:ignore
			};
			add_action( 'http_api_curl', $pin, 99 );
			$args = array(
				'method'              => $method,
				'timeout'             => $timeout,
				'redirection'         => 0,
				'user-agent'          => (string) ( $o['user_agent'] ?? 'BXC-Agency/1.0 (+WordPress)' ),
				'sslverify'           => $o['sslverify'] ?? true,
				'headers'             => (array) ( $o['headers'] ?? array() ),
				'limit_response_size' => $max_b,
				'decompress'          => true,
			);
			if ( isset( $o['body'] ) && 'GET' !== $method && 'HEAD' !== $method ) {
				$args['body'] = (string) $o['body'];
			}
			$res = wp_remote_request( $current, $args );
			remove_action( 'http_api_curl', $pin, 99 );
			if ( is_wp_error( $res ) ) {
				$out['error']      = $res->get_error_message();
				$out['error_code'] = 'bxc_http_connect';
				$hops[]            = array( 'url' => $current, 'status' => 0, 'ip' => $ip );
				break;
			}
			$code    = (int) wp_remote_retrieve_response_code( $res );
			$headers = array();
			foreach ( wp_remote_retrieve_headers( $res ) as $k => $v ) {
				$headers[ strtolower( (string) $k ) ] = is_array( $v ) ? implode( ', ', $v ) : (string) $v;
			}
			$hop = array( 'url' => $current, 'status' => $code, 'ip' => $ip );
			if ( $code >= 300 && $code < 400 && ! empty( $headers['location'] ) ) {
				$hop['location'] = \WP_Http::make_absolute_url( $headers['location'], $current );
				$hops[]          = $hop;
				if ( $i === $max_red ) {
					$out['error']      = 'Demasiadas redirecciones.';
					$out['error_code'] = 'bxc_http_redirects';
					$out['status']     = $code;
					$out['headers']    = $headers;
					break;
				}
				$current = $hop['location'];
				continue;
			}
			$hops[]            = $hop;
			$body              = (string) wp_remote_retrieve_body( $res );
			$out['ok']         = true;
			$out['status']     = $code;
			$out['headers']    = $headers;
			$out['body']       = $body;
			$out['ip']         = $ip;
			$out['truncated']  = strlen( $body ) >= $max_b;
			break;
		}
		$out['hops']        = $hops;
		$out['final_url']   = $hops ? end( $hops )['url'] : $url;
		$out['duration_ms'] = (int) round( ( microtime( true ) - $start ) * 1000 );
		return $out;
	}
}
