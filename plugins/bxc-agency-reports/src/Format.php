<?php
namespace BXC\Reports;

defined( 'ABSPATH' ) || exit;

/** Formato de valores para informes (es-CL: miles con punto, decimales con coma). */
final class Format {
	public static function n( $v, int $dec = 0 ): string {
		return number_format( (float) $v, $dec, ',', '.' );
	}

	public static function value( $v, string $format ): string {
		if ( null === $v || '' === $v ) {
			return '—';
		}
		if ( str_starts_with( $format, 'money:' ) ) {
			return substr( $format, 6 ) . ' ' . self::n( $v, 'CLP' === substr( $format, 6 ) ? 0 : 2 );
		}
		switch ( $format ) {
			case 'int':
				return self::n( $v );
			case 'float':
				return self::n( $v, 2 );
			case 'pct':
				return self::n( $v, 1 ) . ' %';
			case 'pct0':
				return self::n( $v ) . ' %';
			case 'pct2':
				return self::n( $v, 2 ) . ' %';
			case 'ms':
				return self::n( $v ) . ' ms';
			case 'days':
				return self::n( $v ) . ' ' . ( 1 === (int) $v ? 'día' : 'días' );
			case 'minutes':
				$m = (int) $v;
				if ( $m < 60 ) {
					return $m . ' min';
				}
				$h = intdiv( $m, 60 );
				if ( $h < 48 ) {
					return $h . ' h' . ( $m % 60 ? ' ' . ( $m % 60 ) . ' min' : '' );
				}
				return intdiv( $h, 24 ) . ' d ' . ( $h % 24 ) . ' h';
			case 'date':
				return preg_match( '/^\d{4}-\d{2}-\d{2}/', (string) $v ) ? wp_date( 'd-m-Y', strtotime( substr( (string) $v, 0, 10 ) . ' 12:00:00 UTC' ), new \DateTimeZone( 'UTC' ) ) : (string) $v;
			case 'datetime':
				$t = strtotime( (string) $v );
				return $t ? wp_date( 'd-m-Y H:i', $t ) : (string) $v;
			default:
				return (string) $v;
		}
	}

	/** Variación: texto, flecha y si es favorable. @return array{text:string,good:?bool} */
	public static function delta( ?float $d, bool $inverse = false, string $unit = '%' ): array {
		if ( null === $d ) {
			return array( 'text' => '', 'good' => null );
		}
		if ( 0.0 === $d ) {
			return array( 'text' => '= sin cambio', 'good' => null );
		}
		$up = $d > 0;
		return array(
			'text' => ( $up ? '▲ +' : '▼ ' ) . self::n( $d, 1 ) . ( 'pp' === $unit ? ' pp' : ' %' ),
			'good' => $inverse ? ! $up : $up,
		);
	}
}
