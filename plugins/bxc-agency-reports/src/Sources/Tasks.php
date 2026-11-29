<?php
namespace BXC\Reports\Sources;

use BXC\Reports\Sources as S;

defined( 'ABSPATH' ) || exit;

/** TASKS: avance del trabajo en el alcance del informe. */
final class Tasks {
	public static function datasets(): array {
		return array(
			'tasks.progress' => array(
				'module'      => 'tasks',
				'label'       => 'Avance de tareas',
				'description' => 'Tareas completadas en el período, pendientes, vencidas y próximas entregas.',
				'cap'         => 'bxc_tasks_view',
				'indicators'  => array( 'completed' => 'Completadas en el período', 'pending' => 'Pendientes', 'overdue' => 'Vencidas', 'rate' => 'Cumplimiento' ),
				'displays'    => array( 'kpis', 'chart', 'table' ),
				'fetch'       => array( self::class, 'progress' ),
			),
		);
	}

	private static function where( array $ctx ): array {
		$w = array( "status <> 'archived'", 'parent_id = 0' );
		if ( ! empty( $ctx['campaign_id'] ) ) {
			$w[] = 'campaign_id = ' . (int) $ctx['campaign_id'];
		} elseif ( ! empty( $ctx['client_id'] ) ) {
			$w[] = 'client_id = ' . (int) $ctx['client_id'];
		}
		return $w;
	}

	public static function progress( array $ctx ): array {
		global $wpdb;
		$t     = $wpdb->prefix . 'bxc_tasks';
		$w     = implode( ' AND ', self::where( $ctx ) );
		$done  = static fn( $f, $to ) => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE $w AND status IN ('approved','done') AND completed_at BETWEEN %s AND %s", $f . ' 00:00:00', $to . ' 23:59:59' ) ); // phpcs:ignore
		$cur   = $done( $ctx['from'], $ctx['to'] );
		$prev  = $ctx['compare'] ? $done( $ctx['prev_from'], $ctx['prev_to'] ) : null;
		$today = \BXC\Tasks\Service::today();
		$open  = "status NOT IN ('approved','done','rejected')";
		$pend  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $w AND $open" ); // phpcs:ignore
		$over  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE $w AND $open AND due_date < %s", $today ) ); // phpcs:ignore
		// Cumplimiento: tareas con vencimiento en el período terminadas a tiempo.
		$due   = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) n, SUM(status IN ('approved','done') AND DATE(completed_at) <= due_date) ok FROM $t WHERE $w AND status <> 'rejected' AND due_date BETWEEN %s AND %s", $ctx['from'], min( $ctx['to'], $today ) ), ARRAY_A ); // phpcs:ignore
		$rate  = (int) $due['n'] ? round( 100 * (int) $due['ok'] / (int) $due['n'], 1 ) : null;
		$by    = $wpdb->get_results( "SELECT status, COUNT(*) n FROM $t WHERE $w GROUP BY status", ARRAY_A ); // phpcs:ignore
		$map   = array_column( $by ?: array(), 'n', 'status' );
		$labels = array();
		$values = array();
		foreach ( \BXC\Tasks\Service::STATUSES as $k => $label ) {
			if ( 'archived' !== $k ) {
				$labels[] = $label;
				$values[] = (int) ( $map[ $k ] ?? 0 );
			}
		}
		$rows = $wpdb->get_results( "SELECT title, status, priority, due_date, progress FROM $t WHERE $w AND $open ORDER BY (due_date IS NULL), due_date ASC LIMIT 15", ARRAY_A ); // phpcs:ignore
		$st   = \BXC\Tasks\Service::STATUSES;
		$pr   = \BXC\Tasks\Service::PRIORITIES;
		return array(
			'as_of' => gmdate( 'c' ),
			'kpis'  => array(
				S::kpi( 'completed', 'Completadas en el período', $cur, 'int', $prev === null ? null : S::delta( $cur, $prev ) ),
				S::kpi( 'pending', 'Pendientes', $pend ),
				S::kpi( 'overdue', 'Vencidas', $over, 'int', null, 'real', '', true ),
				S::kpi( 'rate', 'Cumplimiento de plazos', $rate, 'pct', null, null === $rate ? 'unavailable' : 'real', null === $rate ? 'Sin tareas con vencimiento en el período.' : 'Tareas con vencimiento en el período terminadas a tiempo.' ),
			),
			'chart' => array( 'type' => 'bars', 'title' => 'Tareas por estado', 'labels' => $labels, 'series' => array( array( 'name' => 'Tareas', 'values' => $values ) ) ),
			'table' => array(
				'title'   => 'Próximas entregas y pendientes',
				'columns' => array(
					array( 'key' => 'title', 'label' => 'Tarea' ),
					array( 'key' => 'status', 'label' => 'Estado' ),
					array( 'key' => 'priority', 'label' => 'Prioridad' ),
					array( 'key' => 'due_date', 'label' => 'Vence', 'format' => 'date' ),
					array( 'key' => 'progress', 'label' => 'Avance', 'align' => 'right', 'format' => 'pct0' ),
				),
				'rows'    => array_map( static fn( $r ) => array( 'title' => $r['title'], 'status' => $st[ $r['status'] ] ?? $r['status'], 'priority' => $pr[ $r['priority'] ] ?? $r['priority'], 'due_date' => $r['due_date'], 'progress' => (int) $r['progress'], '_flag' => $r['due_date'] && $r['due_date'] < $today ? 'critical' : '' ), $rows ?: array() ),
			),
		);
	}
}
