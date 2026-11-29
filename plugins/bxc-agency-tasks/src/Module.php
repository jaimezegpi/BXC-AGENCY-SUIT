<?php
namespace BXC\Tasks;

use BXC\Core\Modules\ModuleRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * BXC-AGENCY-TASKS: gestión de tareas y productividad.
 */
final class Module {
	public const ID = 'tasks';

	public static function boot(): void {
		add_action( 'plugins_loaded', array( Installer::class, 'maybe_upgrade' ), 15 );
		add_action( 'bxc_core_register_modules', array( self::class, 'register' ) );
		add_action( 'bxc_core_rest_init', static fn() => ( new Rest() )->register() );
		add_action( 'bxc_core_modules_ready', array( self::class, 'jobs' ) );
		// Limpieza de relaciones cuando se elimina un cliente/campaña: la tarea conserva su contenido.
		add_action( 'bxc_event_client_deleted', static fn( $p ) => self::unlink( 'client_id', (int) ( $p['client_id'] ?? 0 ) ) );
		add_action( 'bxc_event_campaign_deleted', static fn( $p ) => self::unlink( 'campaign_id', (int) ( $p['id'] ?? 0 ) ) );
	}

	public static function register( ModuleRegistry $r ): void {
		$r->register(
			array(
				'id'            => self::ID,
				'name'          => 'Tareas',
				'version'       => BXC_TASKS_VERSION,
				'requires_core' => BXC_TASKS_REQUIRES_CORE,
				'description'   => 'Gestión de tareas: Kanban, calendario, cronograma, subtareas, dependencias y comentarios.',
				'icon'          => 'tasks',
				'route'         => 'tasks',
				'group'         => 'management',
				'order'         => 20,
				'capabilities'  => array(
					'bxc_tasks_view'   => 'Ver tareas y comentar',
					'bxc_tasks_edit'   => 'Crear y editar tareas',
					'bxc_tasks_delete' => 'Eliminar tareas',
				),
				'services'      => array( 'service' => array( 'factory' => static fn() => new Service() ) ),
				'summary'       => array( self::class, 'summary' ),
				'resolver'      => array( self::class, 'resolve' ),
				'assets'        => array( 'script' => BXC_TASKS_URL . 'assets/tasks.js', 'style' => BXC_TASKS_URL . 'assets/tasks.css' ),
			)
		);
	}

	public static function jobs(): void {
		if ( ! bxc_core()->modules()->is_active( self::ID ) ) {
			return;
		}
		$s = bxc_core_service( 'scheduler' );
		$s->register_job( 'tasks.reminders', static fn() => bxc_core_service( 'tasks.service' )->run_reminders(), 2 );
		add_action( 'action_scheduler_init', static fn() => $s->recurring( 'tasks.reminders', HOUR_IN_SECONDS ) );
	}

	public static function resolve( array $ids ): array {
		$out = array();
		foreach ( bxc_core_service( 'tasks.service' )->query( array( 'ids' => $ids, 'include_archived' => true, 'parent_id' => -1 ), count( $ids ), 0 )[0] as $t ) {
			$out[ $t['id'] ] = array( 'title' => $t['title'], 'route' => 'tasks/' . $t['id'], 'status' => $t['status'], 'available' => true );
		}
		return $out;
	}

	public static function summary(): array {
		$s = bxc_core_service( 'tasks.service' )->stats();
		return array(
			'count'   => $s['pending'],
			'status'  => $s['overdue'] ? 'warning' : 'ok',
			'metrics' => array( 'tasks_pending' => $s['pending'], 'tasks_overdue' => $s['overdue'] ),
		);
	}

	private static function unlink( string $field, int $id ): void {
		global $wpdb;
		if ( $id ) {
			$wpdb->update( $wpdb->prefix . 'bxc_tasks', array( $field => 0 ), array( $field => $id ) );
		}
	}
}
