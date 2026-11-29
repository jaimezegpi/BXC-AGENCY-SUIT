<?php
namespace BXC\Timeup;

defined( 'ABSPATH' ) || exit;

/** Acceso a las tablas de TIMEUP (consultas preparadas, limitadas e indexadas). */
final class Repository {
	public const RETENTION_DAYS = 90;   // Detalle: máximo tres meses.
	public const DAILY_DAYS     = 400;  // Agregados diarios para tendencias.

	private static function t( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'bxc_timeup_' . $name;
	}

	public static function now(): string {
		return current_time( 'mysql', true );
	}

	/* ---------------------------------------------------------------- Inspecciones */

	public static function insert_check( int $monitor_id, array $r, bool $manual = false, ?string $at = null ): int {
		global $wpdb;
		$slim = array();
		foreach ( $r['results'] as $k => $v ) {
			$data = $v['data'];
			unset( $data['text'], $data['found_raw'] );
			$slim[ $k ] = array( 'state' => $v['state'], 'message' => mb_substr( (string) $v['message'], 0, 400 ), 'data' => $data );
		}
		$at = $at ?? self::now();
		$wpdb->insert(
			self::t( 'checks' ),
			array(
				'monitor_id'  => $monitor_id,
				'checked_at'  => $at,
				'state'       => $r['state'],
				'status_code' => (int) $r['status_code'],
				'response_ms' => (int) $r['response_ms'],
				'ssl_days'    => $r['ssl_days'],
				'failed'      => mb_substr( implode( ',', $r['failed'] ), 0, 255 ),
				'message'     => mb_substr( (string) $r['message'], 0, 255 ),
				'results'     => wp_json_encode( $slim ),
				'manual'      => $manual ? 1 : 0,
			)
		);
		$id = (int) $wpdb->insert_id; // Antes del upsert diario, que reinicia insert_id.
		self::upsert_daily( $monitor_id, substr( $at, 0, 10 ), $r['state'], (int) $r['response_ms'], (int) $r['status_code'] > 0 );
		return $id;
	}

