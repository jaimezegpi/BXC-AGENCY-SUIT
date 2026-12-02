<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
global $wpdb;
foreach ( array( 'hits', 'sessions', 'daily', 'leads', 'deliveries', 'nonces' ) as $t ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bxc_stats_$t" ); // phpcs:ignore
}
foreach ( array( 'bxc_stats_event', 'bxc_stats_funnel', 'bxc_stats_schedule' ) as $pt ) {
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", $pt ) ); // phpcs:ignore
	foreach ( $ids as $id ) {
		wp_delete_post( (int) $id, true );
	}
}
// Relaciones de la suite (solo si el Core creó su tabla).
$rel = $wpdb->prefix . 'bxc_relations';
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $rel ) ) ) === $rel ) {
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$rel} WHERE source_module = %s OR target_module = %s", 'stats', 'stats' ) ); // phpcs:ignore
}
// Opciones propias (bxc_stats_settings, _salt, _js_config, _rolled, _migration, _activity, _mode, _granted_caps…). No toca la tabla de BXC-Stats 1.x.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'bxc\_stats\_%' OR option_name LIKE '\_transient%bxc\_stats\_%'" ); // phpcs:ignore
// Tareas de ambos modos: Action Scheduler (con el Core) y WP-Cron (independiente).
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	foreach ( array( 'stats.rollup', 'stats.dispatch', 'stats.cleanup', 'stats.anomaly' ) as $job ) {
		as_unschedule_all_actions( 'bxc_core_job', array( array( 'job' => $job, 'args' => array(), 'attempt' => 1 ) ), 'bxc-agency' );
	}
}
wp_unschedule_hook( 'bxc_stats_job' );
foreach ( wp_roles()->roles as $role => $def ) {
	$r = get_role( $role );
	foreach ( array( 'bxc_stats_view', 'bxc_stats_edit', 'bxc_stats_reports', 'bxc_stats_export', 'bxc_stats_leads' ) as $cap ) {
		$r && $r->remove_cap( $cap );
	}
}
