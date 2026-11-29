<?php
namespace BXC\Timeup;

defined( 'ABSPATH' ) || exit;

/** Dominio registrable, delegación DNS (NS) y vencimiento vía RDAP (protocolo público estándar de registros). */
final class Domain {
	/** Segundos niveles habituales (lista corta; no pretende ser la Public Suffix List completa). */
	private const SLD = array( 'co.uk', 'org.uk', 'ac.uk', 'gov.uk', 'com.ar', 'com.br', 'com.mx', 'com.co', 'com.pe', 'com.uy', 'com.py', 'com.bo', 'com.ec', 'com.ve', 'com.au', 'net.au', 'org.au', 'co.nz', 'co.jp', 'com.es', 'org.es', 'gob.cl', 'gob.mx', 'gob.ar', 'gob.pe', 'edu.ar', 'edu.co', 'edu.mx', 'co.za', 'com.cn', 'com.tr' );

	public static function registrable( string $host ): string {
		$host = strtolower( trim( $host, '.' ) );
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		$parts = explode( '.', $host );
		if ( count( $parts ) < 2 ) {
			return $host;
		}
		$last2 = implode( '.', array_slice( $parts, -2 ) );
		if ( in_array( $last2, self::SLD, true ) && count( $parts ) >= 3 ) {
			return implode( '.', array_slice( $parts, -3 ) );
		}
		return $last2;
	}

	/**
	 * @return array{state:string,message:string,domain:string,ns:string[],expires:?string,days_left:?int,registrar:string}
	 */
	public static function check( string $host, int $warn_days ): array {
		$d   = self::registrable( $host );
		$out = array( 'state' => 'ok', 'message' => '', 'domain' => $d, 'ns' => array(), 'expires' => null, 'days_left' => null, 'registrar' => '' );
		if ( '' === $d ) {
			return array_merge( $out, array( 'state' => 'skip', 'message' => 'El destino es una IP: no aplica control de dominio.' ) );
		}
		$ns = @dns_get_record( $d, DNS_NS ); // phpcs:ignore
		foreach ( (array) $ns as $r ) {
			if ( ! empty( $r['target'] ) ) {
				$out['ns'][] = strtolower( $r['target'] );
			}
		}
		$rdap = self::rdap( $d );
		if ( is_array( $rdap ) ) {
			foreach ( (array) ( $rdap['events'] ?? array() ) as $e ) {
				if ( 'expiration' === ( $e['eventAction'] ?? '' ) && ! empty( $e['eventDate'] ) ) {
					$ts                = strtotime( (string) $e['eventDate'] );
					$out['expires']    = $ts ? gmdate( 'Y-m-d', $ts ) : null;
					$out['days_left']  = $ts ? (int) floor( ( $ts - time() ) / DAY_IN_SECONDS ) : null;
				}
			}
			foreach ( (array) ( $rdap['entities'] ?? array() ) as $ent ) {
				if ( in_array( 'registrar', (array) ( $ent['roles'] ?? array() ), true ) ) {
					$out['registrar'] = (string) ( $ent['vcardArray'][1][1][3] ?? '' );
				}
			}
		} elseif ( 404 === $rdap ) {
			return array_merge( $out, array( 'state' => 'fail', 'message' => 'El dominio ' . $d . ' no figura registrado (RDAP).' ) );
		}
		if ( ! $out['ns'] && ! is_array( $rdap ) ) {
			// Sin datos suficientes no se afirma un fallo (el sitio ya resolvió en DNS).
			return array_merge( $out, array( 'state' => 'skip', 'message' => 'No se pudo verificar el dominio ' . $d . ': sin servidores de nombres visibles y el registro (RDAP) no respondió.' ) );
		}
		if ( null !== $out['days_left'] && $out['days_left'] < 0 ) {
			return array_merge( $out, array( 'state' => 'fail', 'message' => 'El dominio venció el ' . $out['expires'] . '.' ) );
		}
		if ( null !== $out['days_left'] && $out['days_left'] <= $warn_days ) {
			return array_merge( $out, array( 'state' => 'warn', 'message' => sprintf( 'El dominio vence en %d días (%s).', $out['days_left'], $out['expires'] ) ) );
		}
		$out['message'] = $out['expires'] ? sprintf( 'Dominio activo; vence el %s.', $out['expires'] ) : ( is_array( $rdap ) ? 'Dominio registrado (sin fecha de vencimiento publicada).' : 'Dominio delegado (NS presentes); el registro RDAP no respondió: vencimiento no verificable.' );
		return $out;
	}

	/** @return array|int|null Datos RDAP, 404 si no existe, null si no se pudo consultar. */
	private static function rdap( string $domain ): array|int|null {
		$cache = get_transient( 'bxc_timeup_rdap_' . md5( $domain ) );
		if ( false !== $cache ) {
			return 'null' === $cache ? null : $cache;
		}
		$base = (string) apply_filters( 'bxc_timeup_rdap_url', 'https://rdap.org/domain/' );
		$r    = \BXC\Core\Url\SafeHttp::request( $base . rawurlencode( $domain ), array( 'timeout' => 10, 'max_redirects' => 3, 'max_bytes' => 512 * KB_IN_BYTES, 'headers' => array( 'Accept' => 'application/rdap+json, application/json' ) ) );
		$val  = null;
		if ( $r['ok'] && 404 === $r['status'] ) {
			$val = 404;
		} elseif ( $r['ok'] && 200 === $r['status'] ) {
			$j   = json_decode( $r['body'], true );
			$val = is_array( $j ) ? $j : null;
		}
		// El vencimiento cambia poco: se consulta como máximo cada 12 horas por dominio.
		set_transient( 'bxc_timeup_rdap_' . md5( $domain ), null === $val ? 'null' : $val, null === $val ? HOUR_IN_SECONDS : 12 * HOUR_IN_SECONDS );
		return $val;
	}
}
