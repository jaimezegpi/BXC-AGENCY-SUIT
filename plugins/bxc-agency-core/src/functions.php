<?php
/**
 * API pública del Core para módulos. Funciones estables y documentadas en docs/MODULES.md.
 */

defined( 'ABSPATH' ) || exit;

/** Instancia del plugin Core. */
function bxc_core(): \BXC\Core\Plugin {
	return \BXC\Core\Plugin::instance();
}

/** Obtiene un servicio público del Core (p. ej. 'clients', 'relations', 'utm', 'media', 'notifications', 'scheduler', 'audit', 'events'). */
function bxc_core_service( string $id ): mixed {
	return \BXC\Core\Plugin::instance()->container()->get( $id );
}

/** Comprueba si el Core está cargado y cumple una versión mínima. Seguro de llamar desde cualquier plugin. */
function bxc_core_is_compatible( string $min_version ): bool {
	return defined( 'BXC_CORE_VERSION' ) && did_action( 'bxc_core_loaded' ) && version_compare( BXC_CORE_VERSION, $min_version, '>=' );
}

/** Comprueba si el usuario actual puede acceder a la suite (o a una capacidad concreta). */
function bxc_core_user_can( string $capability = 'bxc_access_suite' ): bool {
	return \BXC\Core\Security\Access::can( $capability );
}
