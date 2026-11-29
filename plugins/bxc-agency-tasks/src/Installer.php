<?php
namespace BXC\Tasks;

defined( 'ABSPATH' ) || exit;

/** Tablas propias (consultas por fecha/responsable/estado a escala). */
final class Installer {
	public const DB_VERSION = 1;

	public static function activate(): void {
		self::install();
		update_option( 'bxc_tasks_version', BXC_TASKS_VERSION, false );
	}

	public static function maybe_upgrade(): void {
		if ( (int) get_option( 'bxc_tasks_db_version' ) < self::DB_VERSION ) {
			self::install();
		}
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$p = $wpdb->prefix;
		dbDelta(
			"CREATE TABLE {$p}bxc_tasks (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
				title varchar(255) NOT NULL,
				description longtext NULL,
				status varchar(20) NOT NULL DEFAULT 'pending',
				priority varchar(10) NOT NULL DEFAULT 'normal',
				client_id bigint(20) unsigned NOT NULL DEFAULT 0,
				campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
				project varchar(120) NOT NULL DEFAULT '',
				owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
				created_by bigint(20) unsigned NOT NULL DEFAULT 0,
				start_date date NULL,
				due_date date NULL,
				progress tinyint(3) unsigned NOT NULL DEFAULT 0,
				position double NOT NULL DEFAULT 0,
				tags text NULL,
				origin_module varchar(40) NOT NULL DEFAULT '',
				origin_id bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				completed_at datetime NULL,
				reminded_at datetime NULL,
				PRIMARY KEY  (id),
				KEY status_due (status, due_date),
				KEY owner_status (owner_id, status),
				KEY parent_id (parent_id),
				KEY client_id (client_id),
				KEY campaign_id (campaign_id),
				KEY origin (origin_module, origin_id)
			) $c;
			CREATE TABLE {$p}bxc_task_users (
				task_id bigint(20) unsigned NOT NULL,
				user_id bigint(20) unsigned NOT NULL,
				PRIMARY KEY  (task_id, user_id),
				KEY user_id (user_id)
			) $c;
			CREATE TABLE {$p}bxc_task_deps (
				task_id bigint(20) unsigned NOT NULL,
				depends_on bigint(20) unsigned NOT NULL,
				PRIMARY KEY  (task_id, depends_on),
				KEY depends_on (depends_on)
			) $c;
			CREATE TABLE {$p}bxc_task_comments (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				task_id bigint(20) unsigned NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				kind varchar(10) NOT NULL DEFAULT 'comment',
				body text NOT NULL,
				progress tinyint(3) unsigned NULL,
				created_at datetime NOT NULL,
				updated_at datetime NULL,
				PRIMARY KEY  (id),
				KEY task_id (task_id)
			) $c;"
		);
		update_option( 'bxc_tasks_db_version', self::DB_VERSION, false );
	}
}
