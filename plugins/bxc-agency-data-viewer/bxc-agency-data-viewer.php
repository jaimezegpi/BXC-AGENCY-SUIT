<?php
/**
 * Plugin Name:       BXC Agency DATA-VIEWER
 * Description:       Centro de datos de clientes: conecta el BXC STATS de cada sitio y muestra, en solo lectura, todo lo que mide (tráfico, adquisición, eventos, embudos, leads, informes y envíos).
 * Version:           2.0.1
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Requires Plugins:  bxc-agency-core
 * Author:            BXC Agency
 * License:           GPL-2.0-or-later
 * Text Domain:       bxc-agency-data-viewer
 */

defined( 'ABSPATH' ) || exit;

define( 'BXC_DATAVIEWER_VERSION', '2.0.1' );
define( 'BXC_DATAVIEWER_FILE', __FILE__ );
define( 'BXC_DATAVIEWER_DIR', plugin_dir_path( __FILE__ ) );
define( 'BXC_DATAVIEWER_URL', plugin_dir_url( __FILE__ ) );
define( 'BXC_DATAVIEWER_REQUIRES_CORE', '1.5.0' );

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'BXC\\DataViewer\\';
		if ( 0 === strpos( $class, $prefix ) ) {
			$file = BXC_DATAVIEWER_DIR . 'src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! function_exists( 'bxc_core_is_compatible' ) || ! bxc_core_is_compatible( BXC_DATAVIEWER_REQUIRES_CORE ) ) {
			add_action(
				'admin_notices',
				static function () {
					printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( sprintf( 'BXC Agency DATA-VIEWER requiere BXC Agency Core %s o superior activo. El módulo no se ha inicializado.', BXC_DATAVIEWER_REQUIRES_CORE ) ) );
				}
			);
			return;
		}
		\BXC\DataViewer\Module::boot();
	},
	10
);

register_activation_hook( __FILE__, static function () {
	if ( class_exists( '\\BXC\\DataViewer\\Installer' ) ) {
		\BXC\DataViewer\Installer::activate();
	}
} );
