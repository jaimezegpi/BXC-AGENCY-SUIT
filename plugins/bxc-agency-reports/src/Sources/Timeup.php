<?php
namespace BXC\Reports\Sources;

use BXC\Reports\Sources as S;

defined( 'ABSPATH' ) || exit;

/** TIMEUP: disponibilidad, tiempos de respuesta e incidentes (agregados diarios y tabla de incidentes). */
final class Timeup {
	public static function datasets(): array {
		return array(
			'timeup.availability' => array(
				'module'      => 'timeup',
				'label'       => 'Disponibilidad y rendimiento',
				'description' => 'Disponibilidad, tiempo medio de respuesta, caída estimada y detalle por monitor.',
				'cap'         => 'bxc_timeup_view',
				'indicators'  => array( 'availability' => 'Disponibilidad', 'avg_ms' => 'Tiempo medio de respuesta', 'downtime' => 'Tiempo sin servicio', 'checks' => 'Inspecciones' ),
				'displays'    => array( 'kpis', 'chart', 'table' ),
				'fetch'       => array( self::class, 'availability' ),
			),
			'timeup.incidents'    => array(
				'module'      => 'timeup',
				'label'       => 'Incidentes',
				'description' => 'Incidentes abiertos en el período, gravedad y tiempo de resolución.',
				'cap'         => 'bxc_timeup_view',
				'indicators'  => array( 'opened' => 'Incidentes', 'critical' => 'Críticos', 'resolved' => 'Resueltos', 'mttr' => 'Tiempo medio de resolución' ),
				'displays'    => array( 'kpis', 'table' ),
				'fetch'       => array( self::class, 'incidents' ),
			),
		);
	}

	private static function t( string $n ): string {
		global $wpdb;
		return $wpdb->prefix . 'bxc_timeup_' . $n;
	}

	private static function ids( array $ctx ): array {
		return S::scope_ids( \BXC\Timeup\Module::type(), $ctx, false );
	}

