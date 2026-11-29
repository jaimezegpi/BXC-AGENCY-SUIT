<?php
/**
 * Desinstalación de BXC Agency ASSETS: los datos se conservan salvo que la opción
 * bxc_assets_delete_data esté activada (acción explícita y documentada en README).
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
if ( ! get_option( 'bxc_assets_delete_data' ) ) {
	return;
}
require_once __DIR__ . '/src/Uninstall.php';
