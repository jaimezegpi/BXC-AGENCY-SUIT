<?php
namespace BXC\Core\Notifications;

use BXC\Core\Contracts\NotificationsContract;
use BXC\Core\Events\EventBus;
use BXC\Core\Install\Schema;
use BXC\Core\Install\Settings;
use BXC\Core\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Centro de notificaciones: internas por usuario, correo según preferencias,
 * agrupación de repeticiones por `group_key` dentro de una ventana configurable.
 */
final class NotificationCenter implements NotificationsContract {
	public const LEVELS   = array( 'info', 'success', 'warning', 'critical' );
	public const PREF_KEY = 'bxc_notification_prefs';

	public function __construct( private EventBus $events ) {}

	/** @return array{email_levels:string[],muted_modules:string[]} */
	public static function preferences( int $user_id ): array {
		$p = get_user_meta( $user_id, self::PREF_KEY, true );
		$p = is_array( $p ) ? $p : array();
		return array(
			'email_levels'  => array_values( array_intersect( (array) ( $p['email_levels'] ?? array( 'critical' ) ), self::LEVELS ) ),
			'muted_modules' => array_values( array_map( 'sanitize_key', (array) ( $p['muted_modules'] ?? array() ) ) ),
		);
	}

	public static function save_preferences( int $user_id, array $input ): array {
		$prefs = array(
			'email_levels'  => array_values( array_intersect( array_map( 'sanitize_key', (array) ( $input['email_levels'] ?? array() ) ), self::LEVELS ) ),
			'muted_modules' => array_values( array_unique( array_map( 'sanitize_key', (array) ( $input['muted_modules'] ?? array() ) ) ) ),
		);
		update_user_meta( $user_id, self::PREF_KEY, $prefs );
		return $prefs;
	}

	public function notify( array $n ): int {
		global $wpdb;
		$t      = Schema::table( 'notifications' );
		$module = sanitize_key( (string) ( $n['module'] ?? 'core' ) );
		$level  = in_array( $n['level'] ?? '', self::LEVELS, true ) ? $n['level'] : 'info';
		$title  = sanitize_text_field( (string) ( $n['title'] ?? '' ) );
		$msg    = sanitize_textarea_field( (string) ( $n['message'] ?? '' ) );
		$link   = (string) ( $n['link'] ?? '' );
		$link   = '' !== $link && str_starts_with( $link, '/' ) ? sanitize_text_field( $link ) : esc_url_raw( $link );
		$group  = substr( sanitize_text_field( (string) ( $n['group_key'] ?? '' ) ), 0, 191 );
		if ( '' === $title ) {
			return 0;
		}

		if ( ! empty( $n['user_ids'] ) ) {
			$users = array_map( 'absint', (array) $n['user_ids'] );
		} else {
			$cap   = sanitize_key( (string) ( $n['capability'] ?? Capabilities::ACCESS ) );
			$users = get_users( array( 'capability' => $cap, 'fields' => 'ID', 'number' => 500 ) );
		}
		$now     = current_time( 'mysql', true );
		$window  = gmdate( 'Y-m-d H:i:s', time() - 60 * (int) Settings::get( 'notification_group_mins' ) );
		$created = 0;

		foreach ( array_unique( array_map( 'intval', $users ) ) as $uid ) {
			$user = get_userdata( $uid );
			if ( ! $user || ! user_can( $user, Capabilities::ACCESS ) ) {
				continue;
			}
			$prefs = self::preferences( $uid );
			if ( in_array( $module, $prefs['muted_modules'], true ) && 'critical' !== $level ) {
				continue;
			}
			if ( '' !== $group ) {
				$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE user_id = %d AND group_key = %s AND read_at IS NULL AND updated_at >= %s ORDER BY id DESC LIMIT 1", $uid, $group, $window ) ); // phpcs:ignore
				if ( $existing ) {
					$wpdb->query( $wpdb->prepare( "UPDATE $t SET occurrences = occurrences + 1, updated_at = %s, message = %s, level = %s WHERE id = %d", $now, $msg, $level, (int) $existing ) ); // phpcs:ignore
					++$created;
					continue;
				}
			}
			$wpdb->insert( $t, array( 'user_id' => $uid, 'module' => $module, 'level' => $level, 'title' => $title, 'message' => $msg, 'link' => $link, 'group_key' => $group, 'occurrences' => 1, 'created_at' => $now, 'updated_at' => $now ) );
			++$created;
			wp_cache_delete( 'unread_' . $uid, 'bxc_notifications' );
			if ( in_array( $level, $prefs['email_levels'], true ) && empty( $n['skip_email'] ) ) {
				$this->email( $user, $level, $title, $msg, $link );
			}
		}
		$this->events->emit( 'notification.created', array( 'module' => $module, 'level' => $level, 'recipients' => $created ) );
		return $created;
	}

