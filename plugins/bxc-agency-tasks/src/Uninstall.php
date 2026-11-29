<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
global $wpdb;
foreach ( array( 'bxc_tasks', 'bxc_task_users', 'bxc_task_deps', 'bxc_task_comments' ) as $t ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}$t" ); // phpcs:ignore
}
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}bxc_relations WHERE source_module = %s OR target_module = %s", 'tasks', 'tasks' ) ); // phpcs:ignore
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'bxc\_tasks\_%'" ); // phpcs:ignore
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'bxc_core_job', array( array( 'job' => 'tasks.reminders', 'args' => array(), 'attempt' => 1 ) ), 'bxc-agency' );
}
