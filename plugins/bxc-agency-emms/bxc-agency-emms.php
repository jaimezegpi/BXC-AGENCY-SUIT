<?php
/**
 * Plugin Name:       BXC Agency EMMS
 * Description:       Generador profesional de emailings: editor visual por filas y columnas, HTML compatible con Outlook, URL general con UTM, validación, vista pública y exportación ZIP.
 * Version:           1.0.1
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Requires Plugins:  bxc-agency-core
 * Update URI:        https://github.com/jaimezegpi/bxc-agency-suit
 * Author:            BXC Agency
 * License:           GPL-2.0-or-later
 * Text Domain:       bxc-agency-emms
 */

defined( 'ABSPATH' ) || exit;

define( 'BXC_EMMS_VERSION', '1.0.1' );
define( 'BXC_EMMS_FILE', __FILE__ );
define( 'BXC_EMMS_DIR', plugin_dir_path( __FILE__ ) );
define( 'BXC_EMMS_URL', plugin_dir_url( __FILE__ ) );
define( 'BXC_EMMS_REQUIRES_CORE', '1.1.0' );

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'BXC\\Emms\\';
		if ( 0 === strpos( $class, $prefix ) ) {
			$file = BXC_EMMS_DIR . 'src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! function_exists( 'bxc_core_is_compatible' ) || ! bxc_core_is_compatible( BXC_EMMS_REQUIRES_CORE ) ) {
			add_action(
				'admin_notices',
				static function () {
					printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( sprintf( 'BXC Agency EMMS requiere BXC Agency Core %s o superior activo. El módulo no se ha inicializado.', BXC_EMMS_REQUIRES_CORE ) ) );
				}
			);
			return;
		}
		\BXC\Emms\Module::boot();
	},
	10
);

register_activation_hook( __FILE__, static function () {
	if ( class_exists( '\\BXC\\Emms\\Installer' ) ) {
		\BXC\Emms\Installer::activate();
	}
} );
