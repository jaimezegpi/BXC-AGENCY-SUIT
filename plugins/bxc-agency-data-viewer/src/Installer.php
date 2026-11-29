<?php
namespace BXC\DataViewer;

defined( 'ABSPATH' ) || exit;

/** Caché local de datos sincronizados: los informes no consultan los sitios en tiempo real. */
final class Installer {
	public const DB_VERSION = 1;

	public static function t( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'bxc_dv_' . $name;
	}

	public static function activate(): void {
		self::install();
		update_option( 'bxc_dataviewer_version', BXC_DATAVIEWER_VERSION, false );
	}

	public static function maybe_upgrade(): void {
		if ( (int) get_option( 'bxc_dataviewer_db_version' ) < self::DB_VERSION ) {
			self::install();
		}
		if ( get_option( 'bxc_dataviewer_version' ) !== BXC_DATAVIEWER_VERSION ) {
			update_option( 'bxc_dataviewer_version', BXC_DATAVIEWER_VERSION, false );
		}
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$q = array(
			'CREATE TABLE ' . self::t( 'traffic' ) . " (
				site_id bigint(20) unsigned NOT NULL,
				day date NOT NULL,
				pageviews int unsigned NOT NULL DEFAULT 0,
				visitors int unsigned NOT NULL DEFAULT 0,
				sessions int unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (site_id, day)
			) $c;",
			'CREATE TABLE ' . self::t( 'pages' ) . " (
				site_id bigint(20) unsigned NOT NULL,
				day date NOT NULL,
				path varchar(191) NOT NULL,
				title varchar(200) NOT NULL DEFAULT '',
				views int unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (site_id, day, path)
			) $c;",
			'CREATE TABLE ' . self::t( 'referrers' ) . " (
				site_id bigint(20) unsigned NOT NULL,
				day date NOT NULL,
				host varchar(191) NOT NULL,
				sessions int unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (site_id, day, host)
			) $c;",
			'CREATE TABLE ' . self::t( 'campaigns' ) . " (
				site_id bigint(20) unsigned NOT NULL,
				day date NOT NULL,
				ckey char(32) NOT NULL,
				source varchar(100) NOT NULL DEFAULT '',
				medium varchar(100) NOT NULL DEFAULT '',
				campaign varchar(150) NOT NULL DEFAULT '',
				sessions int unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (site_id, day, ckey)
			) $c;",
			'CREATE TABLE ' . self::t( 'forms' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				site_id bigint(20) unsigned NOT NULL,
				remote_id bigint(20) unsigned NOT NULL,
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
				UNIQUE KEY site_remote (site_id, remote_id),
				KEY site_time (site_id, created_at)
			) $c;",
			'CREATE TABLE ' . self::t( 'activity' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				site_id bigint(20) unsigned NOT NULL,
				remote_id bigint(20) unsigned NOT NULL,
				created_at datetime NOT NULL,
				user_login varchar(60) NOT NULL DEFAULT '',
				role varchar(60) NOT NULL DEFAULT '',
				action varchar(40) NOT NULL,
				action_label varchar(80) NOT NULL DEFAULT '',
				severity varchar(10) NOT NULL DEFAULT 'info',
				object_type varchar(40) NOT NULL DEFAULT '',
				object_title varchar(200) NOT NULL DEFAULT '',
				details text NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY site_remote (site_id, remote_id),
				KEY site_time (site_id, created_at)
			) $c;",
			'CREATE TABLE ' . self::t( 'syncs' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				site_id bigint(20) unsigned NOT NULL,
				started_at datetime NOT NULL,
				finished_at datetime NULL,
				trigger_type varchar(10) NOT NULL DEFAULT 'auto',
				status varchar(10) NOT NULL DEFAULT 'running',
				stats text NULL,
				error varchar(255) NOT NULL DEFAULT '',
				duration_ms int unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY site_time (site_id, started_at)
			) $c;",
		);
		foreach ( $q as $sql ) {
			dbDelta( $sql );
		}
		update_option( 'bxc_dataviewer_db_version', self::DB_VERSION, false );
	}
}