	private function email( \WP_User $user, string $level, string $title, string $msg, string $link ): void {
		$brand = (string) Settings::get( 'brand_name' );
		$url   = '' === $link ? home_url( '/' . Settings::get( 'base_slug' ) . '/notifications' ) : ( str_starts_with( $link, '/' ) ? home_url( $link ) : $link );
		$body  = sprintf( "%s\n\n%s\n\nNivel: %s\nVer: %s\n\n— %s", $title, $msg, $level, $url, $brand );
		wp_mail( $user->user_email, sprintf( '[%s] %s', $brand, $title ), $body );
	}

	public function for_user( int $user_id, array $f, int $limit, int $offset ): array {
		global $wpdb;
		$t     = Schema::table( 'notifications' );
		$where = array( 'user_id = %d' );
		$args  = array( $user_id );
		if ( ! empty( $f['unread'] ) ) {
			$where[] = 'read_at IS NULL';
		}
		if ( ! empty( $f['level'] ) && in_array( $f['level'], self::LEVELS, true ) ) {
			$where[] = 'level = %s';
			$args[]  = $f['level'];
		}
		if ( ! empty( $f['module'] ) ) {
			$where[] = 'module = %s';
			$args[]  = sanitize_key( (string) $f['module'] );
		}
		$w     = implode( ' AND ', $where );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE $w", $args ) ); // phpcs:ignore
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, module, level, title, message, link, occurrences, created_at, updated_at, read_at FROM $t WHERE $w ORDER BY updated_at DESC, id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $limit, $offset ) ) ), ARRAY_A ); // phpcs:ignore
		foreach ( $rows as &$r ) {
			$r['id']          = (int) $r['id'];
			$r['occurrences'] = (int) $r['occurrences'];
		}
		return array( $rows ?: array(), $total );
	}

	public function unread_count( int $user_id ): int {
		global $wpdb;
		$cached = wp_cache_get( 'unread_' . $user_id, 'bxc_notifications' );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		$t = Schema::table( 'notifications' );
		$c = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE user_id = %d AND read_at IS NULL", $user_id ) ); // phpcs:ignore
		wp_cache_set( 'unread_' . $user_id, $c, 'bxc_notifications', 60 );
		return $c;
	}

	public function mark_read( int $id, int $user_id ): bool {
		global $wpdb;
		$t  = Schema::table( 'notifications' );
		$ok = (bool) $wpdb->query( $wpdb->prepare( "UPDATE $t SET read_at = %s WHERE id = %d AND user_id = %d AND read_at IS NULL", current_time( 'mysql', true ), $id, $user_id ) ); // phpcs:ignore
		wp_cache_delete( 'unread_' . $user_id, 'bxc_notifications' );
		return $ok;
	}

	public function mark_all_read( int $user_id ): int {
		global $wpdb;
		$t = Schema::table( 'notifications' );
		$n = (int) $wpdb->query( $wpdb->prepare( "UPDATE $t SET read_at = %s WHERE user_id = %d AND read_at IS NULL", current_time( 'mysql', true ), $user_id ) ); // phpcs:ignore
		wp_cache_delete( 'unread_' . $user_id, 'bxc_notifications' );
		return $n;
	}
}
