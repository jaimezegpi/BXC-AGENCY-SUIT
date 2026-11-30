<?php
/**
 * Plugin Name:       BXC Agency STATS
 * Description:       Métricas completas del sitio (sin depender de terceros): visitas, sesiones, fuentes, campañas UTM, dispositivos, eventos configurables, conversiones, embudos, leads atribuidos, informes y envíos programados por correo. Funciona solo o integrado en BXC Agency Suite (con BXC Agency Core). Sucesor de BXC-Stats 1.x.
 * Version:           2.1.1
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            BXC Agency · Jaime A. Zegpi B.
 * License:           GPL-2.0-or-later
 * Text Domain:       bxc-agency-stats
 */

defined( 'ABSPATH' ) || exit;

define( 'BXC_STATS_VERSION', '2.1.1' );
define( 'BXC_STATS_FILE', __FILE__ );
define( 'BXC_STATS_DIR', plugin_dir_path( __FILE__ ) );
define( 'BXC_STATS_URL', plugin_dir_url( __FILE__ ) );
/** Versión mínima del Core para funcionar como módulo de la suite; sin él (o con una anterior), modo independiente. */
define( 'BXC_STATS_REQUIRES_CORE', '1.3.0' );

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'BXC\\Stats\\';
		if ( 0 === strpos( $class, $prefix ) ) {
			$file = BXC_STATS_DIR . 'src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	}
);

// Prioridad 10: el Core (si existe) ya se inicializó en la 5 y su registro de módulos abre en la 20.
add_action( 'plugins_loaded', array( '\\BXC\\Stats\\Module', 'boot' ), 10 );

register_activation_hook(
	__FILE__,
	static function () {
		\BXC\Stats\Installer::activate();
		\BXC\Stats\App::grant_caps();
		update_option( 'bxc_stats_flush_rewrite', 1, false );
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		\BXC\Stats\Jobs::unschedule_all();
		delete_option( 'bxc_stats_mode' );
		flush_rewrite_rules( false );
	}
);
