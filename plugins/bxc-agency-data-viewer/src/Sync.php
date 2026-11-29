<?php
namespace BXC\DataViewer;

use BXC\Core\Security\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Sincronización incremental y tolerante a fallos:
 * - Tráfico: se re-sincronizan los últimos días (los del día en curso cambian) y se reemplazan en bloque.
 * - Formularios y actividad: por identificador remoto creciente; clave única (sitio, id remoto) = sin duplicados.
 * - Información adicional de formularios: solo en los 10 más recientes, cifrada.
 * - Cada ejecución queda en el historial con su resultado; si falla, se conservan los datos anteriores.
 */
final class Sync {
	public const INITIAL_DAYS = 90;
	public const OVERLAP_DAYS = 2;
	public const MAX_PAGES    = 20;

	public static function connection( int $id ): ?array {
		$m = Module::type()->get( $id );
		if ( ! $m ) {
			return null;
		}
		$enc = (string) get_post_meta( $id, '_bxc_dv_keypass', true );
		return array( 'url' => $m['url'], 'site_uid' => $m['site_uid'], 'keypass' => $enc ? (string) Crypto::decrypt( $enc ) : '' );
	}

	/** @return array|\WP_Error */
	public static function run( int $id, string $trigger = 'manual' ): array|\WP_Error {
		global $wpdb;
		$conn = self::connection( $id );
		if ( ! $conn ) {
			return new \WP_Error( 'bxc_not_found', 'Sitio no encontrado.', array( 'status' => 404 ) );
		}
		$lock = 'bxc_dv_lock_' . $id;
		if ( get_transient( $lock ) ) {
			return new \WP_Error( 'bxc_busy', 'Ya hay una sincronización en curso para este sitio.', array( 'status' => 409, 'retry' => false ) );
		}
		set_transient( $lock, 1, 5 * MINUTE_IN_SECONDS );
		$t0 = microtime( true );
		$wpdb->insert( Installer::t( 'syncs' ), array( 'site_id' => $id, 'started_at' => current_time( 'mysql', true ), 'trigger_type' => $trigger, 'status' => 'running' ) );
		$sid   = (int) $wpdb->insert_id;
		$stats = array( 'days' => 0, 'forms_new' => 0, 'activity_new' => 0 );
		try {
			$ping = Client::get( $conn, 'ping' );
			if ( is_wp_error( $ping ) ) {
				return self::fail( $id, $sid, $ping, $t0, $stats );
			}
			if ( ! hash_equals( (string) $conn['site_uid'], (string) ( $ping['site_id'] ?? '' ) ) ) {
				return self::fail( $id, $sid, new \WP_Error( 'bxc_dv_site', 'El identificador devuelto no coincide con el configurado.', array( 'retry' => false ) ), $t0, $stats );
			}
			update_post_meta( $id, '_bxc_dv_remote', wp_slash( wp_json_encode( $ping ) ) );

			// Tráfico.
			$today = (string) ( $ping['today'] ?? gmdate( 'Y-m-d' ) );
			$last  = (string) get_post_meta( $id, '_bxc_dv_traffic_to', true );
			$from  = $last ? gmdate( 'Y-m-d', strtotime( $last . ' -' . self::OVERLAP_DAYS . ' days' ) ) : gmdate( 'Y-m-d', strtotime( $today . ' -' . ( (int) apply_filters( 'bxc_dataviewer_initial_days', self::INITIAL_DAYS ) - 1 ) . ' days' ) );
			$tr    = Client::get( $conn, 'traffic', array( 'from' => $from, 'to' => $today ) );
			if ( is_wp_error( $tr ) ) {
				return self::fail( $id, $sid, $tr, $t0, $stats );
			}
			$stats['days'] = self::store_traffic( $id, $from, $today, $tr );
			update_post_meta( $id, '_bxc_dv_traffic_to', $today );

			// Formularios.
			$cursor = (int) get_post_meta( $id, '_bxc_dv_cursor_forms', true );
			$latest = null;
			for ( $p = 0; $p < self::MAX_PAGES; $p++ ) {
				$f = Client::get( $conn, 'forms', array( 'since_id' => $cursor, 'limit' => 200 ) );
				if ( is_wp_error( $f ) ) {
					return self::fail( $id, $sid, $f, $t0, $stats );
				}
				$stats['forms_new'] += self::store_forms( $id, (array) $f['items'] );
				$cursor              = max( $cursor, (int) $f['last_id'] );
				update_post_meta( $id, '_bxc_dv_cursor_forms', $cursor );
				$latest = (array) $f['latest'];
				if ( empty( $f['has_more'] ) ) {
					break;
				}
			}
			self::store_latest_extra( $id, (array) $latest );

			// Actividad.
			$cursor = (int) get_post_meta( $id, '_bxc_dv_cursor_activity', true );
			for ( $p = 0; $p < self::MAX_PAGES; $p++ ) {
				$a = Client::get( $conn, 'activity', array( 'since_id' => $cursor, 'limit' => 200 ) );
				if ( is_wp_error( $a ) ) {
					return self::fail( $id, $sid, $a, $t0, $stats );
				}
				$stats['activity_new'] += self::store_activity( $id, (array) $a['items'] );
				$cursor                 = max( $cursor, (int) $a['last_id'] );
				update_post_meta( $id, '_bxc_dv_cursor_activity', $cursor );
				if ( empty( $a['has_more'] ) ) {
					break;
				}
			}

			update_post_meta( $id, '_bxc_dv_conn', 'connected' );
			update_post_meta( $id, '_bxc_dv_last_sync', current_time( 'mysql', true ) );
			update_post_meta( $id, '_bxc_dv_failures', 0 );
			delete_post_meta( $id, '_bxc_dv_last_error' );
			$wpdb->update( Installer::t( 'syncs' ), array( 'finished_at' => current_time( 'mysql', true ), 'status' => 'ok', 'stats' => wp_json_encode( $stats ), 'duration_ms' => (int) round( ( microtime( true ) - $t0 ) * 1000 ) ), array( 'id' => $sid ) );
			// Solo se avisa del restablecimiento si antes se avisó del fallo.
			if ( get_post_meta( $id, '_bxc_dv_alerted', true ) ) {
				delete_post_meta( $id, '_bxc_dv_alerted' );
				self::notify( $id, 'success', 'Conexión restablecida', 'La sincronización volvió a funcionar.' );
			}
			if ( $stats['forms_new'] > 0 ) {
				bxc_core_service( 'events' )->emit( 'dataviewer.forms_received', array( 'id' => $id, 'count' => $stats['forms_new'] ) );
			}
			bxc_core_service( 'summary' )->invalidate( Module::ID );
			return array( 'sync_id' => $sid, 'status' => 'ok', 'stats' => $stats, 'remote' => $ping );
		} finally {
			delete_transient( $lock );
		}
	}

