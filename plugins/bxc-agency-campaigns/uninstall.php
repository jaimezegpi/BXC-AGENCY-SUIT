<?php
/**
 * Desinstalación de BXC Agency CAMPAIGNS: los datos se conservan salvo que la opción
 * bxc_campaigns_delete_data esté activada (acción explícita y documentada en README).
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
if ( ! get_option( 'bxc_campaigns_delete_data' ) ) {
	return;
}
require_once __DIR__ . '/src/Uninstall.php';
