<?php
/**
 * Plugin Name:       BXC Agency CAMPAIGNS
 * Description:       Administrador central de campañas digitales de BXC Agency Suite.
 * Version:           1.0.1
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Requires Plugins:  bxc-agency-core
 * Update URI:        https://github.com/jaimezegpi/bxc-agency-suit
 * Author:            BXC Agency
 * License:           GPL-2.0-or-later
 * Text Domain:       bxc-agency-campaigns
 */

defined( 'ABSPATH' ) || exit;

define( 'BXC_CAMPAIGNS_VERSION', '1.0.1' );
define( 'BXC_CAMPAIGNS_FILE', __FILE__ );
define( 'BXC_CAMPAIGNS_DIR', plugin_dir_path( __FILE__ ) );
define( 'BXC_CAMPAIGNS_URL', plugin_dir_url( __FILE__ ) );
define( 'BXC_CAMPAIGNS_REQUIRES_CORE', '1.1.0' );

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'BXC\\Campaigns\\';
		if ( 0 === strpos( $class, $prefix ) ) {
			$file = BXC_CAMPAIGNS_DIR . 'src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! function_exists( 'bxc_core_is_compatible' ) || ! bxc_core_is_compatible( BXC_CAMPAIGNS_REQUIRES_CORE ) ) {
			add_action(
				'admin_notices',
				static function () {
					printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( sprintf( 'BXC Agency CAMPAIGNS requiere BXC Agency Core %s o superior activo. El módulo no se ha inicializado.', BXC_CAMPAIGNS_REQUIRES_CORE ) ) );
				}
			);
			return;
		}
		\BXC\Campaigns\Module::boot();
	},
	10
);

register_activation_hook( __FILE__, static function () {
	if ( class_exists( '\\BXC\\Campaigns\\Installer' ) ) {
		\BXC\Campaigns\Installer::activate();
	}
} );
