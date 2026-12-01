<?php
namespace BXC\DataViewer;

defined( 'ABSPATH' ) || exit;

/**
 * DATA-VIEWER 2.0 no guarda copias de datos: consulta en vivo el STATS de cada sitio (con caché breve en transients).
 *
 * Actualización desde 1.x (DATA-LINK): las conexiones se conservan (nombre, URL, cliente, etiquetas, notas), pero su
 * identificador y su KEYPASS de DATA-LINK ya no sirven: se marcan «Sin credencial» hasta indicar el UID y la clave del
 * STATS del sitio. Las tablas de caché de 1.x (bxc_dv_*) se conservan por si se vuelve a la versión anterior y se
 * eliminan al desinstalar con borrado de datos.
 */
final class Installer {
	public const LEGACY_TABLES = array( 'traffic', 'pages', 'referrers', 'campaigns', 'forms', 'activity', 'syncs' );

	public static function activate(): void {
		self::maybe_upgrade();
	}

	public static function maybe_upgrade(): void {
		$prev = (string) get_option( 'bxc_dataviewer_version', '' );
		if ( BXC_DATAVIEWER_VERSION === $prev ) {
			return;
		}
		if ( '' !== $prev && version_compare( $prev, '2.0.0', '<' ) ) {
			self::migrate_from_datalink();
		}
		update_option( 'bxc_dataviewer_version', BXC_DATAVIEWER_VERSION, false );
	}

	/** Conexiones de DATA-LINK: sin credencial válida hasta configurar STATS. */
	public static function migrate_from_datalink(): int {
		$ids = get_posts( array( 'post_type' => 'bxc_dlsite', 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => -1 ) ); // phpcs:ignore
		foreach ( $ids as $id ) {
			delete_post_meta( $id, '_bxc_dv_keypass' );
			update_post_meta( $id, '_bxc_dv_conn', 'revoked' );
			update_post_meta( $id, '_bxc_dv_last_error', 'Conexión de DATA-LINK (retirado): genere una clave en el STATS del sitio y actualice la conexión.' );
			foreach ( array( '_bxc_dv_cursor_forms', '_bxc_dv_cursor_activity', '_bxc_dv_traffic_to', '_bxc_dv_last_sync', '_bxc_dv_remote' ) as $k ) {
				delete_post_meta( $id, $k );
			}
		}
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			foreach ( array( 'dataviewer.dispatch', 'dataviewer.cleanup', 'dataviewer.sync' ) as $job ) {
				as_unschedule_all_actions( 'bxc_core_job', array( array( 'job' => $job, 'args' => array(), 'attempt' => 1 ) ), 'bxc-agency' );
			}
		}
		return count( $ids );
	}
}
