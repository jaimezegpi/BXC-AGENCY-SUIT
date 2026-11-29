<?php
namespace BXC\Timeup;

defined( 'ABSPATH' ) || exit;

/**
 * Catálogo de controles. Cada control es independiente y configurable por monitor.
 * impact: down (el sitio se considera caído), degraded (con problemas) o info (solo evento/alerta).
 */
final class Checks {
	public const ALL = array(
		'http'          => array( 'label' => 'Disponibilidad HTTP/HTTPS', 'impact' => 'down', 'severity' => 'critical', 'default' => true ),
		'status'        => array( 'label' => 'Código de respuesta', 'impact' => 'down', 'severity' => 'critical', 'default' => true ),
		'response_time' => array( 'label' => 'Tiempo de respuesta', 'impact' => 'degraded', 'severity' => 'warning', 'default' => true ),
		'ssl'           => array( 'label' => 'Certificado SSL', 'impact' => 'degraded', 'severity' => 'critical', 'default' => true ),
		'ssl_expiry'    => array( 'label' => 'Vencimiento SSL', 'impact' => 'degraded', 'severity' => 'warning', 'default' => true ),
		'redirects'     => array( 'label' => 'Redirecciones', 'impact' => 'degraded', 'severity' => 'warning', 'default' => true ),
		'dns'           => array( 'label' => 'Resolución DNS', 'impact' => 'down', 'severity' => 'critical', 'default' => true ),
		'domain'        => array( 'label' => 'Disponibilidad del dominio', 'impact' => 'degraded', 'severity' => 'warning', 'default' => false ),
		'content'       => array( 'label' => 'Cambios en el contenido', 'impact' => 'info', 'severity' => 'warning', 'default' => false ),
		'html'          => array( 'label' => 'Cambios en el código HTML', 'impact' => 'info', 'severity' => 'info', 'default' => false ),
		'patterns'      => array( 'label' => 'Patrones sospechosos', 'impact' => 'degraded', 'severity' => 'critical', 'default' => false ),
		'headers'       => array( 'label' => 'Cabeceras de seguridad', 'impact' => 'info', 'severity' => 'info', 'default' => false ),
		'connection'    => array( 'label' => 'Errores de conexión', 'impact' => 'down', 'severity' => 'critical', 'default' => true ),
		'unexpected'    => array( 'label' => 'Cambios inesperados', 'impact' => 'info', 'severity' => 'warning', 'default' => false ),
	);

	public const FREQUENCIES = array(
		'5m'  => array( 'Cada 5 minutos', 300 ),
		'15m' => array( 'Cada 15 minutos', 900 ),
		'30m' => array( 'Cada 30 minutos', 1800 ),
		'1h'  => array( 'Cada hora', 3600 ),
		'6h'  => array( 'Cada 6 horas', 21600 ),
		'12h' => array( 'Cada 12 horas', 43200 ),
		'1d'  => array( 'Diario', 86400 ),
	);

	public const SEVERITIES = array( 'info', 'warning', 'critical' );

	public static function seconds( string $freq ): int {
		return self::FREQUENCIES[ $freq ][1] ?? 3600;
	}

	public static function defaults(): array {
		return array_map( static fn( $c ) => $c['default'], self::ALL );
	}

	public static function sanitize_checks( mixed $v ): array {
		$v   = is_array( $v ) ? $v : array();
		$out = array();
		foreach ( self::ALL as $k => $c ) {
			$out[ $k ] = array_key_exists( $k, $v ) ? (bool) $v[ $k ] : $c['default'];
		}
		// Sin conexión no hay nada que comprobar: el control de conexión siempre está activo.
		$out['connection'] = true;
		return $out;
	}

	public static function config_defaults(): array {
		return array(
			'expected_status'   => '200-399',
			'max_response_ms'   => 3000,
			'timeout'           => 15,
			'ssl_warn_days'     => 21,
			'domain_warn_days'  => 30,
			'max_redirects'     => 5,
			'expected_final'    => '',
			'keyword'           => '',
			'keyword_absent'    => '',
			'content_threshold' => 5,
			'ignore_pattern'    => '',
			'confirm_after'     => 2,
		);
	}

