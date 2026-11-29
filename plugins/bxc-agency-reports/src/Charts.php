<?php
namespace BXC\Reports;

defined( 'ABSPATH' ) || exit;

/**
 * Gráficos SVG estáticos (compatibles con dompdf: rect, line, polyline, text; sin CSS ni scripts).
 * Se incrustan como <img src="data:image/svg+xml;base64,…"> en HTML y PDF.
 */
final class Charts {
	public const W = 680;
	private const FONT = 'DejaVu Sans, Arial, sans-serif';

	/** Paleta categórica (series): primera = color de acento del diseño. */
	public static function palette( string $accent ): array {
		return array( $accent, '#7b8794', '#f2994a', '#27ae60', '#9b51e0', '#eb5757' );
	}

	public static function data_uri( string $svg ): string {
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore
	}

	private static function e( $s ): string {
		return htmlspecialchars( (string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}

	private static function num( float $v ): string {
		$a = abs( $v );
		if ( $a >= 1000000 ) {
			return rtrim( rtrim( number_format( $v / 1000000, 1, ',', '.' ), '0' ), ',' ) . ' M';
		}
		if ( $a >= 10000 ) {
			return rtrim( rtrim( number_format( $v / 1000, 1, ',', '.' ), '0' ), ',' ) . ' k';
		}
		return number_format( $v, $a < 10 && floor( $v ) !== $v ? 1 : 0, ',', '.' );
	}

	private static function short_label( string $l ): string {
		if ( preg_match( '/^\d{4}-(\d{2})-(\d{2})$/', $l, $m ) ) {
			return $m[2] . '/' . $m[1];
		}
		return mb_strlen( $l ) > 26 ? mb_substr( $l, 0, 25 ) . '…' : $l;
	}

	/** Escala "bonita" para el eje Y. @return array{0:float,1:float,2:float} min, max, paso */
	private static function scale( float $min, float $max, int $ticks = 4 ): array {
		if ( $max <= $min ) {
			$max = $min + 1;
		}
		$raw  = ( $max - $min ) / $ticks;
		$mag  = 10 ** floor( log10( $raw ) );
		$step = $mag * ( $raw / $mag > 5 ? 10 : ( $raw / $mag > 2 ? 5 : ( $raw / $mag > 1 ? 2 : 1 ) ) );
		return array( floor( $min / $step ) * $step, ceil( $max / $step ) * $step, $step );
	}

	public static function render( array $c, string $accent ): string {
		$type = $c['type'] ?? 'line';
		if ( empty( $c['labels'] ) || empty( $c['series'] ) ) {
			return '';
		}
		return match ( $type ) {
			'bars'    => self::bars( $c, $accent ),
			'columns' => self::columns( $c, $accent ),
			default   => self::line( $c, $accent ),
		};
	}

	private static function frame( int $h, string $body, string $legend = '' ): string {
		return '<svg xmlns="http://www.w3.org/2000/svg" width="' . self::W . '" height="' . $h . '" viewBox="0 0 ' . self::W . ' ' . $h . '" font-family="' . self::FONT . '">' . $legend . $body . '</svg>';
	}

	private static function legend( array $series, array $pal ): string {
		if ( count( $series ) < 2 ) {
			return '';
		}
		$x   = 48;
		$out = '';
		foreach ( $series as $i => $s ) {
			$col  = $pal[ $i % count( $pal ) ];
			$out .= '<rect x="' . $x . '" y="4" width="14" height="4" fill="' . $col . '"/>';
			$out .= '<text x="' . ( $x + 20 ) . '" y="10" font-size="11" fill="#4a5560">' . self::e( $s['name'] ) . '</text>';
			$x   += 30 + (int) ( mb_strlen( (string) $s['name'] ) * 6.4 );
		}
		return $out;
	}

	/** Ejes y rejilla. @return array{0:string,1:callable} SVG y función valor→y */
	private static function axes( float $lo, float $hi, float $step, int $top, int $bottom, int $left, string $unit ): array {
		$out = '';
		$y   = static fn( $v ) => $bottom - ( $v - $lo ) / ( $hi - $lo ) * ( $bottom - $top );
		for ( $v = $lo; $v <= $hi + $step / 2; $v += $step ) {
			$yy   = round( $y( $v ), 1 );
			$out .= '<line x1="' . $left . '" y1="' . $yy . '" x2="' . ( self::W - 8 ) . '" y2="' . $yy . '" stroke="#e3e7eb" stroke-width="1"/>';
			$out .= '<text x="' . ( $left - 6 ) . '" y="' . ( $yy + 4 ) . '" font-size="10" fill="#7b8794" text-anchor="end">' . self::e( self::num( $v ) . ( '%' === $unit ? '%' : '' ) ) . '</text>';
		}
		return array( $out, $y );
	}

	private static function xlabels( array $labels, callable $x, int $y ): string {
		$n     = count( $labels );
		$every = max( 1, (int) ceil( $n / 10 ) );
		$out   = '';
		foreach ( $labels as $i => $l ) {
			if ( $i % $every && $i !== $n - 1 ) {
				continue;
			}
			if ( $i === $n - 1 && $n > 1 && ( $i % $every ) && ( $i % $every ) < $every / 2 ) {
				continue; // Evita solapar la última etiqueta con la anterior.
			}
			$out .= '<text x="' . round( $x( $i ), 1 ) . '" y="' . $y . '" font-size="10" fill="#7b8794" text-anchor="middle">' . self::e( self::short_label( (string) $l ) ) . '</text>';
		}
		return $out;
	}

	private static function bounds( array $series, array $c ): array {
		$vals = array();
		foreach ( $series as $s ) {
			foreach ( (array) $s['values'] as $v ) {
				if ( is_numeric( $v ) ) {
					$vals[] = (float) $v;
				}
			}
		}
		$min = isset( $c['min'] ) ? (float) $c['min'] : 0.0;
		$max = isset( $c['max'] ) ? (float) $c['max'] : ( $vals ? max( $vals ) : 1 );
		return array( min( $min, $vals ? min( $vals ) : 0 ), max( $max, $vals ? max( $vals ) : 1 ) );
	}

	private static function line( array $c, string $accent ): string {
		$pal                  = self::palette( $accent );
		$h                    = 230;
		[ $top, $bottom, $l ] = array( 24, $h - 28, 52 );
		[ $mn, $mx ]          = self::bounds( $c['series'], $c );
		[ $lo, $hi, $st ]     = self::scale( $mn, $mx );
		if ( isset( $c['max'] ) ) {
			$hi = max( (float) $c['max'], $mx );
		}
		[ $grid, $y ] = self::axes( $lo, $hi, $st, $top, $bottom, $l, (string) ( $c['unit'] ?? '' ) );
		$n            = count( $c['labels'] );
		$x            = static fn( $i ) => $l + ( $n > 1 ? $i / ( $n - 1 ) : 0.5 ) * ( self::W - 16 - $l );
		$body         = $grid;
		foreach ( $c['series'] as $si => $s ) {
			$col = $pal[ $si % count( $pal ) ];
			$pts = array();
			$seg = array();
			foreach ( array_values( (array) $s['values'] ) as $i => $v ) {
				if ( ! is_numeric( $v ) ) {
					if ( $pts ) {
						$seg[] = $pts;
					}
					$pts = array();
					continue;
				}
				$pts[] = round( $x( $i ), 1 ) . ',' . round( $y( (float) $v ), 1 );
			}
			if ( $pts ) {
				$seg[] = $pts;
			}
			foreach ( $seg as $p ) {
				if ( 1 === count( $p ) ) {
					[ $px, $py ] = explode( ',', $p[0] );
					$body       .= '<rect x="' . ( $px - 2 ) . '" y="' . ( $py - 2 ) . '" width="4" height="4" fill="' . $col . '"/>';
					continue;
				}
				$body .= '<polyline points="' . implode( ' ', $p ) . '" fill="none" stroke="' . ( ! empty( $s['dashed'] ) ? '#a7b0b9' : $col ) . '" stroke-width="' . ( 0 === $si ? 2.2 : 1.6 ) . '"' . ( ! empty( $s['dashed'] ) ? ' stroke-dasharray="4,3"' : '' ) . ' stroke-linejoin="round"/>';
			}
		}
		$body .= self::xlabels( $c['labels'], $x, $h - 8 );
		return self::frame( $h, $body, self::legend( $c['series'], $pal ) );
	}

	private static function columns( array $c, string $accent ): string {
		$h                    = 220;
		[ $top, $bottom, $l ] = array( 24, $h - 28, 52 );
		[ $mn, $mx ]          = self::bounds( $c['series'], $c );
		[ $lo, $hi, $st ]     = self::scale( min( 0, $mn ), $mx );
		[ $grid, $y ]         = self::axes( $lo, $hi, $st, $top, $bottom, $l, (string) ( $c['unit'] ?? '' ) );
		$vals                 = array_values( (array) $c['series'][0]['values'] );
		$n                    = max( 1, count( $vals ) );
		$slot                 = ( self::W - 16 - $l ) / $n;
		$bw                   = max( 2, min( 40, $slot * 0.7 ) );
		$x                    = static fn( $i ) => $l + $slot * ( $i + 0.5 );
		$body                 = $grid;
		foreach ( $vals as $i => $v ) {
			if ( ! is_numeric( $v ) || 0.0 === (float) $v ) {
				continue;
			}
			$yy    = $y( (float) $v );
			$body .= '<rect x="' . round( $x( $i ) - $bw / 2, 1 ) . '" y="' . round( $yy, 1 ) . '" width="' . round( $bw, 1 ) . '" height="' . round( $bottom - $yy, 1 ) . '" fill="' . $accent . '"/>';
			if ( $n <= 16 ) {
				$body .= '<text x="' . round( $x( $i ), 1 ) . '" y="' . round( $yy - 4, 1 ) . '" font-size="10" fill="#4a5560" text-anchor="middle">' . self::e( self::num( (float) $v ) ) . '</text>';
			}
		}
		$body .= self::xlabels( $c['labels'], $x, $h - 8 );
		return self::frame( $h, $body );
	}

	/** Barras horizontales (categorías con etiquetas largas). */
	private static function bars( array $c, string $accent ): string {
		$labels = array_slice( array_values( $c['labels'] ), 0, 12 );
		$vals   = array_slice( array_values( (array) $c['series'][0]['values'] ), 0, 12 );
		$row    = 24;
		$h      = 12 + $row * count( $labels );
		$l      = 210;
		$max    = max( 1, max( array_map( 'floatval', $vals ?: array( 1 ) ) ) );
		$body   = '';
		foreach ( $labels as $i => $lab ) {
			$v     = (float) ( $vals[ $i ] ?? 0 );
			$yy    = 6 + $i * $row;
			$w     = max( $v > 0 ? 2 : 0, ( self::W - $l - 70 ) * $v / $max );
			$body .= '<text x="' . ( $l - 8 ) . '" y="' . ( $yy + 14 ) . '" font-size="11" fill="#33404d" text-anchor="end">' . self::e( self::short_label( (string) $lab ) ) . '</text>';
			$body .= '<rect x="' . $l . '" y="' . ( $yy + 3 ) . '" width="' . round( $w, 1 ) . '" height="15" fill="' . $accent . '"/>';
			$body .= '<text x="' . round( $l + $w + 6, 1 ) . '" y="' . ( $yy + 14 ) . '" font-size="11" fill="#4a5560">' . self::e( self::num( $v ) ) . '</text>';
		}
		return self::frame( $h, $body );
	}
}
