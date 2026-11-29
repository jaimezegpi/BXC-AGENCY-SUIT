<?php
namespace BXC\Core\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Rol Developer y capacidades de la suite. Basado en capacidades, nunca en nombres de rol.
 */
final class Capabilities {
	public const ROLE          = 'developer';
	public const ACCESS        = 'bxc_access_suite';
	public const OPTION_GRANTS = 'bxc_core_granted_caps';

	/** @return array<string,string> Capacidades del Core => descripción. */
	public static function core_caps(): array {
		return array(
			self::ACCESS                => 'Acceder a BXC Agency Suite',
			'bxc_manage_clients'        => 'Crear y editar clientes',
			'bxc_delete_clients'        => 'Eliminar clientes',
			'bxc_manage_settings'       => 'Configurar la suite y el acceso de usuarios',
			'bxc_view_audit'            => 'Ver auditoría y registros',
			'bxc_manage_media'          => 'Administrar archivos generados',
			'bxc_use_url_tools'         => 'Usar el motor URL/UTM',
		);
	}

	/** Crea el rol Developer si no existe y concede capacidades a developer y administrator. */
	public static function install_roles(): void {
		$caps = array_keys( self::core_caps() );
		if ( ! get_role( self::ROLE ) ) {
			add_role( self::ROLE, 'Developer', array( 'read' => true ) );
		}
		self::grant( $caps );
	}

	/**
	 * Concede capacidades a developer y administrator solo la primera vez que se ven.
	 * Si un responsable las retira después de un rol, no se vuelven a añadir.
	 *
	 * @param string[] $caps
	 */
	public static function grant( array $caps ): void {
		$granted = (array) get_option( self::OPTION_GRANTS, array() );
		$new     = array_values( array_diff( $caps, $granted ) );
		if ( ! $new ) {
			return;
		}
		foreach ( array( self::ROLE, 'administrator' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( $new as $cap ) {
				$role->add_cap( $cap );
			}
		}
		update_option( self::OPTION_GRANTS, array_values( array_unique( array_merge( $granted, $new ) ) ), false );
	}

	/** Permite o revoca el acceso de un usuario concreto (capacidad de usuario, prevalece sobre el rol). */
	public static function set_user_access( int $user_id, bool $allowed ): bool {
		$user = get_user_by( 'id', $user_id );
		if ( ! $user ) {
			return false;
		}
		if ( $allowed ) {
			$user->remove_cap( self::ACCESS );
			if ( ! $user->has_cap( self::ACCESS ) ) {
				$user->add_cap( self::ACCESS, true );
			}
		} else {
			$user->add_cap( self::ACCESS, false );
		}
		return true;
	}
}
