<?php
namespace BXC\Reports;

defined( 'ABSPATH' ) || exit;

/** Tabla de versiones generadas (migración versionada e idempotente). */
final class Installer {
	public const DB_VERSION = 1;

	public static function t(): string {
		global $wpdb;
		return $wpdb->prefix . 'bxc_report_versions';
	}

	public static function activate(): void {
		self::install();
		update_option( 'bxc_reports_version', BXC_REPORTS_VERSION, false );
	}

	public static function maybe_upgrade(): void {
		if ( (int) get_option( 'bxc_reports_db_version' ) < self::DB_VERSION ) {
			self::install();
		}
		if ( get_option( 'bxc_reports_version' ) !== BXC_REPORTS_VERSION ) {
			update_option( 'bxc_reports_version', BXC_REPORTS_VERSION, false );
		}
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . self::t() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				report_id bigint(20) unsigned NOT NULL,
				version int(10) unsigned NOT NULL DEFAULT 1,
				status varchar(10) NOT NULL DEFAULT 'queued',
				mode varchar(10) NOT NULL DEFAULT 'inline',
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				client_id bigint(20) unsigned NOT NULL DEFAULT 0,
				title varchar(255) NOT NULL DEFAULT '',
				period_from date NULL,
				period_to date NULL,
				data_as_of datetime NULL,
				definition longtext NULL,
				snapshot longtext NULL,
				html_media_id bigint(20) unsigned NOT NULL DEFAULT 0,
				pdf_media_id bigint(20) unsigned NOT NULL DEFAULT 0,
				pdf_pages int(10) unsigned NOT NULL DEFAULT 0,
				pdf_size bigint(20) unsigned NOT NULL DEFAULT 0,
				error varchar(255) NULL,
				duration_ms int(10) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				finished_at datetime NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY report_version (report_id, version),
				KEY status (status),
				KEY created_at (created_at)
			) $c;"
		);
		update_option( 'bxc_reports_db_version', self::DB_VERSION, false );
	}
}
