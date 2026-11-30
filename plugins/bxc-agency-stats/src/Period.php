<?php
namespace BXC\Stats;

defined( 'ABSPATH' ) || exit;

/** Períodos relativos (se recalculan en cada consulta o envío) y fijos, con período de comparación. */
final class Period {
	public const PRESETS = array(
		'today'        => 'Hoy',
		'yesterday'    => 'Ayer',
		'last_7'       => 'Últimos 7 días',
		'last_28'      => 'Últimos 28 días',
		'last_30'      => 'Últimos 30 días',
		'last_90'      => 'Últimos 90 días',
		'this_week'    => 'Esta semana',
		'prev_week'    => 'Semana anterior',
		'this_month'   => 'Este mes',
		'prev_month'   => 'Mes anterior',
		'this_quarter' => 'Este trimestre',
		'prev_quarter' => 'Trimestre anterior',
		'this_year'    => 'Este año',
		'prev_year'    => 'Año anterior',
		'last_365'     => 'Últimos 365 días',
		'custom'       => 'Personalizado',
	);
	public const COMPARE = array( 'previous' => 'Período anterior', 'year' => 'Mismo período del año anterior', 'none' => 'Sin comparación' );

	public static function valid_date( $d ): bool {
		return is_string( $d ) && preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	private static function shift( string $date, string $mod ): string {
		return gmdate( 'Y-m-d', strtotime( $date . ' 12:00:00 UTC ' . $mod ) );
	}

	/**
	 * @return array{preset:string,from:string,to:string,prev_from:string,prev_to:string,days:int,compare:string,label:string}
	 */
	public static function resolve( string $preset, string $from = '', string $to = '', string $compare = 'previous', ?string $today = null ): array {
		$today   = $today ?: wp_date( 'Y-m-d' );
		$preset  = isset( self::PRESETS[ $preset ] ) ? $preset : 'last_30';
		$compare = isset( self::COMPARE[ $compare ] ) ? $compare : 'previous';
		$y       = (int) substr( $today, 0, 4 );
		$mo      = (int) substr( $today, 5, 2 );
		$dow     = (int) gmdate( 'N', strtotime( $today . ' 12:00:00 UTC' ) ); // 1 = lunes.
		$qstart  = sprintf( '%04d-%02d-01', $y, intdiv( $mo - 1, 3 ) * 3 + 1 );
		switch ( $preset ) {
			case 'today':
				[ $f, $t ] = array( $today, $today );
				break;
			case 'yesterday':
				$f = $t = self::shift( $today, '-1 day' );
				break;
			case 'last_7':
				[ $f, $t ] = array( self::shift( $today, '-6 days' ), $today );
				break;
			case 'last_28':
				[ $f, $t ] = array( self::shift( $today, '-27 days' ), $today );
				break;
			case 'last_90':
				[ $f, $t ] = array( self::shift( $today, '-89 days' ), $today );
				break;
			case 'last_365':
				[ $f, $t ] = array( self::shift( $today, '-364 days' ), $today );
				break;
			case 'this_week':
				[ $f, $t ] = array( self::shift( $today, '-' . ( $dow - 1 ) . ' days' ), $today );
				break;
			case 'prev_week':
				$f = self::shift( $today, '-' . ( $dow + 6 ) . ' days' );
				$t = self::shift( $f, '+6 days' );
				break;
			case 'this_month':
				[ $f, $t ] = array( substr( $today, 0, 8 ) . '01', $today );
				break;
			case 'prev_month':
				$first = substr( $today, 0, 8 ) . '01';
				[ $f, $t ] = array( self::shift( $first, '-1 month' ), self::shift( $first, '-1 day' ) );
				break;
			case 'this_quarter':
				[ $f, $t ] = array( $qstart, $today );
				break;
			case 'prev_quarter':
				[ $f, $t ] = array( self::shift( $qstart, '-3 months' ), self::shift( $qstart, '-1 day' ) );
				break;
			case 'this_year':
				[ $f, $t ] = array( $y . '-01-01', $today );
				break;
			case 'prev_year':
				[ $f, $t ] = array( ( $y - 1 ) . '-01-01', ( $y - 1 ) . '-12-31' );
				break;
			case 'custom':
				if ( self::valid_date( $from ) && self::valid_date( $to ) ) {
					[ $f, $t ] = array( min( $from, $to ), max( $from, $to ) );
					break;
				}
				$preset = 'last_30';
				// No break: valor por defecto.
			default:
				[ $f, $t ] = array( self::shift( $today, '-29 days' ), $today );
		}
		if ( ( strtotime( $t ) - strtotime( $f ) ) / DAY_IN_SECONDS > 1100 ) {
			$f = self::shift( $t, '-1100 days' );
		}
		$days = (int) round( ( strtotime( $t ) - strtotime( $f ) ) / DAY_IN_SECONDS ) + 1;
		if ( 'year' === $compare ) {
			[ $pf, $pt ] = array( self::shift( $f, '-1 year' ), self::shift( $t, '-1 year' ) );
		} else {
			$pt = self::shift( $f, '-1 day' );
			$pf = self::shift( $pt, '-' . ( $days - 1 ) . ' days' );
		}
		return array(
			'preset'    => $preset,
			'from'      => $f,
			'to'        => $t,
			'prev_from' => $pf,
			'prev_to'   => $pt,
			'days'      => $days,
			'compare'   => $compare,
			'label'     => self::label( $f, $t ),
		);
	}

	public static function label( string $from, string $to ): string {
		$m = array( 1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre' );
		$f = static function ( string $s ) use ( $m ): string {
			[ $y, $mo, $d ] = array_map( 'intval', explode( '-', $s ) );
			return $d . ' de ' . $m[ $mo ] . ' de ' . $y;
		};
		return $from === $to ? $f( $from ) : $f( $from ) . ' – ' . $f( $to );
	}

	/** @return string[] Días del intervalo (inclusive). */
	public static function days( string $from, string $to ): array {
		$out = array();
		for ( $t = strtotime( $from . ' 12:00:00 UTC' ), $e = strtotime( $to . ' 12:00:00 UTC' ); $t <= $e; $t += DAY_IN_SECONDS ) {
			$out[] = gmdate( 'Y-m-d', $t );
		}
		return $out;
	}
}
