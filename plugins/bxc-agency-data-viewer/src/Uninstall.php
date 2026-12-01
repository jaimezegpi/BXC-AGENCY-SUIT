<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
global $wpdb;
// Tablas de caché de DATA-VIEWER 1.x (DATA-LINK), si existen.
foreach ( array( 'traffic', 'pages', 'referrers', 'campaigns', 'forms', 'activity', 'syncs' ) as $t ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bxc_dv_$t" ); // phpcs:ignore
}
$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'bxc_dlsite' ) ); // phpcs:ignore
foreach ( $ids as $id ) {
	wp_delete_post( (int) $id, true );
}
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}bxc_relations WHERE source_module = %s OR target_module = %s", 'dataviewer', 'dataviewer' ) ); // phpcs:ignore
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'bxc\_dataviewer\_%' OR option_name LIKE '\_transient%bxc\_dv\_%'" ); // phpcs:ignore
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	foreach ( array( 'dataviewer.check', 'dataviewer.dispatch', 'dataviewer.cleanup' ) as $job ) {
		as_unschedule_all_actions( 'bxc_core_job', array( array( 'job' => $job, 'args' => array(), 'attempt' => 1 ) ), 'bxc-agency' );
	}
}
