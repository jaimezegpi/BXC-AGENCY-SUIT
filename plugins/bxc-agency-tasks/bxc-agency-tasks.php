<?php
/**
 * Plugin Name:       BXC Agency TASKS
 * Description:       Gestión de tareas y productividad de BXC Agency Suite: Kanban, lista, calendario, cronograma, subtareas, dependencias, comentarios y notificaciones.
 * Version:           1.0.1
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Requires Plugins:  bxc-agency-core
 * Update URI:        https://github.com/jaimezegpi/bxc-agency-suit
 * Author:            BXC Agency
 * License:           GPL-2.0-or-later
 * Text Domain:       bxc-agency-tasks
 */

defined( 'ABSPATH' ) || exit;

define( 'BXC_TASKS_VERSION', '1.0.1' );
define( 'BXC_TASKS_FILE', __FILE__ );
define( 'BXC_TASKS_DIR', plugin_dir_path( __FILE__ ) );
define( 'BXC_TASKS_URL', plugin_dir_url( __FILE__ ) );
define( 'BXC_TASKS_REQUIRES_CORE', '1.1.0' );

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'BXC\\Tasks\\';
		if ( 0 === strpos( $class, $prefix ) ) {
			$file = BXC_TASKS_DIR . 'src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! function_exists( 'bxc_core_is_compatible' ) || ! bxc_core_is_compatible( BXC_TASKS_REQUIRES_CORE ) ) {
			add_action(
				'admin_notices',
				static function () {
					printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( sprintf( 'BXC Agency TASKS requiere BXC Agency Core %s o superior activo. El módulo no se ha inicializado.', BXC_TASKS_REQUIRES_CORE ) ) );
				}
			);
			return;
		}
		\BXC\Tasks\Module::boot();
	},
	10
);

register_activation_hook( __FILE__, static function () {
	if ( class_exists( '\\BXC\\Tasks\\Installer' ) ) {
		\BXC\Tasks\Installer::activate();
	}
} );
