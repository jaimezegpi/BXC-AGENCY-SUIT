<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
global $wpdb;
foreach ( get_posts( array( 'post_type' => 'bxc_emailing', 'numberposts' => -1, 'fields' => 'ids', 'post_status' => 'any' ) ) as $id ) {
	wp_delete_post( $id, true );
}
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}bxc_relations WHERE source_module = %s OR target_module = %s", 'emms', 'emms' ) ); // phpcs:ignore
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'bxc\_emms\_%'" ); // phpcs:ignore
