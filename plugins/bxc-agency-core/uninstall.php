<?php
/**
 * Desinstalación de BXC Agency Core.
 *
 * Por defecto NO elimina datos. Solo si en Configuración se activó "Eliminar datos al desinstalar"
 * (opción delete_data_on_uninstall) se borran tablas, opciones, clientes, archivos generados y capacidades.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$settings = get_option( 'bxc_core_settings', array() );
if ( empty( $settings['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;
foreach ( array( 'relations', 'audit', 'logs', 'notifications', 'media' ) as $t ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bxc_{$t}" ); // phpcs:ignore
}

$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'bxc_client' ) );
foreach ( $ids as $id ) {
	wp_delete_post( (int) $id, true );
}

$caps = (array) get_option( 'bxc_core_granted_caps', array() );
foreach ( wp_roles()->role_objects as $role ) {
	foreach ( $caps as $cap ) {
		$role->remove_cap( $cap );
	}
}
remove_role( 'developer' );
delete_metadata( 'user', 0, 'bxc_theme', '', true );
delete_metadata( 'user', 0, 'bxc_notification_prefs', '', true );

foreach ( array( 'bxc_core_settings', 'bxc_core_db_version', 'bxc_core_granted_caps', 'bxc_core_activated_at', 'bxc_core_flush_rewrite' ) as $opt ) {
	delete_option( $opt );
}

$up = wp_upload_dir( null, false );
foreach ( array( 'bxc-agency', 'bxc-agency-public' ) as $dir ) {
	$path = trailingslashit( $up['basedir'] ) . $dir;
	if ( is_dir( $path ) ) {
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $it as $f ) {
			$f->isDir() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() ); // phpcs:ignore
		}
		rmdir( $path ); // phpcs:ignore
	}
}
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'bxc-agency' );
}
