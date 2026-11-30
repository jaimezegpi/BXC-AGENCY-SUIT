<?php
namespace BXC\Core\Install;

use BXC\Core\Security\Capabilities;
use BXC\Core\Frontend\Router;
use BXC\Core\Scheduler\Scheduler;

defined( 'ABSPATH' ) || exit;

/**
 * Activación, migraciones versionadas e idempotentes, desactivación no destructiva.
 */
final class Installer {
	public const OPTION_DB_VERSION = 'bxc_core_db_version';

	/** @return array<int,callable> Migraciones por versión de esquema. Nunca destructivas. */
	private static function migrations(): array {
		return array(
			1 => static function () {
				Schema::create();
				add_option( 'bxc_core_settings', Settings::defaults(), '', false );
			},
		);
	}

	public static function activate(): void {
		Capabilities::install_roles();
		self::migrate();
		Router::add_rewrite_rules();
		flush_rewrite_rules( false );
		update_option( 'bxc_core_activated_at', gmdate( 'c' ), false );
	}

	public static function deactivate(): void {
		// No se elimina información. Solo se detienen procesos programados del Core.
		Scheduler::unschedule_core_jobs();
		flush_rewrite_rules( false );
	}

	public static function maybe_upgrade(): void {
		// 1.3.1: archivos públicos guardados con 0600 devolvían 403 (imágenes de emailings, recursos compartidos).
		if ( '1' !== get_option( 'bxc_core_perms_repair' ) ) {
			\BXC\Core\Media\MediaManager::repair_public_permissions();
			update_option( 'bxc_core_perms_repair', '1', false );
		}
		if ( (int) get_option( self::OPTION_DB_VERSION, 0 ) < BXC_CORE_DB_VERSION ) {
			Capabilities::install_roles();
			self::migrate();
			// Las reglas se regeneran en init, cuando $wp_rewrite ya existe.
			update_option( 'bxc_core_flush_rewrite', 1, false );
		}
	}

	public static function migrate(): void {
		$current = (int) get_option( self::OPTION_DB_VERSION, 0 );
		foreach ( self::migrations() as $version => $migration ) {
			if ( $version <= $current ) {
				continue;
			}
			$migration();
			update_option( self::OPTION_DB_VERSION, $version, false );
			$current = $version;
		}
		// Re-ejecutar dbDelta es idempotente y repara tablas faltantes.
		Schema::create();
	}
}
