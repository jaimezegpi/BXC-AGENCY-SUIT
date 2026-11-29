<?php
/**
 * Plugin Name:       BXC Agency QR-CARD
 * Description:       Tarjetas digitales de presentación: vCard en código QR (funciona sin conexión), página pública personal, diseños y descargas SVG, PNG, VCF y ZIP.
 * Version:           1.0.1
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Requires Plugins:  bxc-agency-core, bxc-agency-qr
 * Update URI:        https://github.com/jaimezegpi/bxc-agency-suit
 * Author:            BXC Agency
 * License:           GPL-2.0-or-later
 * Text Domain:       bxc-agency-qr-card
 */

defined( 'ABSPATH' ) || exit;

define( 'BXC_QRCARD_VERSION', '1.0.1' );
define( 'BXC_QRCARD_FILE', __FILE__ );
define( 'BXC_QRCARD_DIR', plugin_dir_path( __FILE__ ) );
define( 'BXC_QRCARD_URL', plugin_dir_url( __FILE__ ) );
define( 'BXC_QRCARD_REQUIRES_CORE', '1.1.0' );

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'BXC\\QrCard\\';
		if ( 0 === strpos( $class, $prefix ) ) {
			$file = BXC_QRCARD_DIR . 'src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! function_exists( 'bxc_core_is_compatible' ) || ! bxc_core_is_compatible( BXC_QRCARD_REQUIRES_CORE ) ) {
			add_action(
				'admin_notices',
				static function () {
					printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( sprintf( 'BXC Agency QR-CARD requiere BXC Agency Core %s o superior activo. El módulo no se ha inicializado.', BXC_QRCARD_REQUIRES_CORE ) ) );
				}
			);
			return;
		}
		if ( ! class_exists( '\\BXC\\Qr\\Renderer' ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-error"><p>' . esc_html( 'BXC Agency QR-CARD requiere el plugin BXC Agency QR activo. El módulo no se ha inicializado.' ) . '</p></div>';
				}
			);
			return;
		}
		\BXC\QrCard\Module::boot();
	},
	20
);

register_activation_hook( __FILE__, static function () {
	if ( class_exists( '\\BXC\\QrCard\\Installer' ) ) {
		\BXC\QrCard\Installer::activate();
	}
} );
