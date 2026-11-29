<?php
namespace BXC\Reports;

defined( 'ABSPATH' ) || exit;

/** Período del informe: preajustes relativos (se recalculan al generar) o fechas fijas. */
final class Period {
	public static function sanitize( $v ): array {
		$v      = is_array( $v ) ? $v : array();
		$preset = isset( Module::PRESETS[ $v['preset'] ?? '' ] ) ? $v['preset'] : 'last_30';
		$ok     = static fn( $d ) => is_string( $d ) && preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
		$out    = array( 'preset' => $preset, 'from' => '', 'to' => '', 'compare' => ! isset( $v['compare'] ) || ! empty( $v['compare'] ) );
		if ( 'custom' === $preset ) {
			$from = $ok( $v['from'] ?? '' ) ? $v['from'] : '';
			$to   = $ok( $v['to'] ?? '' ) ? $v['to'] : '';
			if ( ! $from || ! $to ) {
				$out['preset'] = 'last_30';
			} else {
				$out['from'] = min( $from, $to );
				$out['to']   = max( $from, $to );
			}
		}
		return $out;
	}

	/**
	 * Fechas efectivas. @return array{from:string,to:string,prev_from:string,prev_to:string,days:int,label:string,compare:bool}
	 */
	public static function resolve( array $p, int $campaign_id = 0, ?string $today = null ): array {
		$p     = self::sanitize( $p );
		$today = $today ?: wp_date( 'Y-m-d' );
		$d     = static fn( string $s, string $mod ) => gmdate( 'Y-m-d', strtotime( $s . ' ' . $mod ) );
		switch ( $p['preset'] ) {
			case 'last_7':
				[ $from, $to ] = array( $d( $today, '-6 days' ), $today );
				break;
			case 'last_90':
				[ $from, $to ] = array( $d( $today, '-89 days' ), $today );
				break;
			case 'this_month':
				[ $from, $to ] = array( substr( $today, 0, 8 ) . '01', $today );
				break;
			case 'prev_month':
				$first         = substr( $today, 0, 8 ) . '01';
				[ $from, $to ] = array( $d( $first, '-1 month' ), $d( $first, '-1 day' ) );
				break;
			case 'prev_quarter':
				$q             = intdiv( (int) substr( $today, 5, 2 ) - 1, 3 );
				$qstart        = substr( $today, 0, 4 ) . '-' . str_pad( (string) ( $q * 3 + 1 ), 2, '0', STR_PAD_LEFT ) . '-01';
				[ $from, $to ] = array( $d( $qstart, '-3 months' ), $d( $qstart, '-1 day' ) );
				break;
			case 'this_year':
				[ $from, $to ] = array( substr( $today, 0, 4 ) . '-01-01', $today );
				break;
			case 'campaign':
				$camp = $campaign_id && bxc_core()->modules()->is_active( 'campaigns' ) ? \BXC\Campaigns\Module::type()->get( $campaign_id ) : null;
				$from = $camp && $camp['start_date'] ? substr( $camp['start_date'], 0, 10 ) : $d( $today, '-29 days' );
				$to   = $camp && $camp['end_date'] ? min( substr( $camp['end_date'], 0, 10 ), $today ) : $today;
				break;
			case 'custom':
				[ $from, $to ] = array( $p['from'], $p['to'] );
				break;
			default:
				[ $from, $to ] = array( $d( $today, '-29 days' ), $today );
		}
		if ( $from > $to ) {
			$from = $to;
		}
		if ( ( strtotime( $to ) - strtotime( $from ) ) / DAY_IN_SECONDS > 730 ) {
			$from = $d( $to, '-729 days' );
		}
		$days = (int) round( ( strtotime( $to ) - strtotime( $from ) ) / DAY_IN_SECONDS ) + 1;
		$pto  = $d( $from, '-1 day' );
		return array(
			'preset'    => $p['preset'],
			'from'      => $from,
			'to'        => $to,
			'prev_from' => $d( $pto, '-' . ( $days - 1 ) . ' days' ),
			'prev_to'   => $pto,
			'days'      => $days,
			'compare'   => $p['compare'],
			'label'     => self::label( $from, $to ),
		);
	}

	public static function label( string $from, string $to ): string {
		// Meses en español con independencia del idioma del sitio (los informes se entregan en español).
		$m = array( 1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre' );
		$f = static function ( string $s ) use ( $m ): string {
			[ $y, $mo, $d ] = array_map( 'intval', explode( '-', $s ) );
			return $d . ' de ' . $m[ $mo ] . ' de ' . $y;
		};
		return $from === $to ? $f( $from ) : $f( $from ) . ' – ' . $f( $to );
	}
}
