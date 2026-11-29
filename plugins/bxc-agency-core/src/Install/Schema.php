<?php
namespace BXC\Core\Install;

defined( 'ABSPATH' ) || exit;

/**
 * Tablas propias del Core (alto volumen / relaciones). Se crean con dbDelta: idempotente.
 */
final class Schema {
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'bxc_' . $name;
	}

	/** @return string[] */
	public static function tables(): array {
		return array( 'relations', 'audit', 'logs', 'notifications', 'media' );
	}

	public static function create(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();

		$sql   = array();
		$sql[] = 'CREATE TABLE ' . self::table( 'relations' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source_module varchar(64) NOT NULL,
			source_id bigint(20) unsigned NOT NULL,
			target_module varchar(64) NOT NULL,
			target_id bigint(20) unsigned NOT NULL,
			relation_type varchar(64) NOT NULL DEFAULT 'related',
			created_at datetime NOT NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY uniq_relation (source_module,source_id,target_module,target_id,relation_type),
			KEY target (target_module,target_id)
		) $c;";

		$sql[] = 'CREATE TABLE ' . self::table( 'audit' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			module varchar(64) NOT NULL DEFAULT 'core',
			action varchar(100) NOT NULL,
			object_type varchar(64) NOT NULL DEFAULT '',
			object_id varchar(64) NOT NULL DEFAULT '',
			message text NOT NULL,
			context longtext NULL,
			ip varchar(45) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY module (module),
			KEY object (object_type,object_id)
		) $c;";

		$sql[] = 'CREATE TABLE ' . self::table( 'logs' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			level varchar(16) NOT NULL DEFAULT 'error',
			source varchar(64) NOT NULL DEFAULT 'core',
			message text NOT NULL,
			context longtext NULL,
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY level (level)
		) $c;";

		$sql[] = 'CREATE TABLE ' . self::table( 'notifications' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			module varchar(64) NOT NULL DEFAULT 'core',
			level varchar(16) NOT NULL DEFAULT 'info',
			title varchar(191) NOT NULL,
			message text NOT NULL,
			link varchar(255) NOT NULL DEFAULT '',
			group_key varchar(191) NOT NULL DEFAULT '',
			occurrences int(10) unsigned NOT NULL DEFAULT 1,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			read_at datetime NULL,
			PRIMARY KEY  (id),
			KEY user_read (user_id,read_at),
			KEY user_group (user_id,group_key),
			KEY updated_at (updated_at)
		) $c;";

		$sql[] = 'CREATE TABLE ' . self::table( 'media' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			module varchar(64) NOT NULL,
			client_id bigint(20) unsigned NOT NULL DEFAULT 0,
			title varchar(191) NOT NULL DEFAULT '',
			visibility varchar(16) NOT NULL DEFAULT 'private',
			file_path varchar(255) NOT NULL,
			thumb_path varchar(255) NOT NULL DEFAULT '',
			mime varchar(100) NOT NULL DEFAULT '',
			size bigint(20) unsigned NOT NULL DEFAULT 0,
			width int(10) unsigned NOT NULL DEFAULT 0,
			height int(10) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY module (module),
			KEY client_id (client_id),
			KEY created_at (created_at)
		) $c;";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}
	}
}
