<?php
/**
 * Plugin Name:       BXC Agency TIMEUP
 * Description:       Monitoreo continuo de sitios y enlaces: disponibilidad, tiempos, SSL, DNS, dominio, cambios de contenido, cabeceras de seguridad, alertas con detección de recuperación.
 * Version:           1.0.2
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Requires Plugins:  bxc-agency-core
 * Update URI:        https://github.com/jaimezegpi/bxc-agency-suit
 * Author:            BXC Agency
 * License:           GPL-2.0-or-later
 * Text Domain:       bxc-agency-timeup
 */

defined( 'ABSPATH' ) || exit;

define( 'BXC_TIMEUP_VERSION', '1.0.2' );
define( 'BXC_TIMEUP_FILE', __FILE__ );
define( 'BXC_TIMEUP_DIR', plugin_dir_path( __FILE__ ) );
define( 'BXC_TIMEUP_URL', plugin_dir_url( __FILE__ ) );
define( 'BXC_TIMEUP_REQUIRES_CORE', '1.2.0' );

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'BXC\\Timeup\\';
		if ( 0 === strpos( $class, $prefix ) ) {
			$file = BXC_TIMEUP_DIR . 'src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! function_exists( 'bxc_core_is_compatible' ) || ! bxc_core_is_compatible( BXC_TIMEUP_REQUIRES_CORE ) ) {
			add_action(
				'admin_notices',
				static function () {
					printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( sprintf( 'BXC Agency TIMEUP requiere BXC Agency Core %s o superior activo. El módulo no se ha inicializado.', BXC_TIMEUP_REQUIRES_CORE ) ) );
				}
			);
			return;
		}
		\BXC\Timeup\Module::boot();
	},
	10
);

register_activation_hook( __FILE__, static function () {
	if ( class_exists( '\\BXC\\Timeup\\Installer' ) ) {
		\BXC\Timeup\Installer::activate();
	}
} );
