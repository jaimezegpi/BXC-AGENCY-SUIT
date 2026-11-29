<?php
namespace BXC\Timeup;

use BXC\Core\Url\SafeHttp;

defined( 'ABSPATH' ) || exit;

/**
 * Ejecuta los controles activos de un monitor y devuelve un resultado puro (sin persistir).
 * Estados por control: ok · warn · fail · skip.
 */
final class Runner {
	/**
	 * @param array $m        Registro del monitor (url, checks, config).
	 * @param array $baseline Línea base de contenido de la inspección anterior.
	 * @return array{state:string,status_code:int,response_ms:int,ssl_days:?int,results:array,failed:string[],message:string,baseline:array,changes:array}
	 */
	public static function run( array $m, array $baseline = array() ): array {
		$checks = Checks::sanitize_checks( $m['checks'] ?? array() );
		$cfg    = Checks::sanitize_config( $m['config'] ?? array() );
		$url    = (string) $m['url'];
		$p      = wp_parse_url( $url );
		$host   = strtolower( (string) ( $p['host'] ?? '' ) );
		$https  = 'https' === strtolower( (string) ( $p['scheme'] ?? '' ) );
		$res    = array();
		$set    = static function ( string $k, string $state, string $msg, array $data = array() ) use ( &$res, $checks ) {
			if ( ! empty( $checks[ $k ] ) ) {
				$res[ $k ] = array( 'state' => $state, 'message' => $msg, 'data' => $data );
			}
		};

		// 1. DNS (y protección SSRF: el destino debe resolver a IPs públicas).
		$t0     = microtime( true );
		$target = SafeHttp::target( $url );
		$dns_ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		if ( is_wp_error( $target ) ) {
			$blocked = 'bxc_ssrf' === $target->get_error_code();
			$set( 'dns', $blocked ? 'skip' : 'fail', $target->get_error_message(), array( 'ms' => $dns_ms ) );
			$set( 'connection', 'fail', $blocked ? 'Destino bloqueado por seguridad (red privada o puerto no permitido).' : 'No se pudo resolver el dominio.', array() );
			return self::finish( $res, $checks, 0, 0, null, $baseline, array() );
		}
		$set( 'dns', 'ok', sprintf( 'Resuelve a %s (%d ms).', implode( ', ', array_slice( $target['ips'], 0, 3 ) ), $dns_ms ), array( 'ips' => $target['ips'], 'ms' => $dns_ms ) );

		// 2. Petición HTTP (redirecciones validadas una a una).
		$opts = array(
			'timeout'       => $cfg['timeout'],
			'max_redirects' => $cfg['max_redirects'],
			'max_bytes'     => 2 * MB_IN_BYTES,
			'user_agent'    => 'BXC-Agency-TIMEUP/1.0 (+monitoreo de disponibilidad)',
			'headers'       => array( 'Accept' => 'text/html,application/xhtml+xml,*/*;q=0.8', 'Cache-Control' => 'no-cache' ),
		);
		$r         = SafeHttp::request( $url, $opts );
		$tls_error = '';
		// Certificado no válido: el sitio puede seguir respondiendo. Se mide la disponibilidad sin verificar
		// el certificado y el problema se reporta en el control SSL (degradación), no como caída.
		if ( ! $r['ok'] && $https && preg_match( '/SSL|TLS|certificate|cURL error (35|51|58|60)\b/i', (string) $r['error'] ) ) {
			$tls_error = (string) $r['error'];
			$retry     = SafeHttp::request( $url, $opts + array( 'sslverify' => false ) );
			if ( $retry['ok'] ) {
				$r = $retry;
			}
		}
		$ms    = $r['duration_ms'];
		$code  = $r['status'];
		$redir = 'bxc_http_redirects' === $r['error_code'];
		if ( ! $r['ok'] && ! $redir ) {
			$set( 'connection', 'fail', self::connection_message( $r['error'] ), array( 'error' => $r['error'] ) );
			$set( 'http', 'fail', 'El sitio no responde.', array() );
			foreach ( array( 'status', 'response_time', 'redirects', 'headers', 'content', 'html', 'patterns', 'unexpected' ) as $k ) {
				$set( $k, 'skip', 'Sin respuesta del servidor.', array() );
			}
		} else {
			$set( 'connection', 'ok', sprintf( 'Conexión establecida con %s.', $r['ip'] ?: $target['ips'][0] ) . ( $tls_error ? ' El certificado no es de confianza (ver control SSL).' : '' ), array( 'ip' => $r['ip'], 'tls_error' => $tls_error ) );
			$set( 'http', $code > 0 && $code < 500 ? 'ok' : 'fail', $code >= 500 ? sprintf( 'Error del servidor (HTTP %d).', $code ) : sprintf( 'Responde (HTTP %d).', $code ), array( 'code' => $code ) );
			$set( 'status', Checks::status_ok( $code, $cfg['expected_status'] ) ? 'ok' : 'fail', sprintf( 'HTTP %d (esperado %s).', $code, $cfg['expected_status'] ), array( 'code' => $code, 'expected' => $cfg['expected_status'] ) );
			$set( 'response_time', $ms <= $cfg['max_response_ms'] ? 'ok' : 'warn', sprintf( '%d ms (límite %d ms).', $ms, $cfg['max_response_ms'] ), array( 'ms' => $ms, 'limit' => $cfg['max_response_ms'] ) );
			$hops  = $r['hops'];
			$chain = array_map( static fn( $h ) => array( 'url' => $h['url'], 'status' => $h['status'] ), $hops );
			$final = $r['final_url'];
			if ( $redir ) {
				$set( 'redirects', 'fail', sprintf( 'Más de %d redirecciones.', $cfg['max_redirects'] ), array( 'chain' => $chain ) );
			} elseif ( '' !== $cfg['expected_final'] && untrailingslashit( $final ) !== untrailingslashit( $cfg['expected_final'] ) ) {
				$set( 'redirects', 'fail', 'Destino final inesperado: ' . $final, array( 'chain' => $chain, 'final' => $final ) );
			} elseif ( $https && str_starts_with( strtolower( $final ), 'http://' ) ) {
				$set( 'redirects', 'warn', 'Redirige de HTTPS a HTTP (inseguro): ' . $final, array( 'chain' => $chain, 'final' => $final ) );
			} else {
				$n = max( 0, count( $hops ) - 1 );
				$set( 'redirects', 'ok', 0 === $n ? 'Sin redirecciones.' : sprintf( '%d redirección(es) hasta %s.', $n, $final ), array( 'chain' => $chain, 'final' => $final ) );
			}
			$sh = Content::security_headers( $r['headers'], $https );
			$set( 'headers', $sh['missing'] ? 'warn' : 'ok', $sh['missing'] ? 'Faltan: ' . implode( ', ', $sh['missing'] ) . '.' : 'Cabeceras de seguridad recomendadas presentes.', $sh );
		}

		// 3. Contenido: solo con respuesta HTML correcta (2xx). Una página de error no altera la línea base.
		$changes = array();
		$body    = $r['ok'] && $r['status'] >= 200 && $r['status'] < 300 ? $r['body'] : '';
		$is_html = '' !== $body && ( str_contains( strtolower( $r['headers']['content-type'] ?? 'text/html' ), 'html' ) || preg_match( '/<html|<body/i', substr( $body, 0, 4096 ) ) );
		$new_base = $baseline;
		if ( '' !== $body && $is_html ) {
			$text  = Content::text( $body, $cfg['ignore_pattern'] );
			$html  = Content::stable_html( $body, $cfg['ignore_pattern'] );
			$title = Content::title( $body );
			$doms  = Content::external_domains( $body, $host );
			$old_text = isset( $baseline['text'] ) ? (string) gzinflate( (string) base64_decode( (string) $baseline['text'] ) ) : null;
			$first    = null === $old_text || ! isset( $baseline['text_hash'] );

			// Contenido: palabra clave y cambios del texto visible.
			$kw_fail = array();
			if ( '' !== $cfg['keyword'] && false === mb_stripos( $text, $cfg['keyword'] ) ) {
				$kw_fail[] = 'No aparece el texto requerido «' . $cfg['keyword'] . '».';
			}
			if ( '' !== $cfg['keyword_absent'] && false !== mb_stripos( $text, $cfg['keyword_absent'] ) ) {
				$kw_fail[] = 'Aparece el texto no deseado «' . $cfg['keyword_absent'] . '».';
			}
			$ratio = $first ? 0.0 : Content::change_ratio( (string) $old_text, $text );
			if ( $kw_fail ) {
				$set( 'content', 'fail', implode( ' ', $kw_fail ), array( 'ratio' => $ratio ) );
			} elseif ( $first ) {
				$set( 'content', 'ok', 'Línea base de contenido registrada.', array( 'ratio' => 0 ) );
			} elseif ( $ratio > $cfg['content_threshold'] ) {
				$sample = Content::diff_sample( (string) $old_text, $text );
				$set( 'content', 'warn', sprintf( 'El contenido cambió un %s %% (umbral %s %%).', $ratio, $cfg['content_threshold'] ), array( 'ratio' => $ratio ) + $sample );
				if ( ! empty( $checks['content'] ) ) {
					$changes[] = array( 'kind' => 'content', 'title' => sprintf( 'Cambio de contenido (%s %%)', $ratio ), 'data' => array( 'ratio' => $ratio ) + $sample );
				}
			} else {
				$set( 'content', 'ok', $ratio > 0 ? sprintf( 'Cambios menores (%s %%).', $ratio ) : 'Sin cambios.', array( 'ratio' => $ratio ) );
			}

			// HTML.
			$html_hash = md5( $html );
			if ( empty( $baseline['html_hash'] ) ) {
				$set( 'html', 'ok', 'Línea base de HTML registrada.', array() );
			} elseif ( $baseline['html_hash'] !== $html_hash ) {
				$set( 'html', 'warn', sprintf( 'El código HTML cambió (%s → %s bytes).', number_format_i18n( (int) ( $baseline['size'] ?? 0 ) ), number_format_i18n( strlen( $body ) ) ), array( 'old' => $baseline['html_hash'], 'new' => $html_hash ) );
				if ( ! empty( $checks['html'] ) ) {
					$changes[] = array( 'kind' => 'html', 'title' => 'Cambio en el código HTML', 'data' => array( 'old_size' => (int) ( $baseline['size'] ?? 0 ), 'new_size' => strlen( $body ) ) );
				}
			} else {
				$set( 'html', 'ok', 'HTML sin cambios.', array() );
			}

			// Patrones sospechosos.
			$sus = Content::suspicious( $body, $host );
			$set( 'patterns', $sus ? 'fail' : 'ok', $sus ? 'Patrones sospechosos: ' . implode( '; ', array_column( $sus, 'label' ) ) . '. Revise el sitio (análisis heurístico, no es un antivirus).' : 'Sin patrones sospechosos conocidos (análisis heurístico).', array( 'found' => $sus ) );

			// Cambios inesperados: nuevos dominios de scripts/iframes, título, tamaño.
			$unexp = array();
			if ( ! $first ) {
				$new_doms = array_values( array_diff( $doms, (array) ( $baseline['domains'] ?? array() ) ) );
				if ( $new_doms ) {
					$unexp[] = 'Nuevos orígenes de scripts/iframes: ' . implode( ', ', array_slice( $new_doms, 0, 5 ) ) . '.';
				}
				if ( isset( $baseline['title'] ) && $baseline['title'] !== $title ) {
					$unexp[] = 'El título cambió de «' . $baseline['title'] . '» a «' . $title . '».';
				}
				$old_size = (int) ( $baseline['size'] ?? 0 );
				if ( $old_size > 0 && abs( strlen( $body ) - $old_size ) / $old_size > 0.5 ) {
					$unexp[] = sprintf( 'El tamaño de la página varió más de 50 %% (%s → %s bytes).', number_format_i18n( $old_size ), number_format_i18n( strlen( $body ) ) );
				}
			}
			$set( 'unexpected', $unexp ? 'warn' : 'ok', $unexp ? implode( ' ', $unexp ) : ( $first ? 'Línea base registrada.' : 'Sin cambios inesperados.' ), array( 'domains' => $doms ) );
			if ( $unexp && ! empty( $checks['unexpected'] ) ) {
				$changes[] = array( 'kind' => 'unexpected', 'title' => 'Cambio inesperado', 'data' => array( 'details' => $unexp ) );
			}

			$new_base = array(
				'text'      => base64_encode( (string) gzdeflate( mb_substr( $text, 0, 200000 ), 6 ) ),
				'text_hash' => md5( $text ),
				'html_hash' => $html_hash,
				'title'     => $title,
				'domains'   => $doms,
				'size'      => strlen( $body ),
				'at'        => gmdate( 'c' ),
			);
		} elseif ( $r['ok'] ) {
			$why = '' === $body ? sprintf( 'No se analiza: la respuesta no fue correcta (HTTP %d).', $code ) : 'La respuesta no es HTML.';
			foreach ( array( 'content', 'html', 'patterns', 'unexpected' ) as $k ) {
				$set( $k, 'skip', $why, array() );
			}
		}

		// 4. SSL.
		$ssl_days = null;
		if ( ( $checks['ssl'] || $checks['ssl_expiry'] ) ) {
			if ( ! $https ) {
				$set( 'ssl', 'skip', 'No aplica: el sitio no usa HTTPS.', array() );
				$set( 'ssl_expiry', 'skip', 'No aplica (HTTP).', array() );
			} else {
				$s        = Ssl::inspect( $host, $target['ips'][0], $target['port'], min( 10, $cfg['timeout'] ) );
				$ssl_days = $s['ok'] ? $s['days_left'] : null;
				$s['valid_from_iso'] = $s['valid_from'] ? gmdate( 'c', $s['valid_from'] ) : null;
				$s['valid_to_iso']   = $s['valid_to'] ? gmdate( 'c', $s['valid_to'] ) : null;
				$set( 'ssl', $s['ok'] && $s['valid'] ? 'ok' : 'fail', $s['ok'] && $s['valid'] ? sprintf( 'Certificado válido emitido por %s.', $s['issuer'] ?: '—' ) : ( $s['error'] ?: 'Certificado no válido.' ), $s );
				if ( ! $s['ok'] ) {
					$set( 'ssl_expiry', 'skip', 'Certificado no disponible.', array() );
				} elseif ( $s['days_left'] < 0 ) {
					$set( 'ssl_expiry', 'fail', 'El certificado está vencido.', array( 'days' => $s['days_left'], 'valid_to' => gmdate( 'Y-m-d', $s['valid_to'] ) ) );
				} elseif ( $s['days_left'] <= $cfg['ssl_warn_days'] ) {
					$set( 'ssl_expiry', 'warn', sprintf( 'Vence en %d días (%s).', $s['days_left'], gmdate( 'Y-m-d', $s['valid_to'] ) ), array( 'days' => $s['days_left'], 'valid_to' => gmdate( 'Y-m-d', $s['valid_to'] ) ) );
				} else {
					$set( 'ssl_expiry', 'ok', sprintf( 'Vence en %d días (%s).', $s['days_left'], gmdate( 'Y-m-d', $s['valid_to'] ) ), array( 'days' => $s['days_left'], 'valid_to' => gmdate( 'Y-m-d', $s['valid_to'] ) ) );
				}
			}
		}

		// 5. Dominio.
		if ( $checks['domain'] ) {
			$d = Domain::check( $host, $cfg['domain_warn_days'] );
			$set( 'domain', $d['state'], $d['message'], $d );
		}

		return self::finish( $res, $checks, $code, $ms, $ssl_days, $new_base, $changes );
	}

