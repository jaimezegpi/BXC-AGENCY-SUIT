<?php
namespace BXC\Timeup;

defined( 'ABSPATH' ) || exit;

/** Tablas propias: el histórico de inspecciones es de alto volumen y no debe ir en CPT. */
final class Installer {
	public const DB_VERSION = 1;

	public static function activate(): void {
		self::install();
		update_option( 'bxc_timeup_version', BXC_TIMEUP_VERSION, false );
	}

	public static function maybe_upgrade(): void {
		if ( (int) get_option( 'bxc_timeup_db_version' ) < self::DB_VERSION ) {
			self::install();
		}
		if ( get_option( 'bxc_timeup_version' ) !== BXC_TIMEUP_VERSION ) {
			update_option( 'bxc_timeup_version', BXC_TIMEUP_VERSION, false );
		}
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$p = $wpdb->prefix;
		dbDelta(
			"CREATE TABLE {$p}bxc_timeup_checks (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				monitor_id bigint(20) unsigned NOT NULL,
				checked_at datetime NOT NULL,
				state varchar(10) NOT NULL,
				status_code smallint(5) unsigned NOT NULL DEFAULT 0,
				response_ms int(10) unsigned NOT NULL DEFAULT 0,
				ssl_days smallint(6) NULL,
				failed varchar(255) NOT NULL DEFAULT '',
				message varchar(255) NOT NULL DEFAULT '',
				results longtext NULL,
				manual tinyint(1) NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY monitor_time (monitor_id, checked_at),
				KEY checked_at (checked_at)
			) $c;
			CREATE TABLE {$p}bxc_timeup_daily (
				monitor_id bigint(20) unsigned NOT NULL,
				day date NOT NULL,
				checks int(10) unsigned NOT NULL DEFAULT 0,
				up int(10) unsigned NOT NULL DEFAULT 0,
				degraded int(10) unsigned NOT NULL DEFAULT 0,
				down int(10) unsigned NOT NULL DEFAULT 0,
				sum_ms bigint(20) unsigned NOT NULL DEFAULT 0,
				timed int(10) unsigned NOT NULL DEFAULT 0,
				min_ms int(10) unsigned NOT NULL DEFAULT 0,
				max_ms int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (monitor_id, day),
				KEY day (day)
			) $c;
			CREATE TABLE {$p}bxc_timeup_incidents (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				monitor_id bigint(20) unsigned NOT NULL,
				check_key varchar(20) NOT NULL,
				severity varchar(10) NOT NULL,
				status varchar(10) NOT NULL DEFAULT 'open',
				title varchar(255) NOT NULL,
				message text NULL,
				started_at datetime NOT NULL,
				last_seen_at datetime NOT NULL,
				resolved_at datetime NULL,
				notified_at datetime NULL,
				notify_count int(10) unsigned NOT NULL DEFAULT 0,
				occurrences int(10) unsigned NOT NULL DEFAULT 1,
				acknowledged_by bigint(20) unsigned NOT NULL DEFAULT 0,
				task_id bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY monitor_status (monitor_id, status),
				KEY status_sev (status, severity),
				KEY started_at (started_at)
			) $c;
			CREATE TABLE {$p}bxc_timeup_events (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				monitor_id bigint(20) unsigned NOT NULL,
				kind varchar(20) NOT NULL,
				severity varchar(10) NOT NULL DEFAULT 'info',
				title varchar(255) NOT NULL,
				data longtext NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY monitor_kind (monitor_id, kind, created_at),
				KEY created_at (created_at)
			) $c;"
		);
		update_option( 'bxc_timeup_db_version', self::DB_VERSION, false );
	}
}
