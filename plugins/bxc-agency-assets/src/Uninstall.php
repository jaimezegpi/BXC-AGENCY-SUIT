<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
global $wpdb;
// Elimina registros, archivos del Media Manager del módulo, términos y relaciones.
foreach ( get_posts( array( 'post_type' => 'bxc_asset', 'numberposts' => -1, 'fields' => 'ids', 'post_status' => 'any' ) ) as $id ) {
	wp_delete_post( $id, true );
}
$up = wp_upload_dir( null, false );
foreach ( array( 'bxc-agency', 'bxc-agency-public' ) as $dir ) {
	$base = trailingslashit( $up['basedir'] ) . $dir . '/assets';
	if ( is_dir( $base ) ) {
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $it as $f ) {
			$f->isDir() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() ); // phpcs:ignore
		}
		rmdir( $base ); // phpcs:ignore
	}
}
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}bxc_media WHERE module = %s", 'assets' ) ); // phpcs:ignore
foreach ( array( 'bxc_asset_folder', 'bxc_asset_collection', 'bxc_asset_category' ) as $tax ) {
	$terms = $wpdb->get_col( $wpdb->prepare( "SELECT t.term_id FROM {$wpdb->term_taxonomy} t WHERE t.taxonomy = %s", $tax ) ); // phpcs:ignore
	foreach ( $terms as $tid ) {
		$wpdb->delete( $wpdb->term_taxonomy, array( 'term_id' => $tid, 'taxonomy' => $tax ) );
		$wpdb->delete( $wpdb->terms, array( 'term_id' => $tid ) );
	}
}
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}bxc_relations WHERE source_module = %s OR target_module = %s", 'assets', 'assets' ) ); // phpcs:ignore
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'bxc\_assets\_%'" ); // phpcs:ignore
