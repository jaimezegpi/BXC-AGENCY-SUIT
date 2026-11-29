<?php
/**
 * Plugin Name:       BXC Agency DATA-LINK
 * Description:       Plugin cliente para sitios administrados: métricas de tráfico propias y ligeras, registros de Contact Form 7 y actividad administrativa, entregados de forma firmada (HMAC) solo a un BXC DATA-VIEWER autorizado.
 * Version:           1.1.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Update URI:        https://github.com/jaimezegpi/bxc-agency-suit
 * Author:            BXC Agency
 * License:           GPL-2.0-or-later
 * Text Domain:       bxc-agency-datalink
 */

defined( 'ABSPATH' ) || exit;

define( 'BXC_DATALINK_VERSION', '1.1.0' );
define( 'BXC_DATALINK_API', 'v1' );
define( 'BXC_DATALINK_FILE', __FILE__ );
define( 'BXC_DATALINK_DIR', plugin_dir_path( __FILE__ ) );
define( 'BXC_DATALINK_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'BXC\\DataLink\\';
		if ( 0 === strpos( $class, $prefix ) ) {
			$file = BXC_DATALINK_DIR . 'src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	}
);

register_activation_hook( __FILE__, array( '\\BXC\\DataLink\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\\BXC\\DataLink\\Installer', 'deactivate' ) );

add_action( 'plugins_loaded', array( '\\BXC\\DataLink\\Plugin', 'boot' ), 5 );
