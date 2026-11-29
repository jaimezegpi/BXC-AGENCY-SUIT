<?php
namespace BXC\Core\Scheduler;

use BXC\Core\Audit\ErrorLog;
use BXC\Core\Install\Schema;
use BXC\Core\Install\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Cola de tareas del Core sobre Action Scheduler (ejecuta por WP-Cron y por su propio runner asíncrono;
 * admite WP-CLI `wp action-scheduler run` desde un cron real del servidor). Reintentos con backoff.
 */
final class Scheduler {
	public const HOOK  = 'bxc_core_job';
	public const GROUP = 'bxc-agency';

	/** @var array<string,array{handler:callable,max_attempts:int}> */
	private array $jobs = array();

	public function boot(): void {
		add_action( self::HOOK, array( $this, 'run' ), 10, 1 );
		$this->register_job( 'core.cleanup', array( $this, 'cleanup' ), 1 );
		add_action( 'action_scheduler_init', array( $this, 'ensure_core_schedules' ) );
	}

	public static function available(): bool {
		return function_exists( 'as_enqueue_async_action' );
	}

	/** Registra un manejador de tareas. Nombre con prefijo del módulo: `modulo.tarea`. */
	public function register_job( string $name, callable $handler, int $max_attempts = 3 ): void {
		if ( isset( $this->jobs[ $name ] ) ) {
			throw new \LogicException( sprintf( 'La tarea "%s" ya está registrada.', $name ) );
		}
		$this->jobs[ $name ] = array( 'handler' => $handler, 'max_attempts' => max( 1, $max_attempts ) );
	}

	/** @param array<string,mixed> $args */
	public function enqueue( string $name, array $args = array() ): int {
		$payload = array( 'job' => $name, 'args' => $args, 'attempt' => 1 );
		if ( self::available() ) {
			return (int) as_enqueue_async_action( self::HOOK, array( $payload ), self::GROUP );
		}
		wp_schedule_single_event( time(), self::HOOK, array( $payload ) );
		return 0;
	}

	/** @param array<string,mixed> $args */
	public function schedule( string $name, int $timestamp, array $args = array(), int $attempt = 1 ): int {
		$payload = array( 'job' => $name, 'args' => $args, 'attempt' => $attempt );
		if ( self::available() ) {
			return (int) as_schedule_single_action( $timestamp, self::HOOK, array( $payload ), self::GROUP );
		}
		wp_schedule_single_event( $timestamp, self::HOOK, array( $payload ) );
		return 0;
	}

	/** Programa una tarea recurrente única (no duplica si ya existe). @param array<string,mixed> $args */
	public function recurring( string $name, int $interval, array $args = array(), ?int $start = null ): void {
		$payload = array( 'job' => $name, 'args' => $args, 'attempt' => 1 );
		if ( self::available() ) {
			if ( ! as_has_scheduled_action( self::HOOK, array( $payload ), self::GROUP ) ) {
				as_schedule_recurring_action( $start ?? time() + 60, max( 60, $interval ), self::HOOK, array( $payload ), self::GROUP );
			}
			return;
		}
		if ( ! wp_next_scheduled( self::HOOK, array( $payload ) ) ) {
			wp_schedule_event( $start ?? time() + 60, $interval >= DAY_IN_SECONDS ? 'daily' : 'hourly', self::HOOK, array( $payload ) );
		}
	}

	/** @param array<string,mixed> $args */
	public function cancel( string $name, array $args = array() ): void {
		$payload = array( 'job' => $name, 'args' => $args, 'attempt' => 1 );
		if ( self::available() ) {
			as_unschedule_all_actions( self::HOOK, array( $payload ), self::GROUP );
		}
		wp_clear_scheduled_hook( self::HOOK, array( $payload ) );
	}

	/** @param array{job:string,args:array,attempt:int} $payload */
	public function run( $payload ): void {
		$name    = is_array( $payload ) ? (string) ( $payload['job'] ?? '' ) : '';
		$args    = is_array( $payload ) ? (array) ( $payload['args'] ?? array() ) : array();
		$attempt = is_array( $payload ) ? (int) ( $payload['attempt'] ?? 1 ) : 1;
		if ( ! isset( $this->jobs[ $name ] ) ) {
			ErrorLog::write( 'warning', 'scheduler', sprintf( 'Tarea desconocida o módulo inactivo: %s', $name ) );
			return;
		}
		try {
			( $this->jobs[ $name ]['handler'] )( $args, $attempt );
		} catch ( \Throwable $e ) {
			$max = $this->jobs[ $name ]['max_attempts'];
			ErrorLog::write( 'error', 'scheduler', sprintf( 'Tarea %s falló (intento %d/%d): %s', $name, $attempt, $max, $e->getMessage() ) );
			if ( $attempt < $max ) {
				$delay = (int) min( HOUR_IN_SECONDS, 60 * ( 2 ** ( $attempt - 1 ) ) );
				$this->schedule( $name, time() + $delay, $args, $attempt + 1 );
			}
		}
	}

	public function ensure_core_schedules(): void {
		if ( get_transient( 'bxc_core_schedules_ok' ) ) {
			return;
		}
		$this->recurring( 'core.cleanup', DAY_IN_SECONDS, array(), strtotime( 'tomorrow 03:00 UTC' ) );
		set_transient( 'bxc_core_schedules_ok', 1, 12 * HOUR_IN_SECONDS );
	}

	/** Limpieza automática de información temporal según retención configurada. */
	public function cleanup(): void {
		global $wpdb;
		$s     = Settings::all();
		$rules = array(
			array( Schema::table( 'audit' ), 'created_at', (int) $s['audit_retention_days'], '' ),
			array( Schema::table( 'logs' ), 'created_at', (int) $s['log_retention_days'], '' ),
			array( Schema::table( 'notifications' ), 'updated_at', (int) $s['notification_retention'], ' AND read_at IS NOT NULL' ),
		);
		foreach ( $rules as [ $table, $col, $days, $extra ] ) {
			$limit_date = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
			// Borrado por lotes para no bloquear tablas grandes.
			do {
				$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $table WHERE $col < %s$extra ORDER BY id ASC LIMIT 1000", $limit_date ) ) ); // phpcs:ignore
				if ( $ids ) {
					$wpdb->query( "DELETE FROM $table WHERE id IN (" . implode( ',', $ids ) . ')' ); // phpcs:ignore -- enteros saneados.
				}
			} while ( 1000 === count( $ids ) );
		}
		/** Permite a los módulos ejecutar su propia limpieza diaria. */
		do_action( 'bxc_core_daily_cleanup' );
	}

	public static function unschedule_core_jobs(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), self::GROUP );
		}
		wp_clear_scheduled_hook( self::HOOK );
		delete_transient( 'bxc_core_schedules_ok' );
	}
}
