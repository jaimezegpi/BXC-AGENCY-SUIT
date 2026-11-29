<?php
namespace BXC\DataViewer;

use BXC\Core\Security\Crypto;

defined( 'ABSPATH' ) || exit;

/** Consultas de informes sobre la caché local. */
final class Repository {
	/** @param int[] $ids */
	private static function in( array $ids ): string {
		return implode( ',', array_map( 'intval', $ids ?: array( 0 ) ) );
	}

	/** Totales de tráfico. @param int[] $ids */
	public static function traffic_totals( array $ids, string $from, string $to ): array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT COALESCE(SUM(pageviews),0) pageviews, COALESCE(SUM(visitors),0) visitors, COALESCE(SUM(sessions),0) sessions, COUNT(*) days FROM ' . Installer::t( 'traffic' ) . ' WHERE site_id IN (' . self::in( $ids ) . ') AND day BETWEEN %s AND %s', $from, $to ), ARRAY_A ); // phpcs:ignore
		return array_map( 'intval', $r ?: array( 'pageviews' => 0, 'visitors' => 0, 'sessions' => 0, 'days' => 0 ) );
	}

	/** Serie diaria completa (días sin datos = 0). */
	public static function traffic_daily( array $ids, string $from, string $to ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT day, SUM(pageviews) pageviews, SUM(visitors) visitors, SUM(sessions) sessions FROM ' . Installer::t( 'traffic' ) . ' WHERE site_id IN (' . self::in( $ids ) . ') AND day BETWEEN %s AND %s GROUP BY day', $from, $to ), ARRAY_A ); // phpcs:ignore
		$map  = array_column( $rows ?: array(), null, 'day' );
		$out  = array();
		for ( $d = strtotime( $from ); $d <= strtotime( $to ); $d += DAY_IN_SECONDS ) {
			$k     = gmdate( 'Y-m-d', $d );
			$out[] = array( 'day' => $k, 'pageviews' => (int) ( $map[ $k ]['pageviews'] ?? 0 ), 'visitors' => (int) ( $map[ $k ]['visitors'] ?? 0 ), 'sessions' => (int) ( $map[ $k ]['sessions'] ?? 0 ) );
		}
		return $out;
	}

	public static function top( string $table, string $key, string $val, array $ids, string $from, string $to, int $limit = 10, string $extra = '' ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT $key AS k, SUM($val) AS v $extra FROM " . Installer::t( $table ) . ' WHERE site_id IN (' . self::in( $ids ) . ") AND day BETWEEN %s AND %s GROUP BY $key ORDER BY v DESC LIMIT %d", $from, $to, $limit ), ARRAY_A ); // phpcs:ignore
		return array_map( static function ( $r ) { $r['v'] = (int) $r['v']; return $r; }, $rows ?: array() );
	}

	public static function campaigns( array $ids, string $from, string $to, int $limit = 10 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT source, medium, campaign, SUM(sessions) v FROM ' . Installer::t( 'campaigns' ) . ' WHERE site_id IN (' . self::in( $ids ) . ') AND day BETWEEN %s AND %s GROUP BY source, medium, campaign ORDER BY v DESC LIMIT %d', $from, $to, $limit ), ARRAY_A ); // phpcs:ignore
		return array_map( static function ( $r ) { $r['v'] = (int) $r['v']; return $r; }, $rows ?: array() );
	}

	public static function count_campaigns( array $ids, string $from, string $to ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT CONCAT(source,'|',campaign)) FROM " . Installer::t( 'campaigns' ) . ' WHERE site_id IN (' . self::in( $ids ) . ") AND day BETWEEN %s AND %s AND campaign <> ''", $from, $to ) ); // phpcs:ignore
	}

	/* ---------------------------------------------------------------- Formularios */

	private static function fwhere( array $ids, string $from, string $to ): string {
		global $wpdb;
		return 'site_id IN (' . self::in( $ids ) . ') AND ' . $wpdb->prepare( 'created_at BETWEEN %s AND %s', $from . ' 00:00:00', $to . ' 23:59:59' );
	}

	public static function forms_count( array $ids, string $from, string $to ): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Installer::t( 'forms' ) . ' WHERE ' . self::fwhere( $ids, $from, $to ) . " AND status = 'sent'" ); // phpcs:ignore
	}

	public static function forms_total( array $ids ): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Installer::t( 'forms' ) . ' WHERE site_id IN (' . self::in( $ids ) . ')' ); // phpcs:ignore
	}

	public static function forms_by( string $col, array $ids, string $from, string $to, int $limit = 10 ): array {
		global $wpdb;
		$col  = in_array( $col, array( 'utm_campaign', 'referrer', 'form_title', 'utm_source', 'page' ), true ) ? $col : 'form_title';
		$rows = $wpdb->get_results( 'SELECT ' . $col . ' AS k, COUNT(*) AS v FROM ' . Installer::t( 'forms' ) . ' WHERE ' . self::fwhere( $ids, $from, $to ) . " AND status = 'sent' GROUP BY $col ORDER BY v DESC LIMIT " . (int) $limit, ARRAY_A ); // phpcs:ignore
		return array_map( static fn( $r ) => array( 'k' => (string) $r['k'], 'v' => (int) $r['v'] ), $rows ?: array() );
	}

	public static function forms_daily( array $ids, string $from, string $to ): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT DATE(created_at) d, COUNT(*) v FROM ' . Installer::t( 'forms' ) . ' WHERE ' . self::fwhere( $ids, $from, $to ) . " AND status = 'sent' GROUP BY DATE(created_at)", ARRAY_A ); // phpcs:ignore
		$map  = array_column( $rows ?: array(), 'v', 'd' );
		$out  = array();
		for ( $d = strtotime( $from ); $d <= strtotime( $to ); $d += DAY_IN_SECONDS ) {
			$k     = gmdate( 'Y-m-d', $d );
			$out[] = array( 'day' => $k, 'v' => (int) ( $map[ $k ] ?? 0 ) );
		}
		return $out;
	}

	/** Últimos 10 registros; la información adicional solo para quien tiene permiso de datos personales. */
	public static function forms_latest( array $ids, bool $personal, int $limit = 10 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . Installer::t( 'forms' ) . ' WHERE site_id IN (' . self::in( $ids ) . ') ORDER BY created_at DESC, id DESC LIMIT ' . (int) $limit, ARRAY_A ); // phpcs:ignore
		return array_map(
			static function ( $r ) use ( $personal ) {
				$o = array(
					'id'         => (int) $r['id'],
					'site_id'    => (int) $r['site_id'],
					'created_at' => mysql2date( 'c', $r['created_at'], false ),
					'form_title' => $r['form_title'],
					'status'     => $r['status'],
					'page'       => $r['page'],
					'referrer'   => $r['referrer'],
					'campaign'   => $r['utm_campaign'],
					'source'     => $r['utm_source'],
					'medium'     => $r['utm_medium'],
					'has_extra'  => ! empty( $r['extra'] ),
				);
				if ( $personal && ! empty( $r['extra'] ) ) {
					$o['extra'] = json_decode( (string) Crypto::decrypt( (string) $r['extra'] ), true ) ?: array();
				}
				return $o;
			},
			$rows ?: array()
		);
	}

	/* ---------------------------------------------------------------- Actividad */

	public static function activity( array $ids, string $from, string $to ): array {
		global $wpdb;
		$t = Installer::t( 'activity' );
		$w = self::fwhere( $ids, $from, $to );
		$recent = $wpdb->get_results( "SELECT * FROM $t WHERE $w ORDER BY created_at DESC, id DESC LIMIT 30", ARRAY_A ); // phpcs:ignore
		return array(
			'logins'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $w AND action = 'login'" ), // phpcs:ignore
			'failed'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $w AND action = 'login_failed'" ), // phpcs:ignore
			'changes'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $w AND action NOT IN ('login','logout','admin_access','login_failed')" ), // phpcs:ignore
			'critical' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $w AND severity = 'critical'" ), // phpcs:ignore
			'admins'   => array_map( static fn( $r ) => array( 'user' => $r['user_login'], 'role' => $r['role'], 'events' => (int) $r['n'], 'last' => mysql2date( 'c', $r['last'], false ) ), $wpdb->get_results( "SELECT user_login, MAX(role) role, COUNT(*) n, MAX(created_at) last FROM $t WHERE $w AND user_login <> '' GROUP BY user_login ORDER BY last DESC LIMIT 20", ARRAY_A ) ?: array() ), // phpcs:ignore
			'by_action' => array_map( static fn( $r ) => array( 'k' => $r['action_label'] ?: $r['action'], 'v' => (int) $r['v'] ), $wpdb->get_results( "SELECT action, MAX(action_label) action_label, COUNT(*) v FROM $t WHERE $w GROUP BY action ORDER BY v DESC LIMIT 12", ARRAY_A ) ?: array() ), // phpcs:ignore
			'recent'   => array_map(
				static fn( $r ) => array(
					'id'           => (int) $r['id'],
					'created_at'   => mysql2date( 'c', $r['created_at'], false ),
					'user'         => $r['user_login'],
					'action'       => $r['action'],
					'label'        => $r['action_label'] ?: $r['action'],
					'severity'     => $r['severity'],
					'object_type'  => $r['object_type'],
					'object_title' => $r['object_title'],
					'details'      => json_decode( (string) $r['details'], true ) ?: array(),
				),
				$recent ?: array()
			),
		);
	}

	public static function syncs( int $id, int $limit = 20, int $offset = 0 ): array {
		global $wpdb;
		$t     = Installer::t( 'syncs' );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE site_id = %d", $id ) ); // phpcs:ignore
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE site_id = %d ORDER BY id DESC LIMIT %d OFFSET %d", $id, $limit, $offset ), ARRAY_A ); // phpcs:ignore
		return array( array_map( array( self::class, 'sync_row' ), $rows ?: array() ), $total );
	}

	public static function latest_syncs( array $ids, int $limit = 10 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . Installer::t( 'syncs' ) . ' WHERE site_id IN (' . self::in( $ids ) . ') ORDER BY id DESC LIMIT ' . (int) $limit, ARRAY_A ); // phpcs:ignore
		return array_map( array( self::class, 'sync_row' ), $rows ?: array() );
	}

	public static function sync_row( array $r ): array {
		return array(
			'id'          => (int) $r['id'],
			'site_id'     => (int) $r['site_id'],
			'started_at'  => mysql2date( 'c', $r['started_at'], false ),
			'finished_at' => $r['finished_at'] ? mysql2date( 'c', $r['finished_at'], false ) : null,
			'trigger'     => $r['trigger_type'],
			'status'      => $r['status'],
			'stats'       => json_decode( (string) $r['stats'], true ) ?: array(),
			'error'       => $r['error'],
			'duration_ms' => (int) $r['duration_ms'],
		);
	}

	public static function purge( int $id ): void {
		global $wpdb;
		foreach ( array( 'traffic', 'pages', 'referrers', 'campaigns', 'forms', 'activity', 'syncs' ) as $t ) {
			$wpdb->delete( Installer::t( $t ), array( 'site_id' => $id ) );
		}
	}

	/** Retención local: sincronizaciones > 90 días, actividad > 1 año, formularios > 25 meses. */
	public static function cleanup(): array {
		global $wpdb;
		$d = static fn( int $days ) => gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		return array(
			'syncs'    => (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Installer::t( 'syncs' ) . ' WHERE started_at < %s', $d( 90 ) ) ), // phpcs:ignore
			'activity' => (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Installer::t( 'activity' ) . ' WHERE created_at < %s', $d( 365 ) ) ), // phpcs:ignore
			'forms'    => (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Installer::t( 'forms' ) . ' WHERE created_at < %s', $d( 760 ) ) ), // phpcs:ignore
		);
	}
}
