<?php
namespace BXC\Reports;

defined( 'ABSPATH' ) || exit;

/** Resumen ejecutivo automático a partir de los datos congelados (sin inventar valores). */
final class Summary {
	/** Reglas de alerta: fuente.indicador => [condición, mensaje]. */
	private static function rules(): array {
		return array(
			'timeup.availability.availability' => array( static fn( $v ) => $v < 99.5, static fn( $v ) => 'Disponibilidad de ' . Format::value( $v, 'pct2' ) . ', bajo el objetivo de 99,5 %.' ),
			'timeup.incidents.critical'        => array( static fn( $v ) => $v > 0, static fn( $v ) => Format::n( $v ) . ' incidente(s) crítico(s) en el período.' ),
			'tasks.progress.overdue'           => array( static fn( $v ) => $v > 0, static fn( $v ) => Format::n( $v ) . ' tarea(s) vencida(s) sin terminar.' ),
			'url.summary.errors'               => array( static fn( $v ) => $v > 0, static fn( $v ) => Format::n( $v ) . ' enlace(s) de campaña con error de verificación.' ),
			'dataviewer.activity.critical'     => array( static fn( $v ) => $v > 0, static fn( $v ) => Format::n( $v ) . ' evento(s) crítico(s) de actividad en los sitios.' ),
			'dataviewer.activity.failed'       => array( static fn( $v ) => $v >= 20, static fn( $v ) => Format::n( $v ) . ' intentos de acceso fallidos.' ),
		);
	}

	public static function build( array $sections ): array {
		$hi    = array();
		$al    = array();
		$miss  = array();
		$rules = self::rules();
		$seen  = array();
		foreach ( $sections as $s ) {
			if ( 'data' !== $s['type'] || ! empty( $s['hidden'] ) || isset( $seen[ $s['source'] ] ) ) {
				continue;
			}
			$seen[ $s['source'] ] = 1;
			$r                    = $s['result'] ?? null;
			if ( ! $r || 'unavailable' === $r['status'] ) {
				$miss[] = $s['title'] ?: ( $r['label'] ?? $s['source'] );
				continue;
			}
			$count = 0;
			foreach ( $r['kpis'] as $k ) {
				if ( 'unavailable' === $k['status'] || null === $k['value'] ) {
					continue;
				}
				$rk = $s['source'] . '.' . $k['key'];
				if ( isset( $rules[ $rk ] ) && is_numeric( $k['value'] ) && ( $rules[ $rk ][0] )( (float) $k['value'] ) ) {
					$al[] = ( $rules[ $rk ][1] )( (float) $k['value'] );
				}
				if ( $count >= 2 || 'text' === $k['format'] ) {
					continue;
				}
				++$count;
				$txt = $k['label'] . ': ' . ( 'estimate' === $k['status'] ? '≈ ' : '' ) . Format::value( $k['value'], $k['format'] );
				$d   = Format::delta( $k['delta'], (bool) $k['inverse'], (string) ( $k['delta_unit'] ?? '%' ) );
				if ( $d['text'] ) {
					$txt .= ' (' . $d['text'] . ' respecto al período anterior)';
				}
				$hi[] = $txt . '.';
			}
			if ( 'partial' === $r['status'] && str_starts_with( (string) $r['note'], 'Datos posiblemente incompletos' ) ) {
				$al[] = $r['note'];
			}
		}
		return array( 'highlights' => array_slice( $hi, 0, 12 ), 'alerts' => array_values( array_unique( $al ) ), 'missing' => $miss );
	}

	public static function intro( array $snap ): string {
		$scope = ! empty( $snap['campaign']['name'] ) ? 'de la campaña «' . $snap['campaign']['name'] . '»' : ( ! empty( $snap['client']['name'] ) ? 'del cliente ' . $snap['client']['name'] : 'de la agencia' );
		return sprintf( 'Resultados %s en el período %s%s.', $scope, $snap['period']['label'], $snap['period']['compare'] ? ', comparados con el período anterior de igual duración' : '' );
	}
}
