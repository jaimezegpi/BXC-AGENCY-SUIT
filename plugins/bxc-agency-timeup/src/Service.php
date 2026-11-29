<?php
namespace BXC\Timeup;

defined( 'ABSPATH' ) || exit;

/** Servicio `timeup.service`: ejecución, despacho programado, panel e informes. */
final class Service {
	/** Ejecuta un monitor y persiste el resultado. @return array|\WP_Error */
	public function run( int $id, bool $manual = false ): array|\WP_Error {
		$m = Module::type()->get( $id );
		if ( ! $m ) {
			return new \WP_Error( 'bxc_not_found', 'Monitor no encontrado.', array( 'status' => 404 ) );
		}
		if ( ! $manual && 'active' !== $m['status'] ) {
			return new \WP_Error( 'bxc_paused', 'El monitor no está activo.', array( 'status' => 409 ) );
		}
		// Un monitor no se ejecuta dos veces a la vez (despacho + ejecución manual).
		$lock = 'bxc_timeup_lock_' . $id;
		if ( get_transient( $lock ) ) {
			return new \WP_Error( 'bxc_busy', 'La inspección ya está en curso.', array( 'status' => 409 ) );
		}
		set_transient( $lock, 1, 3 * MINUTE_IN_SECONDS );
		try {
			$baseline = json_decode( (string) get_post_meta( $id, '_bxc_timeup_baseline', true ), true ) ?: array();
			$result   = Runner::run( $m, $baseline );
			$check_id = Repository::insert_check( $id, $result, $manual );
			$prev     = (string) get_post_meta( $id, '_bxc_timeup_state', true );
			$state    = 'active' === $m['status'] ? $result['state'] : 'paused';
			update_post_meta( $id, '_bxc_timeup_state', $state );
			update_post_meta( $id, '_bxc_timeup_last', Repository::now() );
			if ( 'active' === $m['status'] ) {
				update_post_meta( $id, '_bxc_timeup_next', time() + Checks::seconds( $m['frequency'] ) );
			}
			update_post_meta( $id, '_bxc_timeup_summary', wp_slash( wp_json_encode( array( 'state' => $result['state'], 'status_code' => $result['status_code'], 'response_ms' => $result['response_ms'], 'ssl_days' => $result['ssl_days'], 'message' => $result['message'], 'failed' => $result['failed'], 'check_id' => $check_id ) ) ) );
			if ( $result['baseline'] ) {
				update_post_meta( $id, '_bxc_timeup_baseline', wp_slash( wp_json_encode( $result['baseline'] ) ) );
			}
			if ( $prev && $prev !== $result['state'] && ! in_array( $prev, array( 'pending', 'paused' ), true ) ) {
				$sev = 'down' === $result['state'] ? 'critical' : ( 'degraded' === $result['state'] ? 'warning' : 'info' );
				Repository::event( $id, 'state', sprintf( 'Estado: %s → %s', Module::STATES[ $prev ] ?? $prev, Module::STATES[ $result['state'] ] ), array( 'from' => $prev, 'to' => $result['state'], 'message' => $result['message'] ), $sev );
			}
			foreach ( $result['changes'] as $c ) {
				Repository::event( $id, $c['kind'], $c['title'], $c['data'], 'unexpected' === $c['kind'] ? 'warning' : 'info' );
			}
			$streak = json_decode( (string) get_post_meta( $id, '_bxc_timeup_streak', true ), true ) ?: array();
			$streak = Alerts::evaluate( $m, $result, $streak );
			update_post_meta( $id, '_bxc_timeup_streak', wp_slash( wp_json_encode( $streak ) ) );
			bxc_core_service( 'summary' )->invalidate( Module::ID );
			bxc_core_service( 'events' )->emit( 'monitor.checked', array( 'id' => $id, 'state' => $result['state'], 'check_id' => $check_id ) );
			unset( $result['baseline'] );
			$result['check_id']   = $check_id;
			$result['checked_at'] = gmdate( 'c' );
			return $result;
		} finally {
			delete_transient( $lock );
		}
	}