	private static function totals( array $ids, string $from, string $to ): array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT COALESCE(SUM(checks),0) checks, COALESCE(SUM(down),0) down, COALESCE(SUM(degraded),0) degraded, COALESCE(SUM(sum_ms),0) sum_ms, COALESCE(SUM(timed),0) timed FROM ' . self::t( 'daily' ) . ' WHERE monitor_id IN (' . implode( ',', $ids ?: array( 0 ) ) . ') AND day BETWEEN %s AND %s', $from, $to ), ARRAY_A ); // phpcs:ignore
		$r = array_map( 'intval', (array) $r );
		return array(
			'checks'       => $r['checks'],
			'down'         => $r['down'],
			'degraded'     => $r['degraded'],
			'availability' => $r['checks'] ? round( 100 * ( $r['checks'] - $r['down'] ) / $r['checks'], 2 ) : null,
			'avg_ms'       => $r['timed'] ? (int) round( $r['sum_ms'] / $r['timed'] ) : null,
		);
	}

	/** Minutos sin servicio estimados: inspecciones caídas × intervalo del monitor. */
	private static function downtime( array $ids, string $from, string $to ): int {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT monitor_id, SUM(down) d FROM ' . self::t( 'daily' ) . ' WHERE monitor_id IN (' . implode( ',', $ids ?: array( 0 ) ) . ') AND day BETWEEN %s AND %s GROUP BY monitor_id', $from, $to ), ARRAY_A ); // phpcs:ignore
		$sec  = 0;
		foreach ( $rows ?: array() as $r ) {
			$f    = (string) ( \BXC\Timeup\Module::type()->get( (int) $r['monitor_id'] )['frequency'] ?? '15m' );
			$sec += (int) $r['d'] * (int) ( \BXC\Timeup\Checks::FREQUENCIES[ $f ][1] ?? 900 );
		}
		return (int) round( $sec / 60 );
	}

	public static function availability( array $ctx ): array {
		global $wpdb;
		$ids = self::ids( $ctx );
		if ( ! $ids ) {
			return S::unavailable( 'No hay monitores ' . S::scope_label( $ctx ) . '.' );
		}
		$cur  = self::totals( $ids, $ctx['from'], $ctx['to'] );
		$prev = $ctx['compare'] ? self::totals( $ids, $ctx['prev_from'], $ctx['prev_to'] ) : null;
		if ( ! $cur['checks'] ) {
			return S::unavailable( 'Sin inspecciones registradas en el período.' );
		}
		$down  = self::downtime( $ids, $ctx['from'], $ctx['to'] );
		$daily = $wpdb->get_results( $wpdb->prepare( 'SELECT day, SUM(checks) c, SUM(down) d, SUM(sum_ms) s, SUM(timed) t FROM ' . self::t( 'daily' ) . ' WHERE monitor_id IN (' . implode( ',', $ids ) . ') AND day BETWEEN %s AND %s GROUP BY day', $ctx['from'], $ctx['to'] ), ARRAY_A ); // phpcs:ignore
		$map   = array_column( $daily ?: array(), null, 'day' );
		$days  = S::days( $ctx['from'], $ctx['to'] );
		$av    = array();
		$ms    = array();
		foreach ( $days as $d ) {
			$r    = $map[ $d ] ?? null;
			$av[] = $r && $r['c'] ? round( 100 * ( $r['c'] - $r['d'] ) / $r['c'], 2 ) : null;
			$ms[] = $r && $r['t'] ? (int) round( $r['s'] / $r['t'] ) : null;
		}
		$rows = array();
		foreach ( $ids as $id ) {
			$m = \BXC\Timeup\Module::type()->get( $id );
			$s = self::totals( array( $id ), $ctx['from'], $ctx['to'] );
			$i = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'incidents' ) . ' WHERE monitor_id = %d AND started_at BETWEEN %s AND %s', $id, $ctx['from'] . ' 00:00:00', $ctx['to'] . ' 23:59:59' ) ); // phpcs:ignore
			$rows[] = array( 'name' => $m['name'], 'url' => $m['url'], 'availability' => $s['availability'], 'avg_ms' => $s['avg_ms'], 'checks' => $s['checks'], 'incidents' => $i, '_flag' => null !== $s['availability'] && $s['availability'] < 99 ? 'critical' : ( $i ? 'warning' : '' ) );
		}
		usort( $rows, static fn( $a, $b ) => ( $a['availability'] ?? 101 ) <=> ( $b['availability'] ?? 101 ) );
		$last = $wpdb->get_var( 'SELECT MAX(checked_at) FROM ' . self::t( 'checks' ) . ' WHERE monitor_id IN (' . implode( ',', $ids ) . ')' ); // phpcs:ignore
		return array(
			'as_of' => $last ? mysql2date( 'c', $last, false ) : null,
			'kpis'  => array(
				S::kpi( 'availability', 'Disponibilidad', $cur['availability'], 'pct2', $prev && null !== $prev['availability'] ? round( $cur['availability'] - $prev['availability'], 2 ) : null, 'real', '', false ) + array( 'delta_unit' => 'pp' ),
				S::kpi( 'avg_ms', 'Tiempo medio de respuesta', $cur['avg_ms'], 'ms', $prev ? S::delta( $cur['avg_ms'], $prev['avg_ms'] ) : null, null === $cur['avg_ms'] ? 'unavailable' : 'real', '', true ),
				S::kpi( 'downtime', 'Tiempo sin servicio', $down, 'minutes', null, 'estimate', 'Estimado: inspecciones fallidas × intervalo de inspección.', true ),
				S::kpi( 'checks', 'Inspecciones', $cur['checks'] ),
			),
			'chart' => array(
				'type'   => 'line',
				'title'  => 'Disponibilidad diaria (%)',
				'labels' => $days,
				'series' => array( array( 'name' => 'Disponibilidad', 'values' => $av ) ),
				'min'    => min( 90, (float) min( array_filter( $av, 'is_numeric' ) ?: array( 100 ) ) ),
				'max'    => 100,
				'unit'   => '%',
			),
			'chart2' => array( 'type' => 'line', 'title' => 'Tiempo medio de respuesta (ms)', 'labels' => $days, 'series' => array( array( 'name' => 'ms', 'values' => $ms ) ), 'unit' => 'ms' ),
			'table' => array(
				'title'   => 'Detalle por monitor',
				'columns' => array(
					array( 'key' => 'name', 'label' => 'Monitor' ),
					array( 'key' => 'availability', 'label' => 'Disponibilidad', 'align' => 'right', 'format' => 'pct2' ),
					array( 'key' => 'avg_ms', 'label' => 'Tiempo medio', 'align' => 'right', 'format' => 'ms' ),
					array( 'key' => 'checks', 'label' => 'Inspecciones', 'align' => 'right', 'format' => 'int' ),
					array( 'key' => 'incidents', 'label' => 'Incidentes', 'align' => 'right', 'format' => 'int' ),
				),
				'rows'    => $rows,
			),
		);
	}

	public static function incidents( array $ctx ): array {
		global $wpdb;
		$ids = self::ids( $ctx );
		if ( ! $ids ) {
			return S::unavailable( 'No hay monitores ' . S::scope_label( $ctx ) . '.' );
		}
		$in   = implode( ',', $ids );
		$cnt  = static fn( $f, $to ) => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'incidents' ) . " WHERE monitor_id IN ($in) AND started_at BETWEEN %s AND %s", $f . ' 00:00:00', $to . ' 23:59:59' ) ); // phpcs:ignore
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'incidents' ) . " WHERE monitor_id IN ($in) AND started_at BETWEEN %s AND %s ORDER BY started_at DESC LIMIT 200", $ctx['from'] . ' 00:00:00', $ctx['to'] . ' 23:59:59' ), ARRAY_A ); // phpcs:ignore
		$rows = array_map( array( \BXC\Timeup\Repository::class, 'incident_row' ), $rows ?: array() );
		$res  = array_filter( $rows, static fn( $r ) => 'resolved' === $r['status'] );
		$mttr = $res ? (int) round( array_sum( array_column( $res, 'duration_s' ) ) / count( $res ) / 60 ) : null;
		$cur  = count( $rows );
		$prev = $ctx['compare'] ? $cnt( $ctx['prev_from'], $ctx['prev_to'] ) : null;
		$sev  = array( 'critical' => 'Crítico', 'warning' => 'Advertencia', 'info' => 'Información' );
		$names = array();
		return array(
			'as_of' => gmdate( 'c' ),
			'kpis'  => array(
				S::kpi( 'opened', 'Incidentes', $cur, 'int', null === $prev ? null : S::delta( $cur, $prev ), 'real', '', true ),
				S::kpi( 'critical', 'Críticos', count( array_filter( $rows, static fn( $r ) => 'critical' === $r['severity'] ) ), 'int', null, 'real', '', true ),
				S::kpi( 'resolved', 'Resueltos', count( $res ) ),
				S::kpi( 'mttr', 'Tiempo medio de resolución', $mttr, 'minutes', null, null === $mttr ? 'unavailable' : 'real', null === $mttr ? 'Sin incidentes resueltos en el período.' : '', true ),
			),
			'table' => array(
				'title'   => 'Incidentes del período',
				'columns' => array(
					array( 'key' => 'started', 'label' => 'Inicio', 'format' => 'datetime' ),
					array( 'key' => 'monitor', 'label' => 'Monitor' ),
					array( 'key' => 'title', 'label' => 'Incidente' ),
					array( 'key' => 'severity', 'label' => 'Gravedad' ),
					array( 'key' => 'duration', 'label' => 'Duración', 'align' => 'right', 'format' => 'minutes' ),
					array( 'key' => 'status', 'label' => 'Estado' ),
				),
				'rows'    => array_map(
					static function ( $r ) use ( &$names, $sev ) {
						$names[ $r['monitor_id'] ] ??= (string) ( \BXC\Timeup\Module::type()->get( $r['monitor_id'] )['name'] ?? '#' . $r['monitor_id'] );
						return array( 'started' => $r['started_at'], 'monitor' => $names[ $r['monitor_id'] ], 'title' => $r['title'], 'severity' => $sev[ $r['severity'] ] ?? $r['severity'], 'duration' => (int) round( $r['duration_s'] / 60 ), 'status' => 'open' === $r['status'] ? 'Abierto' : 'Resuelto', '_flag' => 'critical' === $r['severity'] ? 'critical' : '' );
					},
					array_slice( $rows, 0, 50 )
				),
			),
		);
	}
}
