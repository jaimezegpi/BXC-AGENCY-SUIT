<?php
namespace BXC\DataLink;

defined( 'ABSPATH' ) || exit;

final class Settings {
	public const OPTION = 'bxc_dl_settings';

	/** Nombres de campo que nunca se guardan, aunque se autoricen (contraseñas, pagos, documentos). */
	public const SENSITIVE = '/pass|pwd|card|tarjeta|cvv|cvc|ccv|iban|cuenta|account|bank|banco|routing|swift|ssn|rut|dni|nif|cedula|c[eé]dula|passport|pasaporte|token|secret|pin\b|seguridad|security|salud|health|diagn/i';

	public static function defaults(): array {
		return array(
			'traffic'            => true,
			'forms'              => true,
			'activity'           => true,
			'exclude_logged_in'  => true,
			'respect_dnt'        => true,
			'extra_fields'       => '',
			'allowed_ips'        => '',
			'retention_forms'    => 395,
			'retention_activity' => 180,
			'retention_traffic'  => 760,
			'grace_hours'        => 24,
			'rate_limit'         => 60,
		);
	}

	public static function all(): array {
		$v = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $v ) ? $v : array() );
	}

	/** @return mixed */
	public static function get( string $k ) {
		return self::all()[ $k ] ?? null;
	}

	public static function sanitize( array $in ): array {
		$d   = self::defaults();
		$out = array();
		foreach ( array( 'traffic', 'forms', 'activity', 'exclude_logged_in', 'respect_dnt' ) as $k ) {
			$out[ $k ] = ! empty( $in[ $k ] );
		}
		$fields = array_filter( array_map( static fn( $f ) => preg_replace( '/[^A-Za-z0-9_\-]/', '', $f ), preg_split( '/[\s,;]+/', (string) ( $in['extra_fields'] ?? '' ) ) ) );
		// Los campos sensibles se descartan aquí y también al capturar.
		$out['extra_fields'] = implode( ', ', array_slice( array_values( array_unique( array_filter( $fields, static fn( $f ) => ! preg_match( self::SENSITIVE, $f ) ) ) ), 0, 10 ) );
		$ips                 = array_filter( array_map( 'trim', preg_split( '/[\s,;]+/', (string) ( $in['allowed_ips'] ?? '' ) ) ), static fn( $ip ) => (bool) filter_var( $ip, FILTER_VALIDATE_IP ) );
		$out['allowed_ips']  = implode( ', ', array_slice( array_values( array_unique( $ips ) ), 0, 20 ) );
		$out['retention_forms']    = max( 30, min( 1095, (int) ( $in['retention_forms'] ?? $d['retention_forms'] ) ) );
		$out['retention_activity'] = max( 30, min( 730, (int) ( $in['retention_activity'] ?? $d['retention_activity'] ) ) );
		$out['retention_traffic']  = max( 90, min( 1095, (int) ( $in['retention_traffic'] ?? $d['retention_traffic'] ) ) );
		$out['grace_hours']        = max( 0, min( 168, (int) ( $in['grace_hours'] ?? $d['grace_hours'] ) ) );
		$out['rate_limit']         = max( 10, min( 600, (int) ( $in['rate_limit'] ?? $d['rate_limit'] ) ) );
		return $out;
	}

	public static function save( array $in ): array {
		$v = self::sanitize( $in );
		update_option( self::OPTION, $v, false );
		return $v;
	}

	/** @return string[] */
	public static function extra_fields(): array {
		// Defensa adicional: un campo sensible guardado por otra vía tampoco se usa.
		return array_values( array_filter( array_map( 'trim', explode( ',', (string) self::get( 'extra_fields' ) ) ), static fn( $f ) => '' !== $f && ! preg_match( self::SENSITIVE, $f ) ) );
	}
}