	public static function upsert_daily( int $monitor_id, string $day, string $state, int $ms, bool $timed ): void {
		global $wpdb;
		$t   = self::t( 'daily' );
		$up  = 'up' === $state ? 1 : 0;
		$dg  = 'degraded' === $state ? 1 : 0;
		$dn  = 'down' === $state ? 1 : 0;
		$tm  = $timed ? 1 : 0;
		$sum = $timed ? $ms : 0;
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO $t (monitor_id, day, checks, up, degraded, down, sum_ms, timed, min_ms, max_ms) VALUES (%d, %s, 1, %d, %d, %d, %d, %d, %d, %d)
				ON DUPLICATE KEY UPDATE checks = checks + 1, up = up + VALUES(up), degraded = degraded + VALUES(degraded), down = down + VALUES(down),
				sum_ms = sum_ms + VALUES(sum_ms), timed = timed + VALUES(timed),
				min_ms = IF(VALUES(timed) = 1, IF(min_ms = 0, VALUES(min_ms), LEAST(min_ms, VALUES(min_ms))), min_ms),
				max_ms = GREATEST(max_ms, VALUES(max_ms))", // phpcs:ignore
				$monitor_id, $day, $up, $dg, $dn, $sum, $tm, $timed ? $ms : 0, $timed ? $ms : 0
			)
		);
	}

	/** @return array{0:array,1:int} */
	public static function checks( int $monitor_id, array $f, int $limit, int $offset ): array {
		global $wpdb;
		$t     = self::t( 'checks' );
		$where = $wpdb->prepare( 'monitor_id = %d', $monitor_id );
		if ( ! empty( $f['state'] ) && in_array( $f['state'], array( 'up', 'degraded', 'down', 'problems' ), true ) ) {
			$where .= 'problems' === $f['state'] ? " AND state <> 'up'" : $wpdb->prepare( ' AND state = %s', $f['state'] );
		}
		if ( ! empty( $f['from'] ) ) {
			$where .= $wpdb->prepare( ' AND checked_at >= %s', $f['from'] );
		}
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $where" ); // phpcs:ignore
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE $where ORDER BY checked_at DESC, id DESC LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A ); // phpcs:ignore
		return array( array_map( array( self::class, 'check_row' ), $rows ?: array() ), $total );
	}

	public static function check_row( array $r, bool $with_results = true ): array {
		return array(
			'id'          => (int) $r['id'],
			'monitor_id'  => (int) $r['monitor_id'],
			'checked_at'  => mysql2date( 'c', $r['checked_at'], false ),
			'state'       => $r['state'],
			'status_code' => (int) $r['status_code'],
			'response_ms' => (int) $r['response_ms'],
			'ssl_days'    => null === $r['ssl_days'] ? null : (int) $r['ssl_days'],
			'failed'      => '' === $r['failed'] ? array() : explode( ',', $r['failed'] ),
			'message'     => $r['message'],
			'manual'      => (bool) $r['manual'],
			'results'     => $with_results ? ( json_decode( (string) $r['results'], true ) ?: array() ) : null,
		);
	}

	/** Serie de tiempos: detalle si el rango es corto, agregados diarios si es largo. */
	public static function series( int $monitor_id, int $days ): array {
		global $wpdb;
		$from = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		if ( $days <= 7 ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT checked_at, state, response_ms, status_code FROM ' . self::t( 'checks' ) . ' WHERE monitor_id = %d AND checked_at >= %s ORDER BY checked_at ASC LIMIT 2100', $monitor_id, $from ), ARRAY_A ); // phpcs:ignore
			return array(
				'granularity' => 'check',
				'points'      => array_map( static fn( $r ) => array( 't' => mysql2date( 'c', $r['checked_at'], false ), 'state' => $r['state'], 'ms' => $r['status_code'] > 0 ? (int) $r['response_ms'] : null ), $rows ?: array() ),
			);
		}
		$rows = self::daily( array( $monitor_id ), gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS ) );
		return array( 'granularity' => 'day', 'points' => array_map( static fn( $r ) => array( 't' => $r['day'], 'ms' => $r['avg_ms'], 'availability' => $r['availability'], 'checks' => $r['checks'] ), $rows ) );
	}

	/** @param int[]|null $ids */
	public static function daily( ?array $ids, string $from_day ): array {
		global $wpdb;
		$t     = self::t( 'daily' );
		$where = $wpdb->prepare( 'day >= %s', $from_day );
		if ( null !== $ids ) {
			$ids = array_map( 'intval', $ids ) ?: array( 0 );
			$where .= ' AND monitor_id IN (' . implode( ',', $ids ) . ')';
		}
		$rows = $wpdb->get_results( "SELECT day, SUM(checks) checks, SUM(up) up, SUM(degraded) degraded, SUM(down) down, SUM(sum_ms) sum_ms, SUM(timed) timed FROM $t WHERE $where GROUP BY day ORDER BY day ASC", ARRAY_A ); // phpcs:ignore
		return array_map(
			static fn( $r ) => array(
				'day'          => $r['day'],
				'checks'       => (int) $r['checks'],
				'up'           => (int) $r['up'],
				'degraded'     => (int) $r['degraded'],
				'down'         => (int) $r['down'],
				'avg_ms'       => $r['timed'] ? (int) round( $r['sum_ms'] / $r['timed'] ) : null,
				'availability' => $r['checks'] ? round( 100 * ( $r['checks'] - $r['down'] ) / $r['checks'], 2 ) : null,
			),
			$rows ?: array()
		);
	}

	/** Disponibilidad y tiempo medio por monitor en N días. @return array<int,array{availability:?float,avg_ms:?int,checks:int}> */
	public static function stats( array $ids, int $days ): array {
		global $wpdb;
		$ids = array_map( 'intval', $ids );
		if ( ! $ids ) {
			return array();
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT monitor_id, SUM(checks) checks, SUM(down) down, SUM(sum_ms) sum_ms, SUM(timed) timed FROM ' . self::t( 'daily' ) . ' WHERE day >= %s AND monitor_id IN (' . implode( ',', $ids ) . ') GROUP BY monitor_id', gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore
		$out  = array();
		foreach ( $rows ?: array() as $r ) {
			$out[ (int) $r['monitor_id'] ] = array(
				'availability' => $r['checks'] ? round( 100 * ( $r['checks'] - $r['down'] ) / $r['checks'], 2 ) : null,
				'avg_ms'       => $r['timed'] ? (int) round( $r['sum_ms'] / $r['timed'] ) : null,
				'checks'       => (int) $r['checks'],
			);
		}
		return $out;
	}

	/** Últimas N inspecciones de todos los monitores (para el panel). */
	public static function latest( int $limit, ?array $ids = null ): array {
		global $wpdb;
		$where = '1=1';
		if ( null !== $ids ) {
			$where = 'monitor_id IN (' . implode( ',', array_map( 'intval', $ids ) ?: array( 0 ) ) . ')';
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'checks' ) . " WHERE $where ORDER BY checked_at DESC, id DESC LIMIT %d", $limit ), ARRAY_A ); // phpcs:ignore
		return array_map( static fn( $r ) => self::check_row( $r, false ), $rows ?: array() );
	}

	/** Últimos N estados de un monitor (para la barra de disponibilidad). */
	public static function recent_states( array $ids, int $n ): array {
		global $wpdb;
		$out = array();
		foreach ( array_map( 'intval', $ids ) as $id ) {
			$out[ $id ] = array_reverse( $wpdb->get_col( $wpdb->prepare( 'SELECT state FROM ' . self::t( 'checks' ) . ' WHERE monitor_id = %d ORDER BY checked_at DESC, id DESC LIMIT %d', $id, $n ) ) ); // phpcs:ignore
		}
		return $out;
	}

	/* ---------------------------------------------------------------- Eventos */

	public static function event( int $monitor_id, string $kind, string $title, array $data = array(), string $severity = 'info' ): int {
		global $wpdb;
		$wpdb->insert( self::t( 'events' ), array( 'monitor_id' => $monitor_id, 'kind' => $kind, 'severity' => $severity, 'title' => mb_substr( $title, 0, 255 ), 'data' => wp_json_encode( $data ), 'created_at' => self::now() ) );
		return (int) $wpdb->insert_id;
	}

	/** @return array{0:array,1:int} */
	public static function events( int $monitor_id, array $kinds, int $limit, int $offset ): array {
		global $wpdb;
		$t     = self::t( 'events' );
		$where = $wpdb->prepare( 'monitor_id = %d', $monitor_id );
		if ( $kinds ) {
			$where .= ' AND kind IN (' . implode( ',', array_map( static fn( $k ) => $wpdb->prepare( '%s', $k ), $kinds ) ) . ')';
		}
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $where" ); // phpcs:ignore
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE $where ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A ); // phpcs:ignore
		return array(
			array_map( static fn( $r ) => array( 'id' => (int) $r['id'], 'kind' => $r['kind'], 'severity' => $r['severity'], 'title' => $r['title'], 'data' => json_decode( (string) $r['data'], true ) ?: array(), 'created_at' => mysql2date( 'c', $r['created_at'], false ) ), $rows ?: array() ),
			$total,
		);
	}

	/* ---------------------------------------------------------------- Incidentes */

	public static function open_incident( int $monitor_id, string $key ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'incidents' ) . " WHERE monitor_id = %d AND check_key = %s AND status = 'open' ORDER BY id DESC LIMIT 1", $monitor_id, $key ), ARRAY_A ); // phpcs:ignore
		return $r ?: null;
	}

	public static function create_incident( int $monitor_id, string $key, string $severity, string $title, string $message ): int {
		global $wpdb;
		$now = self::now();
		$wpdb->insert( self::t( 'incidents' ), array( 'monitor_id' => $monitor_id, 'check_key' => $key, 'severity' => $severity, 'status' => 'open', 'title' => mb_substr( $title, 0, 255 ), 'message' => $message, 'started_at' => $now, 'last_seen_at' => $now ) );
		return (int) $wpdb->insert_id;
	}

	public static function update_incident( int $id, array $data ): void {
		global $wpdb;
		$wpdb->update( self::t( 'incidents' ), $data, array( 'id' => $id ) );
	}

	public static function incident( int $id ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'incidents' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore
		return $r ? self::incident_row( $r ) : null;
	}

	public static function incident_row( array $r ): array {
		return array(
			'id'           => (int) $r['id'],
			'monitor_id'   => (int) $r['monitor_id'],
			'check_key'    => $r['check_key'],
			'check_label'  => Checks::ALL[ $r['check_key'] ]['label'] ?? $r['check_key'],
			'severity'     => $r['severity'],
			'status'       => $r['status'],
			'title'        => $r['title'],
			'message'      => (string) $r['message'],
			'started_at'   => mysql2date( 'c', $r['started_at'], false ),
			'last_seen_at' => mysql2date( 'c', $r['last_seen_at'], false ),
			'resolved_at'  => $r['resolved_at'] ? mysql2date( 'c', $r['resolved_at'], false ) : null,
			'duration_s'   => ( $r['resolved_at'] ? strtotime( $r['resolved_at'] . ' UTC' ) : time() ) - strtotime( $r['started_at'] . ' UTC' ),
			'occurrences'  => (int) $r['occurrences'],
			'notify_count' => (int) $r['notify_count'],
			'acknowledged' => (int) $r['acknowledged_by'] > 0,
			'task_id'      => (int) $r['task_id'],
		);
	}

	/** @return array{0:array,1:int} */
	public static function incidents( array $f, int $limit, int $offset ): array {
		global $wpdb;
		$t     = self::t( 'incidents' );
		$where = '1=1';
		if ( ! empty( $f['monitor_id'] ) ) {
			$where .= $wpdb->prepare( ' AND monitor_id = %d', $f['monitor_id'] );
		}
		if ( ! empty( $f['ids'] ) ) {
			$where .= ' AND monitor_id IN (' . implode( ',', array_map( 'intval', $f['ids'] ) ) . ')';
		}
		if ( ! empty( $f['status'] ) && in_array( $f['status'], array( 'open', 'resolved' ), true ) ) {
			$where .= $wpdb->prepare( ' AND status = %s', $f['status'] );
		}
		if ( ! empty( $f['severity'] ) && in_array( $f['severity'], Checks::SEVERITIES, true ) ) {
			$where .= $wpdb->prepare( ' AND severity = %s', $f['severity'] );
		}
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $where" ); // phpcs:ignore
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE $where ORDER BY status = 'open' DESC, started_at DESC, id DESC LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A ); // phpcs:ignore
		return array( array_map( array( self::class, 'incident_row' ), $rows ?: array() ), $total );
	}

	public static function count_open( ?string $severity = null, ?array $ids = null ): int {
		global $wpdb;
		$where = "status = 'open'";
		if ( $severity ) {
			$where .= $wpdb->prepare( ' AND severity = %s', $severity );
		}
		if ( null !== $ids ) {
			$where .= ' AND monitor_id IN (' . implode( ',', array_map( 'intval', $ids ) ?: array( 0 ) ) . ')';
		}
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t( 'incidents' ) . " WHERE $where" ); // phpcs:ignore
	}

	/* ---------------------------------------------------------------- Mantenimiento */

	/** Limpieza automática: detalle ≤ 3 meses, agregados diarios ≤ 400 días. @return array<string,int> */
	public static function cleanup(): array {
		global $wpdb;
		$cut   = gmdate( 'Y-m-d H:i:s', time() - self::RETENTION_DAYS * DAY_IN_SECONDS );
		$cut_d = gmdate( 'Y-m-d', time() - self::DAILY_DAYS * DAY_IN_SECONDS );
		$out   = array( 'checks' => 0, 'events' => 0, 'incidents' => 0, 'daily' => 0 );
		// Por lotes para no bloquear tablas grandes.
		do {
			$n              = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t( 'checks' ) . ' WHERE checked_at < %s LIMIT 5000', $cut ) ); // phpcs:ignore
			$out['checks'] += $n;
		} while ( 5000 === $n );
		$out['events']    = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t( 'events' ) . ' WHERE created_at < %s', $cut ) ); // phpcs:ignore
		$out['incidents'] = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t( 'incidents' ) . " WHERE status = 'resolved' AND resolved_at < %s", $cut ) ); // phpcs:ignore
		$out['daily']     = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t( 'daily' ) . ' WHERE day < %s', $cut_d ) ); // phpcs:ignore
		return $out;
	}

	public static function purge_monitor( int $id ): void {
		global $wpdb;
		foreach ( array( 'checks', 'daily', 'incidents', 'events' ) as $t ) {
			$wpdb->delete( self::t( $t ), array( 'monitor_id' => $id ) );
		}
	}
}
