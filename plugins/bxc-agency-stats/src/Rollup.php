<?php
namespace BXC\Stats;

use BXC\Core\Frontend\Router;

defined( 'ABSPATH' ) || exit;

/**
 * Consolidación diaria (idempotente: borra y recalcula el día), limpieza por retención y alertas de anomalías.
 */
final class Rollup {
	/** Dimensiones consolidadas desde sesiones (dimensión de Query => expresión). */
	private const SESSION_DIMS = array( 'channel', 'source', 'medium', 'source_medium', 'campaign', 'term', 'content', 'referrer', 'device', 'browser', 'os', 'country', 'lang', 'entry', 'exit' );

	/** Consolida un día concreto. */
	public static function roll_day( string $day ): void {
		global $wpdb;
		$d = Installer::t( 'daily' );
		$s = Installer::t( 'sessions' );
		$h = Installer::t( 'hits' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM $d WHERE day = %s", $day ) ); // phpcs:ignore
		$sm = "COUNT(*) AS sessions, COUNT(DISTINCT s.visitor) AS visitors, COALESCE(SUM(s.pageviews),0) AS pageviews, COALESCE(SUM(s.events),0) AS events, COALESCE(SUM(s.conversions),0) AS conversions, COALESCE(SUM(s.conversions > 0),0) AS converted, COALESCE(SUM(s.value),0) AS value, COALESCE(SUM(s.engaged_ms),0) AS engaged_ms, COALESCE(SUM(s.pageviews <= 1 AND s.conversions = 0 AND s.engaged_ms < 10000),0) AS bounces";
		$ins = static function ( string $dim, string $select ) use ( $wpdb, $d ) {
			$wpdb->query( "INSERT INTO $d (day, dim, dhash, dkey, sessions, visitors, pageviews, events, conversions, converted, value, engaged_ms, bounces) $select" ); // phpcs:ignore
		};
		$ins( 'total', $wpdb->prepare( "SELECT %s, 'total', MD5(''), '', $sm FROM $s s WHERE s.day = %s HAVING COUNT(*) > 0", $day, $day ) ); // phpcs:ignore
		foreach ( self::SESSION_DIMS as $dim ) {
			$expr = Query::DIMS[ $dim ][2];
			$skip = Query::DIMS[ $dim ][3] ? " AND $expr <> ''" : '';
			$ins( $dim, $wpdb->prepare( "SELECT %s, %s, MD5(k), LEFT(k, 190), sessions, visitors, pageviews, events, conversions, converted, value, engaged_ms, bounces FROM (SELECT $expr AS k, $sm FROM $s s WHERE s.day = %s$skip GROUP BY k) x", $day, $dim, $day ) ); // phpcs:ignore
		}
		$ins( 'page', $wpdb->prepare( "SELECT %s, 'page', MD5(h.path), h.path, COUNT(DISTINCT h.session), COUNT(DISTINCT h.visitor), COUNT(*), 0, 0, 0, 0, COALESCE(SUM(h.engaged_ms),0), 0 FROM $h h WHERE h.day = %s AND h.type = 1 GROUP BY h.path", $day, $day ) ); // phpcs:ignore
		$ins( 'event', $wpdb->prepare( "SELECT %s, 'event', MD5(h.event_key), h.event_key, COUNT(DISTINCT h.session), COUNT(DISTINCT h.visitor), 0, COUNT(*), COALESCE(SUM(h.conversion),0), COUNT(DISTINCT IF(h.conversion = 1, h.session, NULL)), COALESCE(SUM(h.value),0), 0, 0 FROM $h h WHERE h.day = %s AND h.type = 2 GROUP BY h.event_key", $day, $day ) ); // phpcs:ignore
	}

	/** Tarea horaria: consolida días pendientes hasta ayer (máx. 31 por ejecución) y reconsolida ayer. */
	public static function run(): int {
		global $wpdb;
		$yesterday = wp_date( 'Y-m-d', time() - DAY_IN_SECONDS );
		$rolled    = Query::rolled_until();
		if ( '0000-00-00' === $rolled ) {
			$first  = (string) $wpdb->get_var( 'SELECT MIN(day) FROM ' . Installer::t( 'sessions' ) ); // phpcs:ignore
			$rolled = $first ? gmdate( 'Y-m-d', strtotime( $first . ' 12:00 UTC -1 day' ) ) : $yesterday;
		}
		$n    = 0;
		$day  = gmdate( 'Y-m-d', strtotime( min( $rolled, $yesterday ) . ' 12:00 UTC +1 day' ) );
		// Ayer se reconsolida siempre (llegan tiempos de interacción tardíos tras la medianoche).
		$day = min( $day, $yesterday );
		while ( $day <= $yesterday && $n < 31 ) {
			self::roll_day( $day );
			update_option( 'bxc_stats_rolled', $day, false );
			$day = gmdate( 'Y-m-d', strtotime( $day . ' 12:00 UTC +1 day' ) );
			++$n;
		}
		return $n;
	}

	/** Limpieza diaria por retención (por lotes para no bloquear tablas). */
	public static function cleanup(): array {
		global $wpdb;
		$raw   = wp_date( 'Y-m-d', time() - (int) Settings::get( 'raw_retention_days' ) * DAY_IN_SECONDS );
		$daily = wp_date( 'Y-m-d', time() - (int) Settings::get( 'daily_retention_days' ) * DAY_IN_SECONDS );
		$out   = array( 'hits' => 0, 'sessions' => 0, 'daily' => 0, 'leads' => 0 );
		// Nunca se borra detalle no consolidado.
		$raw = min( $raw, Query::rolled_until() );
		foreach ( array( 'hits' => 'day', 'sessions' => 'day' ) as $t => $col ) {
			do {
				$n            = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Installer::t( $t ) . " WHERE $col < %s LIMIT 5000", $raw ) ); // phpcs:ignore
				$out[ $t ] += $n;
			} while ( 5000 === $n );
		}
		$out['daily'] = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Installer::t( 'daily' ) . ' WHERE day < %s', $daily ) ); // phpcs:ignore
		$out['leads'] = Leads::cleanup();
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Installer::t( 'deliveries' ) . ' WHERE created_at < %s', gmdate( 'Y-m-d H:i:s', time() - 400 * DAY_IN_SECONDS ) ) ); // phpcs:ignore
		if ( array_sum( $out ) ) {
			Query::bust();
		}
		return $out;
	}

	/**
	 * Alerta de anomalía: sesiones de ayer frente a la media de los 7 días anteriores (±umbral %).
	 * Notificación del Core a quien tenga bxc_stats_view y evento `stats.anomaly`.
	 */
	public static function anomaly(): ?array {
		if ( ! Settings::get( 'anomaly_alerts' ) ) {
			return null;
		}
		global $wpdb;
		$s     = Installer::t( 'sessions' );
		$y     = wp_date( 'Y-m-d', time() - DAY_IN_SECONDS );
		$from  = wp_date( 'Y-m-d', time() - 8 * DAY_IN_SECONDS );
		$to    = wp_date( 'Y-m-d', time() - 2 * DAY_IN_SECONDS );
		$cur   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $s WHERE day = %s", $y ) ); // phpcs:ignore
		$base  = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) / 7 FROM $s WHERE day BETWEEN %s AND %s", $from, $to ) ); // phpcs:ignore
		$th    = (int) Settings::get( 'anomaly_threshold' );
		if ( $base < (int) Settings::get( 'anomaly_min_sessions' ) ) {
			return null;
		}
		$delta = round( ( $cur - $base ) / $base * 100, 1 );
		if ( abs( $delta ) < $th ) {
			return null;
		}
		$up   = $delta > 0;
		$info = array( 'day' => $y, 'sessions' => $cur, 'baseline' => round( $base, 1 ), 'delta' => $delta );
		bxc_core_service( 'notifications' )->notify(
			array(
				'module'     => Module::ID,
				'level'      => $up ? 'info' : 'warning',
				'title'      => $up ? sprintf( 'Pico de tráfico: +%s %%', $delta ) : sprintf( 'Caída de tráfico: %s %%', $delta ),
				'message'    => sprintf( 'Ayer %d sesiones frente a una media de %s en los 7 días anteriores.', $cur, number_format_i18n( $base, 1 ) ),
				'link'       => '/' . Router::base() . '/stats',
				'group_key'  => 'stats:anomaly:' . $y,
				'capability' => 'bxc_stats_view',
			)
		);
		bxc_core_service( 'events' )->emit( 'stats.anomaly', $info );
		return $info;
	}
}
