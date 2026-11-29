<?php
namespace BXC\Core\Admin;

use BXC\Core\Frontend\Router;
use BXC\Core\Install\Schema;
use BXC\Core\Scheduler\Scheduler;
use BXC\Core\Support\Container;

defined( 'ABSPATH' ) || exit;

/**
 * Página de estado en wp-admin: versiones, módulos, dependencias y errores de inicialización.
 * La gestión diaria se hace en el Front-End.
 */
final class AdminPage {
	public function __construct( private Container $c ) {}

	public function boot(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BXC_CORE_FILE ), array( $this, 'links' ) );
	}

	public function links( array $links ): array {
		array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( Router::url() ), esc_html__( 'Abrir suite', 'bxc-agency-core' ) ) );
		return $links;
	}

	public function menu(): void {
		add_menu_page( 'BXC Agency', 'BXC Agency', 'bxc_access_suite', 'bxc-agency', array( $this, 'render' ), 'dashicons-screenoptions', 3 );
	}

	public function notices(): void {
		if ( ! current_user_can( 'bxc_manage_settings' ) ) {
			return;
		}
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			printf(
				'<div class="notice notice-error"><p><strong>BXC Agency:</strong> %s <a href="%s">%s</a></p></div>',
				esc_html__( 'La suite y sus enlaces públicos requieren enlaces permanentes. Con la estructura «Simple» las rutas /' . Router::base() . '/ devuelven 404.', 'bxc-agency-core' ),
				esc_url( admin_url( 'options-permalink.php' ) ),
				esc_html__( 'Configurar enlaces permanentes', 'bxc-agency-core' )
			);
		}
		$errors = $this->c->get( 'modules' )->errors();
		$incompatible = array_filter( $this->c->get( 'modules' )->all(), static fn( $m ) => 'incompatible' === $m->status );
		if ( ! $errors && ! $incompatible ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>BXC Agency:</strong> ';
		$msgs = array();
		foreach ( $errors as $e ) {
			$msgs[] = esc_html( $e['id'] . ': ' . $e['error'] );
		}
		foreach ( $incompatible as $m ) {
			$msgs[] = esc_html( $m->name . ': ' . $m->status_message );
		}
		echo implode( '<br>', $msgs ); // phpcs:ignore -- escapado arriba.
		echo '</p></div>';
	}

	private function updates_row(): string {
		$u     = $this->c->get( 'updater' );
		$auth  = defined( 'BXC_GITHUB_TOKEN' ) && '' !== (string) BXC_GITHUB_TOKEN ? 'con token' : 'sin token (repositorio público)';
		$error = $u->last_error();
		return 'GitHub ' . $u->repo() . ', ' . $auth . ( '' !== $error ? '. Última consulta fallida: ' . $error : '' );
	}

	public function render(): void {
		global $wpdb;
		$modules = $this->c->get( 'modules' )->all();
		echo '<div class="wrap"><h1>BXC Agency Suite</h1>';
		printf( '<p><a class="button button-primary" href="%s">Abrir dashboard Front-End</a></p>', esc_url( Router::url() ) );
		echo '<h2>Core</h2><table class="widefat striped" style="max-width:820px"><tbody>';
		$rows = array(
			'Versión'                => BXC_CORE_VERSION,
			'Versión de esquema'     => (string) get_option( 'bxc_core_db_version' ),
			'PHP / WordPress'        => PHP_VERSION . ' / ' . get_bloginfo( 'version' ),
			'Action Scheduler'       => Scheduler::available() ? 'Disponible' : 'No disponible (se usa WP-Cron)',
			'URL Front-End'          => Router::url(),
			'Enlaces permanentes'    => '' === (string) get_option( 'permalink_structure' ) ? 'NO CONFIGURADOS (requeridos)' : 'OK',
			'Actualizaciones'        => $this->updates_row(),
		);
		foreach ( Schema::tables() as $t ) {
			$name                      = Schema::table( $t );
			$exists                    = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) ) === $name;
			$rows[ 'Tabla ' . $name ] = $exists ? 'OK' : 'FALTA';
		}
		foreach ( $rows as $k => $v ) {
			printf( '<tr><th style="width:240px">%s</th><td>%s</td></tr>', esc_html( $k ), esc_html( $v ) );
		}
		echo '</tbody></table><h2>Módulos registrados</h2>';
		if ( ! $modules ) {
			echo '<p>No hay módulos activos. Instale y active aplicaciones BXC Agency.</p>';
		} else {
			echo '<table class="widefat striped" style="max-width:820px"><thead><tr><th>Módulo</th><th>Versión</th><th>Requiere Core</th><th>Estado</th></tr></thead><tbody>';
			foreach ( $modules as $m ) {
				printf( '<tr><td><strong>%s</strong><br><code>%s</code></td><td>%s</td><td>%s</td><td>%s %s</td></tr>', esc_html( $m->name ), esc_html( $m->id ), esc_html( $m->version ), esc_html( $m->requires_core ), esc_html( $m->status ), esc_html( $m->status_message ) );
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}
}