	public static function sanitize_config( mixed $v ): array {
		$v = is_array( $v ) ? $v : array();
		$d = self::config_defaults();
		$c = array();
		$c['expected_status'] = preg_match( '/^\s*\d{3}(\s*-\s*\d{3})?(\s*,\s*\d{3}(\s*-\s*\d{3})?)*\s*$/', (string) ( $v['expected_status'] ?? '' ) ) ? preg_replace( '/\s+/', '', (string) $v['expected_status'] ) : $d['expected_status'];
		$c['max_response_ms'] = max( 100, min( 60000, (int) ( $v['max_response_ms'] ?? $d['max_response_ms'] ) ) );
		$c['timeout']         = max( 3, min( 30, (int) ( $v['timeout'] ?? $d['timeout'] ) ) );
		$c['ssl_warn_days']   = max( 1, min( 120, (int) ( $v['ssl_warn_days'] ?? $d['ssl_warn_days'] ) ) );
		$c['domain_warn_days'] = max( 1, min( 365, (int) ( $v['domain_warn_days'] ?? $d['domain_warn_days'] ) ) );
		$c['max_redirects']   = max( 0, min( 10, (int) ( $v['max_redirects'] ?? $d['max_redirects'] ) ) );
		$final                = trim( (string) ( $v['expected_final'] ?? '' ) );
		$c['expected_final']  = '' === $final ? '' : esc_url_raw( $final, array( 'http', 'https' ) );
		$c['keyword']         = mb_substr( sanitize_text_field( (string) ( $v['keyword'] ?? '' ) ), 0, 200 );
		$c['keyword_absent']  = mb_substr( sanitize_text_field( (string) ( $v['keyword_absent'] ?? '' ) ), 0, 200 );
		$c['content_threshold'] = max( 0, min( 100, (float) ( $v['content_threshold'] ?? $d['content_threshold'] ) ) );
		$ign                  = mb_substr( (string) ( $v['ignore_pattern'] ?? '' ), 0, 300 );
		// Expresión regular para ignorar fragmentos variables: se valida antes de aceptarla.
		$c['ignore_pattern']  = '' !== $ign && false !== @preg_match( '~' . str_replace( '~', '\~', $ign ) . '~u', '' ) ? $ign : ''; // phpcs:ignore
		$c['confirm_after']   = max( 1, min( 5, (int) ( $v['confirm_after'] ?? $d['confirm_after'] ) ) );
		return $c;
	}

	public static function alerts_defaults(): array {
		return array(
			'enabled'    => true,
			'types'      => array_map( static fn( $c ) => 'info' !== $c['impact'] || in_array( $c['severity'], array( 'warning', 'critical' ), true ), self::ALL ),
			'severity'   => array_map( static fn( $c ) => $c['severity'], self::ALL ),
			'email'      => '',
			'internal'   => true,
			'users'      => array(),
			'repeat'     => 60,
			'recovery'   => true,
		);
	}

	public static function sanitize_alerts( mixed $v ): array {
		$v   = is_array( $v ) ? $v : array();
		$d   = self::alerts_defaults();
		$out = array( 'enabled' => array_key_exists( 'enabled', $v ) ? (bool) $v['enabled'] : true );
		foreach ( array( 'types', 'severity' ) as $k ) {
			$out[ $k ] = $d[ $k ];
			foreach ( (array) ( $v[ $k ] ?? array() ) as $ck => $val ) {
				if ( isset( self::ALL[ $ck ] ) ) {
					$out[ $k ][ $ck ] = 'types' === $k ? (bool) $val : ( in_array( $val, self::SEVERITIES, true ) ? $val : $d['severity'][ $ck ] );
				}
			}
		}
		$emails        = array_filter( array_map( 'sanitize_email', preg_split( '/[\s,;]+/', (string) ( $v['email'] ?? '' ) ) ) );
		$out['email']  = implode( ', ', array_slice( array_unique( $emails ), 0, 5 ) );
		$out['internal'] = array_key_exists( 'internal', $v ) ? (bool) $v['internal'] : true;
		$out['users']  = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $v['users'] ?? array() ) ) ) ) );
		$rep           = (int) ( $v['repeat'] ?? 60 );
		$out['repeat'] = in_array( $rep, array( 0, 15, 30, 60, 180, 360, 720, 1440 ), true ) ? $rep : 60;
		$out['recovery'] = array_key_exists( 'recovery', $v ) ? (bool) $v['recovery'] : true;
		return $out;
	}

	/** ¿El código HTTP está dentro de los rangos esperados ("200-299,301")? */
	public static function status_ok( int $code, string $expected ): bool {
		foreach ( explode( ',', $expected ) as $part ) {
			$r = array_map( 'intval', explode( '-', $part ) );
			if ( $code >= $r[0] && $code <= ( $r[1] ?? $r[0] ) ) {
				return true;
			}
		}
		return false;
	}
}
