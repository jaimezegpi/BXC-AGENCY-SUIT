<?php
/**
 * Plugin Name:       BXC Agency Core
 * Description:       Núcleo de BXC Agency Suite: Design System, acceso, clientes, relaciones, URL/UTM, media, notificaciones, scheduler, auditoría, registro de módulos y dashboard Front-End.
 * Version:           1.4.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Update URI:        https://github.com/jaimezegpi/bxc-agency-suit
 * Author:            BXC Agency
 * License:           GPL-2.0-or-later
 * Text Domain:       bxc-agency-core
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'BXC_CORE_VERSION', '1.4.0' );
define( 'BXC_CORE_DB_VERSION', 1 );
define( 'BXC_CORE_FILE', __FILE__ );
define( 'BXC_CORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'BXC_CORE_URL', plugin_dir_url( __FILE__ ) );
define( 'BXC_CORE_MIN_PHP', '8.1' );
define( 'BXC_CORE_MIN_WP', '6.4' );

if ( version_compare( PHP_VERSION, BXC_CORE_MIN_PHP, '<' ) || version_compare( get_bloginfo( 'version' ), BXC_CORE_MIN_WP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html( sprintf( 'BXC Agency Core requiere PHP %s+ y WordPress %s+. El plugin no se ha inicializado.', BXC_CORE_MIN_PHP, BXC_CORE_MIN_WP ) )
			);
		}
	);
	return;
}

// Action Scheduler (GPL-3.0) se carga en el include del plugin; gestiona sus propias versiones si otro plugin lo incluye.
if ( file_exists( BXC_CORE_DIR . 'lib/action-scheduler/action-scheduler.php' ) ) {
	require_once BXC_CORE_DIR . 'lib/action-scheduler/action-scheduler.php';
}

require_once BXC_CORE_DIR . 'src/Support/Autoloader.php';
\BXC\Core\Support\Autoloader::register( 'BXC\\Core\\', BXC_CORE_DIR . 'src/' );
require_once BXC_CORE_DIR . 'src/functions.php';

register_activation_hook( __FILE__, array( \BXC\Core\Install\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \BXC\Core\Install\Installer::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \BXC\Core\Plugin::class, 'boot' ), 5 );
