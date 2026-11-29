<?php
namespace BXC\Reports;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/** Borrado total (solo si bxc_reports_delete_data está activa): versiones, archivos, informes, opciones. */
global $wpdb;
$t = $wpdb->prefix . 'bxc_report_versions';
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t ) { // phpcs:ignore
	$mids = $wpdb->get_col( "SELECT html_media_id FROM $t UNION SELECT pdf_media_id FROM $t" ); // phpcs:ignore
	if ( function_exists( 'bxc_core_service' ) ) {
		foreach ( array_filter( array_map( 'intval', $mids ) ) as $m ) {
			bxc_core_service( 'media' )->delete( $m );
		}
	}
	$wpdb->query( "DROP TABLE IF EXISTS $t" ); // phpcs:ignore
}
foreach ( get_posts( array( 'post_type' => 'bxc_report', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $pid ) {
	wp_delete_post( $pid, true );
}
foreach ( array( 'bxc_reports_db_version', 'bxc_reports_version', 'bxc_reports_templates', 'bxc_reports_delete_data' ) as $o ) {
	delete_option( $o );
}
$up = wp_upload_dir( null, false );
$fd = trailingslashit( $up['basedir'] ) . 'bxc-reports-fonts';
if ( is_dir( $fd ) ) {
	foreach ( (array) glob( $fd . '/*' ) as $f ) {
		@unlink( $f ); // phpcs:ignore
	}
	foreach ( array( '.htaccess' ) as $h ) {
		@unlink( $fd . '/' . $h ); // phpcs:ignore
	}
	@rmdir( $fd ); // phpcs:ignore
}
foreach ( array( 'bxc_reports_view', 'bxc_reports_edit', 'bxc_reports_delete', 'bxc_reports_publish' ) as $cap ) {
	foreach ( wp_roles()->role_objects as $role ) {
		$role->remove_cap( $cap );
	}
}
