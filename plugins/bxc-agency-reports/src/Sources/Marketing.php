<?php
namespace BXC\Reports\Sources;

use BXC\Reports\Sources as S;

defined( 'ABSPATH' ) || exit;

/**
 * Base común de EMMS, QR y URL: inventario de piezas + sesiones atribuidas medidas por DATA-VIEWER.
 * La suite no envía correos, no redirige QR ni acorta enlaces: aperturas, escaneos y clics no se miden
 * y se informan como «no disponible» (nunca se inventan).
 */
abstract class Marketing {
	abstract protected static function type(): \BXC\Core\Records\RecordType;

	/** Pares (utm_source, utm_campaign) de las URL finales de los registros. */
	protected static function utm_pairs( array $records ): array {
		$pairs = array();
		foreach ( $records as $r ) {
			$q = array();
			parse_str( (string) wp_parse_url( (string) ( $r['final_url'] ?? '' ), PHP_URL_QUERY ), $q );
			if ( ! empty( $q['utm_campaign'] ) ) {
				$pairs[ strtolower( (string) ( $q['utm_source'] ?? '' ) ) . '|' . strtolower( (string) $q['utm_campaign'] ) ] = array( (string) ( $q['utm_source'] ?? '' ), (string) $q['utm_campaign'] );
			}
		}
		return array_values( $pairs );
	}

	protected static function records( array $ctx ): array {
		$ids = S::scope_ids( static::type(), $ctx, true );
		return array_values( array_filter( array_map( array( static::type(), 'get' ), $ids ) ) );
	}

	/** KPI de sesiones atribuidas (DATA-VIEWER) o «no disponible» con el motivo. */
	protected static function attributed_kpi( array $records, array $ctx, string $label ): array {
		if ( ! bxc_core()->modules()->is_active( 'dataviewer' ) || ! user_can( (int) $ctx['user_id'], 'bxc_dataviewer_view' ) ) {
			return S::kpi( 'sessions', $label, null, 'int', null, 'unavailable', 'Requiere DATA-VIEWER con sitios conectados.' );
		}
		$pairs = self::utm_pairs( $records );
		if ( ! $pairs ) {
			return S::kpi( 'sessions', $label, null, 'int', null, 'unavailable', 'Las piezas no tienen utm_campaign.' );
		}
		$sites = DataViewer::sites( $ctx );
		if ( ! $sites ) {
			return S::kpi( 'sessions', $label, null, 'int', null, 'unavailable', 'No hay sitios conectados en el alcance.' );
		}
		$cur  = DataViewer::attributed( $sites, $pairs, $ctx['from'], $ctx['to'], (int) $ctx['user_id'] );
		$prev = $ctx['compare'] ? DataViewer::attributed( $sites, $pairs, $ctx['prev_from'], $ctx['prev_to'], (int) $ctx['user_id'] ) : null;
		return S::kpi( 'sessions', $label, $cur, 'int', null === $prev ? null : S::delta( $cur, $prev ), 'real', 'Sesiones con los UTM de las piezas, medidas en los sitios conectados.' );
	}

	protected static function in_period( ?string $date, array $ctx ): bool {
		return $date && $date >= $ctx['from'] && $date <= $ctx['to'];
	}
}
