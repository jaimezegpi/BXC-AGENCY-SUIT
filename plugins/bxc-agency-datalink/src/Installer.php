<?php
namespace BXC\DataLink;

defined( 'ABSPATH' ) || exit;

/** Esquema propio (prefijo bxc_dl_) y migraciones versionadas. */
final class Installer {
	public const DB_VERSION = 1;
	public const OPTION     = 'bxc_dl_db_version';
	public const CRON       = 'bxc_dl_daily_maintenance';

	public static function t( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'bxc_dl_' . $name;
	}

	public static function activate(): void {
		self::install();
		Keys::ensure_site_id();
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( strtotime( 'tomorrow 03:15 UTC' ), 'daily', self::CRON );
		}
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON );
	}

	public static function maybe_upgrade(): void {
		if ( (int) get_option( self::OPTION ) < self::DB_VERSION ) {
			self::install();
		}
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( strtotime( 'tomorrow 03:15 UTC' ), 'daily', self::CRON );
		}
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$sql = array(
			// Métricas diarias agregadas (sin datos personales).
			'CREATE TABLE ' . self::t( 'daily' ) . " (
				day date NOT NULL,
				pageviews int unsigned NOT NULL DEFAULT 0,
				visitors int unsigned NOT NULL DEFAULT 0,
				sessions int unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (day)
			) $c;",
			'CREATE TABLE ' . self::t( 'pages' ) . " (
				day date NOT NULL,
				path varchar(191) NOT NULL,
				title varchar(200) NOT NULL DEFAULT '',
				views int unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (day, path)
			) $c;",
			'CREATE TABLE ' . self::t( 'referrers' ) . " (
				day date NOT NULL,
				host varchar(191) NOT NULL,
				sessions int unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (day, host)
			) $c;",
			'CREATE TABLE ' . self::t( 'campaigns' ) . " (
				day date NOT NULL,
				ckey char(32) NOT NULL,
				source varchar(100) NOT NULL DEFAULT '',
				medium varchar(100) NOT NULL DEFAULT '',
				campaign varchar(150) NOT NULL DEFAULT '',
				sessions int unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (day, ckey)
			) $c;",
			// Huellas efímeras (hash diario) para no contar dos veces visitantes/sesiones/páginas. Se borran a los 2 días.
			'CREATE TABLE ' . self::t( 'seen' ) . " (
				hash char(40) NOT NULL,
				day date NOT NULL,
				PRIMARY KEY  (hash),
				KEY day (day)
			) $c;",
			'CREATE TABLE ' . self::t( 'forms' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				form_id bigint(20) unsigned NOT NULL DEFAULT 0,
				form_title varchar(200) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'sent',
				page varchar(255) NOT NULL DEFAULT '',
				referrer varchar(191) NOT NULL DEFAULT '',
				utm_source varchar(100) NOT NULL DEFAULT '',
				utm_medium varchar(100) NOT NULL DEFAULT '',
				utm_campaign varchar(150) NOT NULL DEFAULT '',
				utm_term varchar(100) NOT NULL DEFAULT '',
				utm_content varchar(100) NOT NULL DEFAULT '',
				extra text NULL,
				PRIMARY KEY  (id),
				KEY created_at (created_at),
				KEY form_id (form_id)
			) $c;",
			'CREATE TABLE ' . self::t( 'activity' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				user_login varchar(60) NOT NULL DEFAULT '',
				role varchar(60) NOT NULL DEFAULT '',
				action varchar(40) NOT NULL,
				severity varchar(10) NOT NULL DEFAULT 'info',
				object_type varchar(40) NOT NULL DEFAULT '',
				object_id varchar(64) NOT NULL DEFAULT '',
				object_title varchar(200) NOT NULL DEFAULT '',
				details text NULL,
				PRIMARY KEY  (id),
				KEY created_at (created_at),
				KEY action (action)
			) $c;",
			'CREATE TABLE ' . self::t( 'nonces' ) . " (
				nonce char(64) NOT NULL,
				created_at int unsigned NOT NULL,
				PRIMARY KEY  (nonce),
				KEY created_at (created_at)
			) $c;",
			'CREATE TABLE ' . self::t( 'log' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				ip varchar(45) NOT NULL DEFAULT '',
				method varchar(8) NOT NULL DEFAULT '',
				endpoint varchar(100) NOT NULL DEFAULT '',
				kid varchar(16) NOT NULL DEFAULT '',
				result varchar(30) NOT NULL,
				PRIMARY KEY  (id),
				KEY created_at (created_at)
			) $c;",
		);
		foreach ( $sql as $q ) {
			dbDelta( $q );
		}
		update_option( self::OPTION, self::DB_VERSION, false );
	}

	/** Mantenimiento diario: retención, huellas, nonces y registro de conexiones. @return array<string,int> */
	public static function maintenance(): array {
		global $wpdb;
		$s   = Settings::all();
		$now = time();
		$out = array();
		$day = static fn( int $days ) => gmdate( 'Y-m-d', $now - $days * DAY_IN_SECONDS );
		$dt  = static fn( int $days ) => gmdate( 'Y-m-d H:i:s', $now - $days * DAY_IN_SECONDS );
		$out['seen']      = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t( 'seen' ) . ' WHERE day < %s', $day( 2 ) ) ); // phpcs:ignore
		$out['nonces']    = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t( 'nonces' ) . ' WHERE created_at < %d', $now - 2 * Auth::WINDOW ) ); // phpcs:ignore
		$out['log']       = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t( 'log' ) . ' WHERE created_at < %s', $dt( 90 ) ) ); // phpcs:ignore
		$out['forms']     = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t( 'forms' ) . ' WHERE created_at < %s', $dt( (int) $s['retention_forms'] ) ) ); // phpcs:ignore
		$out['activity']  = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t( 'activity' ) . ' WHERE created_at < %s', $dt( (int) $s['retention_activity'] ) ) ); // phpcs:ignore
		$cut              = $day( (int) $s['retention_traffic'] );
		$out['traffic']   = 0;
		foreach ( array( 'daily', 'pages', 'referrers', 'campaigns' ) as $t ) {
			$out['traffic'] += (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t( $t ) . ' WHERE day < %s', $cut ) ); // phpcs:ignore
		}
		Forms::trim_extra();
		return $out;
	}
}
