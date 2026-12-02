<?php
namespace BXC\Core\Frontend;

use BXC\Core\Install\Settings;
use BXC\Core\Modules\ModuleRegistry;
use BXC\Core\Support\Container;

defined( 'ABSPATH' ) || exit;

/**
 * Renderiza la aplicación (shell) y carga los assets del Design System, del Core y de los módulos visibles.
 */
final class Shell {
	public function __construct( private Container $c ) {}

	private function register_assets(): array {
		$v = BXC_CORE_VERSION;
		wp_register_style( 'bxc-design-system', BXC_CORE_URL . 'assets/css/design-system.css', array(), $v );
		wp_register_style( 'bxc-app', BXC_CORE_URL . 'assets/css/app.css', array( 'bxc-design-system' ), $v );
		wp_register_script( 'bxc-core', BXC_CORE_URL . 'assets/js/bxc-core.js', array(), $v, true );
		$core_views = array( 'dashboard', 'clients', 'notifications', 'audit', 'settings', 'utm', 'media' );
		$scripts    = array( 'bxc-core' );
		foreach ( $core_views as $view ) {
			wp_register_script( 'bxc-view-' . $view, BXC_CORE_URL . 'assets/js/views/' . $view . '.js', array( 'bxc-core' ), $v, true );
			$scripts[] = 'bxc-view-' . $view;
		}
		$styles = array( 'bxc-design-system', 'bxc-app' );
		foreach ( $this->c->get( 'modules' )->visible() as $m ) {
			// «lib» / «lib_style»: biblioteca propia que se carga antes del script/estilo del módulo (p. ej. la interfaz de STATS en DATA-VIEWER).
			$deps = array( 'bxc-core' );
			if ( ! empty( $m->assets['lib'] ) ) {
				wp_register_script( 'bxc-mod-' . $m->id . '-lib', esc_url_raw( $m->assets['lib'] ), array( 'bxc-core' ), $m->version, true );
				$scripts[] = 'bxc-mod-' . $m->id . '-lib';
				$deps[]    = 'bxc-mod-' . $m->id . '-lib';
			}
			if ( ! empty( $m->assets['lib_style'] ) ) {
				wp_register_style( 'bxc-mod-' . $m->id . '-lib', esc_url_raw( $m->assets['lib_style'] ), array( 'bxc-design-system' ), $m->version );
				$styles[] = 'bxc-mod-' . $m->id . '-lib';
			}
			if ( ! empty( $m->assets['script'] ) ) {
				wp_register_script( 'bxc-mod-' . $m->id, esc_url_raw( $m->assets['script'] ), $deps, $m->version, true );
				$scripts[] = 'bxc-mod-' . $m->id;
			}
			if ( ! empty( $m->assets['style'] ) ) {
				wp_register_style( 'bxc-mod-' . $m->id, esc_url_raw( $m->assets['style'] ), array( 'bxc-design-system' ), $m->version );
				$styles[] = 'bxc-mod-' . $m->id;
			}
		}
		return array( $styles, $scripts );
	}

	/** @return array<string,mixed> */
	private function boot_data( string $route ): array {
		$user = wp_get_current_user();
		/** @var ModuleRegistry $reg */
		$reg  = $this->c->get( 'modules' );
		$nav  = array();
		foreach ( ModuleRegistry::GROUPS as $gid => $label ) {
			$items = array();
			foreach ( $reg->visible() as $m ) {
				if ( $m->group === $gid ) {
					$items[] = array( 'route' => $m->route, 'label' => $m->name, 'icon' => $m->icon, 'module' => $m->id );
				}
			}
			$nav[] = array( 'id' => $gid, 'label' => $label, 'items' => $items );
		}
		$admin = array( array( 'route' => 'clients', 'label' => 'Clientes', 'icon' => 'users' ) );
		if ( current_user_can( 'bxc_use_url_tools' ) ) {
			$admin[] = array( 'route' => 'utm', 'label' => 'Constructor UTM', 'icon' => 'link' );
		}
		$admin[] = array( 'route' => 'media', 'label' => 'Archivos', 'icon' => 'image' );
		$admin[] = array( 'route' => 'notifications', 'label' => 'Notificaciones', 'icon' => 'bell' );
		if ( current_user_can( 'bxc_view_audit' ) ) {
			$admin[] = array( 'route' => 'audit', 'label' => 'Auditoría', 'icon' => 'shield' );
		}
		if ( current_user_can( 'bxc_manage_settings' ) ) {
			$admin[] = array( 'route' => 'settings', 'label' => 'Configuración', 'icon' => 'settings' );
		}
		$nav[] = array( 'id' => 'admin', 'label' => 'Administración', 'items' => $admin );

		return array(
			'version'  => BXC_CORE_VERSION,
			'brand'    => Settings::get( 'brand_name' ),
			'base'     => '/' . trim( wp_parse_url( Router::url(), PHP_URL_PATH ), '/' ),
			'route'    => $route,
			'rest'     => esc_url_raw( rest_url( 'bxc/v1/' ) ),
			'restRoot' => esc_url_raw( rest_url() ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'logout'   => wp_logout_url( Router::url() ),
			'adminUrl' => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=bxc-agency' ) : '',
			'perPage'  => (int) Settings::get( 'per_page' ),
			'user'     => array(
				'id'     => $user->ID,
				'name'   => $user->display_name,
				'avatar' => get_avatar_url( $user->ID, array( 'size' => 64 ) ),
				'theme'  => get_user_meta( $user->ID, 'bxc_theme', true ) ?: 'system',
				'caps'   => array_values( array_filter( array_keys( $user->allcaps ), static fn( $c ) => str_starts_with( $c, 'bxc_' ) && $user->has_cap( $c ) ) ),
			),
			'modules'  => array_values( array_map( static fn( $m ) => $m->to_array(), $reg->visible() ) ),
			'nav'      => $nav,
			'icons'    => Icons::all(),
			'unread'   => $this->c->get( 'notifications' )->unread_count( $user->ID ),
		);
	}

	public function render( string $route ): void {
		[ $styles, $scripts ] = $this->register_assets();
		$boot                 = $this->boot_data( $route );
		$theme                = $boot['user']['theme'];
		$title                = esc_html( $boot['brand'] );
		include BXC_CORE_DIR . 'templates/shell.php';
	}

	public function render_forbidden(): void {
		wp_register_style( 'bxc-design-system', BXC_CORE_URL . 'assets/css/design-system.css', array(), BXC_CORE_VERSION );
		$brand = esc_html( (string) Settings::get( 'brand_name' ) );
		include BXC_CORE_DIR . 'templates/forbidden.php';
	}
}
