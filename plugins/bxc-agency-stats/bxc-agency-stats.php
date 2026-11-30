<?php
/**
 * Plugin Name:       BXC Agency STATS
 * Description:       Métricas completas del sitio (sin depender de terceros): visitas, sesiones, fuentes, campañas UTM, dispositivos, eventos configurables, conversiones, embudos, leads atribuidos, informes y envíos programados por correo. Sucesor de BXC-Stats 1.x.
 * Version:           2.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Requires Plugins:  bxc-agency-core
 * Author:            BXC Agency · Jaime A. Zegpi B.
 * License:           GPL-2.0-or-later
 * Text Domain:       bxc-agency-stats
 */

defined( 'ABSPATH' ) || exit;

define( 'BXC_STATS_VERSION', '2.0.0' );
define( 'BXC_STATS_FILE', __FILE__ );
define( 'BXC_STATS_DIR', plugin_dir_path( __FILE__ ) );
define( 'BXC_STATS_URL', plugin_dir_url( __FILE__ ) );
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

add_action(
	'plugins_loaded',
	static function () {
		if ( ! function_exists( 'bxc_core_is_compatible' ) || ! bxc_core_is_compatible( BXC_STATS_REQUIRES_CORE ) ) {
			add_action(
				'admin_notices',
				static function () {
					printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( sprintf( 'BXC Agency STATS requiere BXC Agency Core %s o superior activo. El módulo no se ha inicializado.', BXC_STATS_REQUIRES_CORE ) ) );
				}
			);
			return;
		}
		\BXC\Stats\Module::boot();
	},
	10
);

register_activation_hook(
	__FILE__,
	static function () {
		if ( class_exists( '\\BXC\\Stats\\Installer' ) ) {
			\BXC\Stats\Installer::activate();
		}
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			foreach ( array( 'stats.rollup', 'stats.dispatch', 'stats.cleanup', 'stats.anomaly' ) as $job ) {
				as_unschedule_all_actions( 'bxc_core_job', array( array( 'job' => $job, 'args' => array(), 'attempt' => 1 ) ), 'bxc-agency' );
			}
		}
		delete_transient( 'bxc_stats_schedules_ok' );
	}
);