	/**
	 * Despachador (cada minuto): encola los monitores vencidos respetando un máximo por ciclo.
	 * Avanza "próxima inspección" antes de encolar, para que un ciclo lento no duplique trabajo.
	 */
	public function dispatch( bool $inline = false ): int {
		global $wpdb;
		$max  = max( 1, (int) apply_filters( 'bxc_timeup_max_per_cycle', 25 ) );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, m.meta_value AS next FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} st ON st.post_id = p.ID AND st.meta_key = '_bxc_status' AND st.meta_value = 'active'
				LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_bxc_timeup_next'
				WHERE p.post_type = 'bxc_monitor' AND p.post_status <> 'trash'
				AND ( m.meta_value IS NULL OR CAST(m.meta_value AS UNSIGNED) <= %d )
				ORDER BY CAST(COALESCE(m.meta_value, 0) AS UNSIGNED) ASC LIMIT %d",
				time(),
				$max
			),
			ARRAY_A
		);
		$n = 0;
		foreach ( (array) $rows as $r ) {
			$id   = (int) $r['ID'];
			$freq = (string) ( Module::type()->get( $id )['frequency'] ?? '15m' );
			update_post_meta( $id, '_bxc_timeup_next', time() + Checks::seconds( $freq ) );
			if ( $inline ) {
				$this->run( $id );
			} else {
				bxc_core_service( 'scheduler' )->enqueue( 'timeup.check', array( 'id' => $id ) );
			}
			++$n;
		}
		return $n;
	}

	/** Prueba una configuración sin guardar (botón "Probar ahora" del editor). */
	public function preview( array $input ): array|\WP_Error {
		$d = Module::validate(
			array(
				'url'       => (string) ( $input['url'] ?? '' ),
				'frequency' => '1h',
				'checks'    => $input['checks'] ?? array(),
				'config'    => $input['config'] ?? array(),
				'alerts'    => array(),
			),
			null
		);
		if ( is_wp_error( $d ) ) {
			return $d;
		}
		$r = Runner::run( $d );
		unset( $r['baseline'], $r['changes'] );
		return $r;
	}

	/** @return int[] Monitores visibles (no archivados). */
	private function monitor_ids( int $client = 0 ): array {
		$mq   = array( array( 'key' => '_bxc_status', 'value' => array( 'active', 'paused' ), 'compare' => 'IN' ) );
		if ( $client ) {
			$mq[] = array( 'key' => '_bxc_client_id', 'value' => $client );
		}
		$args = array( 'post_type' => 'bxc_monitor', 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => 1000, 'orderby' => 'title', 'order' => 'ASC', 'meta_query' => $mq ); // phpcs:ignore
		return array_map( 'intval', get_posts( $args ) );
	}

	/** Panel de comando. */
	public function overview( int $client = 0 ): array {
		$ids      = $this->monitor_ids( $client );
		$stats30  = Repository::stats( $ids, 30 );
		$stats1   = Repository::stats( $ids, 1 );
		$recent   = Repository::recent_states( array_slice( $ids, 0, 200 ), 30 );
		$monitors = array();
		$names    = array();
		$clients  = array();
		$count    = array( 'total' => count( $ids ), 'up' => 0, 'degraded' => 0, 'down' => 0, 'paused' => 0, 'pending' => 0 );
		foreach ( $ids as $id ) {
			$m             = Module::type()->get( $id );
			$names[ $id ]  = $m['name'];
			++$count[ $m['state'] ];
			$monitors[] = array(
				'id'            => $id,
				'name'          => $m['name'],
				'url'           => $m['url'],
				'client_id'     => $m['client_id'],
				'client_name'   => $m['client_id'] ? ( $clients[ $m['client_id'] ] ??= (string) ( bxc_core_service( 'clients' )->get( $m['client_id'] )['trade_name'] ?? '' ) ) : '',
				'status'        => $m['status'],
				'state'         => $m['state'],
				'frequency'     => $m['frequency_label'],
				'last_check_at' => $m['last_check_at'],
				'next_check_at' => $m['next_check_at'],
				'last'          => $m['last'],
				'availability'  => $stats30[ $id ]['availability'] ?? null,
				'avg_ms'        => $stats1[ $id ]['avg_ms'] ?? ( $stats30[ $id ]['avg_ms'] ?? null ),
				'recent'        => $recent[ $id ] ?? array(),
				'open_incidents' => Repository::count_open( null, array( $id ) ),
			);
		}
		$weights  = array_sum( array_map( static fn( $s ) => $s['checks'], $stats30 ) );
		$avail    = $weights ? round( array_sum( array_map( static fn( $s ) => ( $s['availability'] ?? 0 ) * $s['checks'], $stats30 ) ) / $weights, 2 ) : null;
		$t1       = array_filter( $stats1, static fn( $s ) => null !== $s['avg_ms'] );
		$avg_ms   = $t1 ? (int) round( array_sum( array_column( $t1, 'avg_ms' ) ) / count( $t1 ) ) : null;
		$latest   = array_map( static fn( $c ) => $c + array( 'monitor_name' => $names[ $c['monitor_id'] ] ?? '#' . $c['monitor_id'] ), Repository::latest( 12, $ids ) );
		$upcoming = array_values( array_filter( $monitors, static fn( $m ) => 'active' === $m['status'] ) );
		usort( $upcoming, static fn( $a, $b ) => strcmp( (string) $a['next_check_at'], (string) $b['next_check_at'] ) );
		[ $incidents ] = Repository::incidents( array( 'status' => 'open', 'ids' => $ids ?: array( 0 ) ), 10, 0 );
		foreach ( $incidents as &$i ) {
			$i['monitor_name'] = $names[ $i['monitor_id'] ] ?? '#' . $i['monitor_id'];
		}
		return array(
			'kpis'      => array(
				'monitored'       => $count['total'] - $count['paused'],
				'up'              => $count['up'],
				'problems'        => $count['down'] + $count['degraded'],
				'down'            => $count['down'],
				'degraded'        => $count['degraded'],
				'paused'          => $count['paused'],
				'pending'         => $count['pending'],
				'critical_alerts' => Repository::count_open( 'critical', $ids ),
				'open_incidents'  => Repository::count_open( null, $ids ),
				'avg_ms_24h'      => $avg_ms,
				'availability_30d' => $avail,
			),
			'monitors'  => $monitors,
			'latest'    => $latest,
			'upcoming'  => array_slice( array_map( static fn( $m ) => array( 'id' => $m['id'], 'name' => $m['name'], 'next_check_at' => $m['next_check_at'], 'frequency' => $m['frequency'] ), $upcoming ), 0, 8 ),
			'evolution' => Repository::daily( $ids ?: array( 0 ), gmdate( 'Y-m-d', time() - 29 * DAY_IN_SECONDS ) ),
			'incidents' => $incidents,
			'generated_at' => gmdate( 'c' ),
		);
	}

	/** Informe de un monitor. */
	public function report( int $id, int $days = 30 ): array|\WP_Error {
		$m = Module::type()->get( $id );
		if ( ! $m ) {
			return new \WP_Error( 'bxc_not_found', 'Monitor no encontrado.', array( 'status' => 404 ) );
		}
		$days    = in_array( $days, array( 1, 7, 30, 90 ), true ) ? $days : 30;
		$periods = array();
		foreach ( array( 1, 7, 30, 90 ) as $d ) {
			$periods[ $d ] = Repository::stats( array( $id ), $d )[ $id ] ?? array( 'availability' => null, 'avg_ms' => null, 'checks' => 0 );
		}
		[ $rows ] = Repository::checks( $id, array(), 1, 0 );
		$last     = $rows[0] ?? null;
		[ $incidents ] = Repository::incidents( array( 'monitor_id' => $id ), 20, 0 );
		[ $changes ]   = Repository::events( $id, array( 'content', 'html', 'unexpected' ), 20, 0 );
		[ $events ]    = Repository::events( $id, array(), 30, 0 );
		[ $errors, $err_total ] = Repository::checks( $id, array( 'state' => 'problems' ), 20, 0 );
		return array(
			'monitor'   => $m,
			'days'      => $days,
			'periods'   => $periods,
			'series'    => Repository::series( $id, $days ),
			'daily'     => Repository::daily( array( $id ), gmdate( 'Y-m-d', time() - ( max( 30, $days ) - 1 ) * DAY_IN_SECONDS ) ),
			'last'      => $last,
			'ssl'       => $last['results']['ssl']['data'] ?? null,
			'incidents' => $incidents,
			'changes'   => $changes,
			'events'    => $events,
			'errors'    => array( 'items' => array_map( static fn( $e ) => array_diff_key( $e, array( 'results' => 1 ) ), $errors ), 'total' => $err_total ),
		);
	}

	/** Crea una tarea de revisión técnica en TASKS a partir de un incidente. */
	public function create_task( int $incident_id ): array|\WP_Error {
		if ( ! bxc_core()->modules()->is_active( 'tasks' ) ) {
			return new \WP_Error( 'bxc_tasks_off', 'El módulo de tareas no está activo.', array( 'status' => 400 ) );
		}
		$i = Repository::incident( $incident_id );
		if ( ! $i ) {
			return new \WP_Error( 'bxc_not_found', 'Incidente no encontrado.', array( 'status' => 404 ) );
		}
		if ( $i['task_id'] ) {
			return new \WP_Error( 'bxc_exists', 'Este incidente ya tiene una tarea asociada.', array( 'status' => 409, 'task_id' => $i['task_id'] ) );
		}
		$m   = Module::type()->get( $i['monitor_id'] );
		$tid = bxc_core_service( 'tasks.service' )->create(
			array(
				'title'         => 'Revisión técnica: ' . $i['title'],
				'description'   => $i['message'] . "\n\nURL: " . ( $m['url'] ?? '' ) . "\nInicio del incidente: " . $i['started_at'],
				'priority'      => 'critical' === $i['severity'] ? 'urgent' : 'high',
				'owner_id'      => get_current_user_id(),
				'client_id'     => (int) ( $m['client_id'] ?? 0 ),
				'campaign_id'   => (int) ( $m['campaign_id'] ?? 0 ),
				'origin_module' => Module::ID,
				'origin_id'     => $i['monitor_id'],
				'due_date'      => wp_date( 'Y-m-d' ),
				'tags'          => array( 'timeup', 'incidente' ),
			)
		);
		if ( is_wp_error( $tid ) ) {
			return $tid;
		}
		Repository::update_incident( $incident_id, array( 'task_id' => $tid ) );
		Repository::event( $i['monitor_id'], 'task', 'Tarea de revisión creada', array( 'task_id' => $tid, 'incident_id' => $incident_id ) );
		return Repository::incident( $incident_id );
	}
}
