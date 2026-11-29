<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
global $wpdb;
foreach ( array( 'bxc_timeup_checks', 'bxc_timeup_daily', 'bxc_timeup_incidents', 'bxc_timeup_events' ) as $t ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}$t" ); // phpcs:ignore
}
$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'bxc_monitor' ) ); // phpcs:ignore
foreach ( $ids as $id ) {
	wp_delete_post( (int) $id, true );
}
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}bxc_relations WHERE source_module = %s OR target_module = %s", 'timeup', 'timeup' ) ); // phpcs:ignore
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'bxc\_timeup\_%' OR option_name LIKE '\_transient%bxc\_timeup\_%'" ); // phpcs:ignore
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	foreach ( array( 'timeup.dispatch', 'timeup.cleanup' ) as $job ) {
		as_unschedule_all_actions( 'bxc_core_job', array( array( 'job' => $job, 'args' => array(), 'attempt' => 1 ) ), 'bxc-agency' );
	}
}