	private static function fail( int $id, int $sid, \WP_Error $e, float $t0, array $stats ): \WP_Error {
		global $wpdb;
		$wpdb->update( Installer::t( 'syncs' ), array( 'finished_at' => current_time( 'mysql', true ), 'status' => 'error', 'stats' => wp_json_encode( $stats ), 'error' => mb_substr( $e->get_error_message(), 0, 255 ), 'duration_ms' => (int) round( ( microtime( true ) - $t0 ) * 1000 ) ), array( 'id' => $sid ) );
		$fails = (int) get_post_meta( $id, '_bxc_dv_failures', true ) + 1;
		update_post_meta( $id, '_bxc_dv_failures', $fails );
		update_post_meta( $id, '_bxc_dv_conn', 'error' );
		update_post_meta( $id, '_bxc_dv_last_error', mb_substr( $e->get_error_message(), 0, 255 ) );
		// Aviso al tercer fallo consecutivo (o inmediato si las credenciales fueron rechazadas).
		if ( 3 === $fails || ( 1 === $fails && 'bxc_dv_auth' === $e->get_error_code() ) ) {
			self::notify( $id, 'bxc_dv_auth' === $e->get_error_code() ? 'critical' : 'warning', 'Error de sincronización', $e->get_error_message() );
			update_post_meta( $id, '_bxc_dv_alerted', 1 );
		}
		bxc_core_service( 'summary' )->invalidate( Module::ID );
		$data = (array) $e->get_error_data();
		$e->add_data( array_merge( $data, array( 'status' => $data['status'] ?? 502, 'sync_id' => $sid ) ) );
		return $e;
	}

