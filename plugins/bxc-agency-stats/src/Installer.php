<?php
namespace BXC\Stats;

defined( 'ABSPATH' ) || exit;

/**
 * Tablas propias (alto volumen, nunca en CPT). Migraciones versionadas e idempotentes (dbDelta).
 *
 * - hits:       cada página vista y cada evento (detalle; retención configurable, 395 días por defecto).
 * - sessions:   una fila por sesión con atribución (canal, UTM, referente), dispositivo y totales.
 * - daily:      agregados diarios por dimensión (rápidos para informes largos; retención 1100 días).
 * - leads:      envíos de formularios con datos personales CIFRADOS (opcional) y atribución.
 * - deliveries: registro de envíos de informes programados.
 * - nonces:     nonces de un solo uso de la conexión remota con DATA-VIEWER (2.2.0).
 */
final class Installer {
	public const DB_VERSION = 2;

	public static function t( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'bxc_stats_' . $name;
	}

	public static function activate(): void {
		self::install();
		Settings::ensure_salt();
		update_option( 'bxc_stats_version', BXC_STATS_VERSION, false );
		delete_transient( 'bxc_stats_schedules_ok' );
	}

	public static function maybe_upgrade(): void {
		if ( (int) get_option( 'bxc_stats_db_version' ) < self::DB_VERSION ) {
			self::install();
		}
		if ( get_option( 'bxc_stats_version' ) !== BXC_STATS_VERSION ) {
			Settings::ensure_salt();
			update_option( 'bxc_stats_version', BXC_STATS_VERSION, false );
			update_option( 'bxc_stats_flush_rewrite', 1, false ); // Retira la regla del panel en /bxc-stats/ de 2.1.0.
			Tracker::flush_config();
		}
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$h = self::t( 'hits' );
		$s = self::t( 'sessions' );
		$d = self::t( 'daily' );
		$l = self::t( 'leads' );
		$v = self::t( 'deliveries' );
		$n = self::t( 'nonces' );
		dbDelta(
			"CREATE TABLE $h (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				day date NOT NULL,
				session char(32) NOT NULL,
				visitor char(32) NOT NULL DEFAULT '',
				pv char(16) NOT NULL DEFAULT '',
				type tinyint(3) unsigned NOT NULL DEFAULT 1,
				event_key varchar(64) NOT NULL DEFAULT '',
				path varchar(190) NOT NULL DEFAULT '/',
				title varchar(200) NOT NULL DEFAULT '',
				post_id bigint(20) unsigned NOT NULL DEFAULT 0,
				label varchar(190) NOT NULL DEFAULT '',
				value decimal(14,2) NOT NULL DEFAULT 0,
				conversion tinyint(1) NOT NULL DEFAULT 0,
				engaged_ms int(10) unsigned NOT NULL DEFAULT 0,
				props text NULL,
				PRIMARY KEY  (id),
				KEY day_type (day, type),
				KEY session (session),
				KEY event_day (event_key, day),
				KEY path_day (path(100), day),
				KEY pv (pv),
				KEY post_day (post_id, day)
			) $c;
			CREATE TABLE $s (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				sid char(32) NOT NULL,
				visitor char(32) NOT NULL DEFAULT '',
				fp char(32) NOT NULL DEFAULT '',
				day date NOT NULL,
				started_at datetime NOT NULL,
				last_at datetime NOT NULL,
				entry_path varchar(190) NOT NULL DEFAULT '/',
				exit_path varchar(190) NOT NULL DEFAULT '/',
				pageviews smallint(5) unsigned NOT NULL DEFAULT 0,
				events smallint(5) unsigned NOT NULL DEFAULT 0,
				conversions smallint(5) unsigned NOT NULL DEFAULT 0,
				value decimal(14,2) NOT NULL DEFAULT 0,
				engaged_ms int(10) unsigned NOT NULL DEFAULT 0,
				referrer varchar(190) NOT NULL DEFAULT '',
				channel varchar(20) NOT NULL DEFAULT 'direct',
				utm_source varchar(100) NOT NULL DEFAULT '',
				utm_medium varchar(100) NOT NULL DEFAULT '',
				utm_campaign varchar(150) NOT NULL DEFAULT '',
				utm_term varchar(100) NOT NULL DEFAULT '',
				utm_content varchar(100) NOT NULL DEFAULT '',
				click_id varchar(10) NOT NULL DEFAULT '',
				device varchar(10) NOT NULL DEFAULT '',
				browser varchar(30) NOT NULL DEFAULT '',
				os varchar(30) NOT NULL DEFAULT '',
				country char(2) NOT NULL DEFAULT '',
				lang varchar(10) NOT NULL DEFAULT '',
				is_new tinyint(1) NOT NULL DEFAULT 0,
				user_logged tinyint(1) NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY sid (sid),
				KEY day_channel (day, channel),
				KEY campaign_day (utm_campaign(60), day),
				KEY last_at (last_at),
				KEY visitor (visitor),
				KEY fp_last (fp, last_at)
			) $c;
			CREATE TABLE $d (
				day date NOT NULL,
				dim varchar(16) NOT NULL,
				dhash char(32) NOT NULL,
				dkey varchar(190) NOT NULL DEFAULT '',
				pageviews int(10) unsigned NOT NULL DEFAULT 0,
				sessions int(10) unsigned NOT NULL DEFAULT 0,
				visitors int(10) unsigned NOT NULL DEFAULT 0,
				events int(10) unsigned NOT NULL DEFAULT 0,
				conversions int(10) unsigned NOT NULL DEFAULT 0,
				converted int(10) unsigned NOT NULL DEFAULT 0,
				value decimal(16,2) NOT NULL DEFAULT 0,
				engaged_ms bigint(20) unsigned NOT NULL DEFAULT 0,
				bounces int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (day, dim, dhash),
				KEY dim_day (dim, day)
			) $c;
			CREATE TABLE $l (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				session char(32) NOT NULL DEFAULT '',
				source varchar(20) NOT NULL DEFAULT '',
				form_ref varchar(60) NOT NULL DEFAULT '',
				form_title varchar(190) NOT NULL DEFAULT '',
				page varchar(190) NOT NULL DEFAULT '',
				channel varchar(20) NOT NULL DEFAULT '',
				referrer varchar(190) NOT NULL DEFAULT '',
				utm_source varchar(100) NOT NULL DEFAULT '',
				utm_medium varchar(100) NOT NULL DEFAULT '',
				utm_campaign varchar(150) NOT NULL DEFAULT '',
				utm_term varchar(100) NOT NULL DEFAULT '',
				utm_content varchar(100) NOT NULL DEFAULT '',
				click_id varchar(10) NOT NULL DEFAULT '',
				email_hash char(64) NOT NULL DEFAULT '',
				status varchar(12) NOT NULL DEFAULT 'new',
				data longtext NULL,
				PRIMARY KEY  (id),
				KEY created_at (created_at),
				KEY campaign (utm_campaign(60)),
				KEY email_hash (email_hash),
				KEY form_ref (form_ref)
			) $c;
			CREATE TABLE $v (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				schedule_id bigint(20) unsigned NOT NULL,
				created_at datetime NOT NULL,
				status varchar(10) NOT NULL,
				trigger_type varchar(10) NOT NULL DEFAULT 'cron',
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				recipients text NULL,
				subject varchar(255) NOT NULL DEFAULT '',
				period_from date NULL,
				period_to date NULL,
				attachments varchar(255) NOT NULL DEFAULT '',
				error text NULL,
				PRIMARY KEY  (id),
				KEY schedule_time (schedule_id, created_at)
			) $c;
			CREATE TABLE $n (
				nonce char(64) NOT NULL,
				created_at int(10) unsigned NOT NULL,
				PRIMARY KEY  (nonce),
				KEY created_at (created_at)
			) $c;"
		);
		update_option( 'bxc_stats_db_version', self::DB_VERSION, false );
	}
}
