<?php
/** Desinstalación de BXC DATA-LINK: elimina tablas, opciones, transitorios y tareas programadas. */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
global $wpdb;
foreach ( array( 'daily', 'pages', 'referrers', 'campaigns', 'seen', 'forms', 'activity', 'nonces', 'log' ) as $t ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'bxc_dl_' . $t ); // phpcs:ignore
}
foreach ( array( 'bxc_dl_db_version', 'bxc_dl_settings', 'bxc_dl_site_id', 'bxc_dl_keys' ) as $o ) {
	delete_option( $o );
}
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_%bxc\_dl\_%' OR option_name LIKE '\_transient\_timeout\_%bxc\_dl\_%'" ); // phpcs:ignore
wp_clear_scheduled_hook( 'bxc_dl_daily_maintenance' );