	private static function notify( int $id, string $level, string $title, string $msg ): void {
		$name = get_the_title( $id );
		bxc_core_service( 'notifications' )->notify(
			array(
				'module'     => Module::ID,
				'level'      => $level,
				'title'      => $title . ': ' . $name,
				'message'    => $msg,
				'link'       => '/' . \BXC\Core\Frontend\Router::base() . '/dataviewer/' . $id,
				'group_key'  => 'dataviewer:' . $id . ':' . $level,
				'capability' => 'bxc_dataviewer_view',
			)
		);
	}

	public static function store_traffic( int $id, string $from, string $to, array $tr ): int {
		global $wpdb;
		foreach ( array( 'traffic', 'pages', 'referrers', 'campaigns' ) as $t ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Installer::t( $t ) . ' WHERE site_id = %d AND day BETWEEN %s AND %s', $id, $from, $to ) ); // phpcs:ignore
		}
		$ok  = static fn( $d ) => is_string( $d ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) && $d >= $from && $d <= $to;
		$n   = 0;
		foreach ( (array) ( $tr['daily'] ?? array() ) as $r ) {
			if ( $ok( $r['day'] ?? '' ) ) {
				$wpdb->replace( Installer::t( 'traffic' ), array( 'site_id' => $id, 'day' => $r['day'], 'pageviews' => absint( $r['pageviews'] ), 'visitors' => absint( $r['visitors'] ), 'sessions' => absint( $r['sessions'] ) ) );
				++$n;
			}
		}
		foreach ( (array) ( $tr['pages'] ?? array() ) as $r ) {
			if ( $ok( $r['day'] ?? '' ) ) {
				$wpdb->replace( Installer::t( 'pages' ), array( 'site_id' => $id, 'day' => $r['day'], 'path' => mb_substr( sanitize_text_field( (string) $r['path'] ), 0, 191 ), 'title' => mb_substr( sanitize_text_field( (string) ( $r['title'] ?? '' ) ), 0, 200 ), 'views' => absint( $r['views'] ) ) );
			}
		}
		foreach ( (array) ( $tr['referrers'] ?? array() ) as $r ) {
			if ( $ok( $r['day'] ?? '' ) ) {
				$wpdb->replace( Installer::t( 'referrers' ), array( 'site_id' => $id, 'day' => $r['day'], 'host' => mb_substr( sanitize_text_field( (string) $r['host'] ), 0, 191 ), 'sessions' => absint( $r['sessions'] ) ) );
			}
		}
		foreach ( (array) ( $tr['campaigns'] ?? array() ) as $r ) {
			if ( $ok( $r['day'] ?? '' ) ) {
				$s = array_map( static fn( $v ) => mb_substr( sanitize_text_field( (string) $v ), 0, 150 ), array( $r['source'] ?? '', $r['medium'] ?? '', $r['campaign'] ?? '' ) );
				$wpdb->replace( Installer::t( 'campaigns' ), array( 'site_id' => $id, 'day' => $r['day'], 'ckey' => md5( implode( '|', $s ) ), 'source' => $s[0], 'medium' => $s[1], 'campaign' => $s[2], 'sessions' => absint( $r['sessions'] ) ) );
			}
		}
		return $n;
	}

	private static function dt( string $iso ): string {
		$ts = strtotime( $iso );
		return gmdate( 'Y-m-d H:i:s', $ts ?: time() );
	}

	public static function store_forms( int $id, array $items ): int {
		global $wpdb;
		$n = 0;
		foreach ( $items as $f ) {
			$utm = (array) ( $f['utm'] ?? array() );
			$s   = static fn( $v, $max ) => mb_substr( sanitize_text_field( (string) $v ), 0, $max );
			$ok  = $wpdb->query(
				$wpdb->prepare(
					'INSERT IGNORE INTO ' . Installer::t( 'forms' ) . ' (site_id, remote_id, created_at, form_id, form_title, status, page, referrer, utm_source, utm_medium, utm_campaign, utm_term, utm_content) VALUES (%d, %d, %s, %d, %s, %s, %s, %s, %s, %s, %s, %s, %s)', // phpcs:ignore
					$id,
					absint( $f['id'] ?? 0 ),
					self::dt( (string) ( $f['created_at'] ?? '' ) ),
					absint( $f['form_id'] ?? 0 ),
					$s( $f['form_title'] ?? '', 200 ),
					in_array( $f['status'] ?? '', array( 'sent', 'failed' ), true ) ? $f['status'] : 'sent',
					$s( $f['page'] ?? '', 255 ),
					$s( $f['referrer'] ?? '', 191 ),
					$s( $utm['utm_source'] ?? '', 100 ),
					$s( $utm['utm_medium'] ?? '', 100 ),
					$s( $utm['utm_campaign'] ?? '', 150 ),
					$s( $utm['utm_term'] ?? '', 100 ),
					$s( $utm['utm_content'] ?? '', 100 )
				)
			);
			$n += (int) $ok;
		}
		return $n;
	}

	/** Solo los 10 registros más recientes del sitio conservan información adicional (cifrada). */
	public static function store_latest_extra( int $id, array $latest ): void {
		global $wpdb;
		$t    = Installer::t( 'forms' );
		$keep = array();
		foreach ( $latest as $f ) {
			$rid = absint( $f['id'] ?? 0 );
			if ( ! $rid ) {
				continue;
			}
			$keep[] = $rid;
			$extra  = array();
			foreach ( (array) ( $f['extra'] ?? array() ) as $k => $v ) {
				$extra[ mb_substr( sanitize_key( (string) $k ), 0, 60 ) ] = mb_substr( sanitize_textarea_field( (string) $v ), 0, 500 );
			}
			$wpdb->update( $t, array( 'extra' => $extra ? Crypto::encrypt( (string) wp_json_encode( $extra ) ) : null ), array( 'site_id' => $id, 'remote_id' => $rid ) );
		}
		$keep = array_slice( $keep, 0, 10 );
		$wpdb->query( $wpdb->prepare( "UPDATE $t SET extra = NULL WHERE site_id = %d AND extra IS NOT NULL" . ( $keep ? ' AND remote_id NOT IN (' . implode( ',', array_map( 'intval', $keep ) ) . ')' : '' ), $id ) ); // phpcs:ignore
	}

	public static function store_activity( int $id, array $items ): int {
		global $wpdb;
		$n = 0;
		foreach ( $items as $a ) {
			$s  = static fn( $v, $max ) => mb_substr( sanitize_text_field( (string) $v ), 0, $max );
			$ok = $wpdb->query(
				$wpdb->prepare(
					'INSERT IGNORE INTO ' . Installer::t( 'activity' ) . ' (site_id, remote_id, created_at, user_login, role, action, action_label, severity, object_type, object_title, details) VALUES (%d, %d, %s, %s, %s, %s, %s, %s, %s, %s, %s)', // phpcs:ignore
					$id,
					absint( $a['id'] ?? 0 ),
					self::dt( (string) ( $a['created_at'] ?? '' ) ),
					$s( $a['user_login'] ?? '', 60 ),
					$s( $a['role'] ?? '', 60 ),
					sanitize_key( (string) ( $a['action'] ?? 'unknown' ) ),
					$s( $a['action_label'] ?? '', 80 ),
					in_array( $a['severity'] ?? '', array( 'info', 'warning', 'critical' ), true ) ? $a['severity'] : 'info',
					$s( $a['object_type'] ?? '', 40 ),
					$s( $a['object_title'] ?? '', 200 ),
					wp_json_encode( array_map( static fn( $v ) => is_scalar( $v ) ? mb_substr( sanitize_text_field( (string) $v ), 0, 200 ) : $v, (array) ( $a['details'] ?? array() ) ) )
				)
			);
			$n += (int) $ok;
		}
		return $n;
	}
}