	private static function finish( array $res, array $checks, int $code, int $ms, ?int $ssl_days, array $baseline, array $changes ): array {
		$state  = 'up';
		$failed = array();
		foreach ( $res as $k => $r ) {
			if ( in_array( $r['state'], array( 'fail', 'warn' ), true ) ) {
				$failed[] = $k;
				$impact   = Checks::ALL[ $k ]['impact'];
				if ( 'down' === $impact && 'fail' === $r['state'] ) {
					$state = 'down';
				} elseif ( 'down' !== $state && ( 'degraded' === $impact || 'down' === $impact ) ) {
					$state = 'degraded';
				}
			}
		}
		$main = '';
		foreach ( array( 'connection', 'dns', 'http', 'status', 'ssl', 'ssl_expiry', 'patterns', 'redirects', 'response_time', 'domain' ) as $k ) {
			if ( isset( $res[ $k ] ) && in_array( $res[ $k ]['state'], array( 'fail', 'warn' ), true ) ) {
				$main = $res[ $k ]['message'];
				break;
			}
		}
		return array(
			'state'       => $state,
			'status_code' => $code,
			'response_ms' => $ms,
			'ssl_days'    => $ssl_days,
			'results'     => $res,
			'failed'      => $failed,
			'message'     => $main ?: ( 'up' === $state ? 'Operativo.' : '' ),
			'baseline'    => $baseline,
			'changes'     => $changes,
		);
	}

	private static function connection_message( string $err ): string {
		$e = strtolower( $err );
		return match ( true ) {
			str_contains( $e, 'timed out' ) || str_contains( $e, 'timeout' ) => 'Tiempo de espera agotado: el servidor no respondió.',
			str_contains( $e, 'refused' )                                     => 'Conexión rechazada por el servidor.',
			str_contains( $e, 'ssl' ) || str_contains( $e, 'certificate' )    => 'Error TLS/SSL al conectar: ' . mb_substr( $err, 0, 140 ),
			str_contains( $e, 'resolve' )                                     => 'No se pudo resolver el dominio.',
			default                                                           => 'Error de conexión: ' . mb_substr( $err, 0, 160 ),
		};
	}
}
