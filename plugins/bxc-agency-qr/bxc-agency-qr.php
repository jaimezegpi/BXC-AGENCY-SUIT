<?php
/**
 * Plugin Name:       BXC Agency QR
 * Description:       Generador de códigos QR con estilos, logotipo, validación automática por decodificación, vista previa pública y exportación SVG, PNG y ZIP.
 * Version:           1.0.1
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Requires Plugins:  bxc-agency-core
 * Update URI:        https://github.com/jaimezegpi/bxc-agency-suit
 * Author:            BXC Agency
 * License:           GPL-2.0-or-later
 * Text Domain:       bxc-agency-qr
 */

defined( 'ABSPATH' ) || exit;

define( 'BXC_QR_VERSION', '1.0.1' );
define( 'BXC_QR_FILE', __FILE__ );
define( 'BXC_QR_DIR', plugin_dir_path( __FILE__ ) );
define( 'BXC_QR_URL', plugin_dir_url( __FILE__ ) );
define( 'BXC_QR_REQUIRES_CORE', '1.1.0' );

spl_autoload_register(
	static function ( $class ) {
		// Biblioteca QR incluida localmente con espacio de nombres propio (evita conflictos con otras copias).
		foreach ( array( 'BXC\\Vendor\\chillerlan\\QRCode\\' => 'lib/php-qrcode/src/', 'BXC\\Vendor\\chillerlan\\Settings\\' => 'lib/php-settings-container/src/' ) as $p => $d ) {
			if ( 0 === strpos( $class, $p ) ) {
				$file = BXC_QR_DIR . $d . str_replace( '\\', '/', substr( $class, strlen( $p ) ) ) . '.php';
				if ( is_readable( $file ) ) {
					require_once $file;
				}
				return;
			}
		}
		$prefix = 'BXC\\Qr\\';
		if ( 0 === strpos( $class, $prefix ) ) {
			$file = BXC_QR_DIR . 'src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! function_exists( 'bxc_core_is_compatible' ) || ! bxc_core_is_compatible( BXC_QR_REQUIRES_CORE ) ) {
			add_action(
				'admin_notices',
				static function () {
					printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( sprintf( 'BXC Agency QR requiere BXC Agency Core %s o superior activo. El módulo no se ha inicializado.', BXC_QR_REQUIRES_CORE ) ) );
				}
			);
			return;
		}
		\BXC\Qr\Module::boot();
	},
	10
);

register_activation_hook( __FILE__, static function () {
	if ( class_exists( '\\BXC\\Qr\\Installer' ) ) {
		\BXC\Qr\Installer::activate();
	}
} );
