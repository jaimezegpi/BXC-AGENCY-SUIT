<?php
namespace BXC\Stats;

defined( 'ABSPATH' ) || exit;

/**
 * Tareas en segundo plano. Con el Core: su Scheduler (Action Scheduler, reintentos). Sin el Core: WP-Cron
 * (hook bxc_stats_job), recomendable con un cron real del sistema que llame a wp-cron.php.
 */
final class Jobs {
	public const HOOK     = 'bxc_stats_job';
	public const INTERVAL = 'bxc_stats_5min';

	/** @return array<string,array{0:callable,1:int}> tarea => [manejador, intentos (solo Core)] */
	private static function handlers(): array {
		return array(
			'stats.rollup'   => array(
				static function () {
					if ( 31 === Rollup::run() ) {
						self::enqueue( 'stats.rollup' ); // Quedan días pendientes (p. ej. tras una importación).
					}
				},
				2,
			),
			'stats.dispatch' => array( static fn() => Schedules::dispatch(), 1 ),
			'stats.send'     => array( static fn( $args ) => Schedules::send( (int) ( $args['id'] ?? 0 ), 'cron' ), 2 ),
			'stats.cleanup'  => array( static fn() => Rollup::cleanup(), 2 ),
			'stats.anomaly'  => array( static fn() => Rollup::anomaly(), 1 ),
			'stats.migrate'  => array( static fn() => Migration::run(), 3 ),
		);
	}

	/** @return array<string,array{0:int,1:int}> tarea => [intervalo, primer inicio] */
	private static function recurring(): array {
		return array(
			'stats.rollup'   => array( HOUR_IN_SECONDS, time() + 120 ),
			'stats.dispatch' => array( 5 * MINUTE_IN_SECONDS, time() + 60 ),
			'stats.cleanup'  => array( DAY_IN_SECONDS, (int) strtotime( 'tomorrow 04:10 UTC' ) ),
			'stats.anomaly'  => array( DAY_IN_SECONDS, (int) strtotime( 'tomorrow 11:00 UTC' ) ),
		);
	}

	public static function boot(): void {
		if ( Host::core() ) {
			$s = bxc_core_service( 'scheduler' );
			foreach ( self::handlers() as $name => [ $cb, $attempts ] ) {
				$s->register_job( $name, $cb, $attempts );
			}
			add_action(
				'action_scheduler_init',
				static function () use ( $s ) {
					if ( get_transient( 'bxc_stats_schedules_ok' ) ) {
						return;
					}
					foreach ( self::recurring() as $name => [ $every, $start ] ) {
						$s->recurring( $name, $every, array(), $start );
					}
					set_transient( 'bxc_stats_schedules_ok', 1, 12 * HOUR_IN_SECONDS );
				}
			);
			return;
		}
		add_action( self::HOOK, array( self::class, 'run' ), 10, 1 );
		add_filter( 'cron_schedules', array( self::class, 'intervals' ) ); // phpcs:ignore WordPress.WP.CronInterval
		add_action( 'init', array( self::class, 'ensure_cron' ), 30 );
	}

	public static function intervals( array $s ): array {
		$s[ self::INTERVAL ] = array( 'interval' => 5 * MINUTE_IN_SECONDS, 'display' => 'Cada 5 minutos (BXC STATS)' );
		return $s;
	}

	private static function payload( string $job, array $args = array() ): array {
		return array( array( 'job' => $job, 'args' => $args ) );
	}

	/** Programa las tareas recurrentes en WP-Cron si faltan (comprobación barata cada 12 h). */
	public static function ensure_cron(): void {
		if ( get_transient( 'bxc_stats_cron_ok' ) ) {
			return;
		}
		$names = array( HOUR_IN_SECONDS => 'hourly', 5 * MINUTE_IN_SECONDS => self::INTERVAL, DAY_IN_SECONDS => 'daily' );
		foreach ( self::recurring() as $job => [ $every, $start ] ) {
			if ( ! wp_next_scheduled( self::HOOK, self::payload( $job ) ) ) {
				wp_schedule_event( $start, $names[ $every ], self::HOOK, self::payload( $job ) );
			}
		}
		set_transient( 'bxc_stats_cron_ok', 1, 12 * HOUR_IN_SECONDS );
	}

	public static function enqueue( string $job, array $args = array() ): void {
		if ( Host::core() ) {
			bxc_core_service( 'scheduler' )->enqueue( $job, $args );
			return;
		}
		wp_schedule_single_event( time(), self::HOOK, self::payload( $job, $args ) );
	}

	/** Ejecutor de WP-Cron (modo independiente). @param mixed $payload */
	public static function run( $payload ): void {
		$job      = is_array( $payload ) ? (string) ( $payload['job'] ?? '' ) : '';
		$handlers = self::handlers();
		if ( ! isset( $handlers[ $job ] ) ) {
			return;
		}
		try {
			call_user_func( $handlers[ $job ][0], (array) ( $payload['args'] ?? array() ) );
		} catch ( \Throwable $e ) {
			Host::error( sprintf( 'Tarea %s: %s', $job, $e->getMessage() ) );
		}
	}

	/** Retira las tareas de ambos modos (desactivación, cambio de modo, desinstalación). */
	public static function unschedule_all(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			$jobs = array_keys( self::recurring() );
			$as   = static function () use ( $jobs ) {
				foreach ( $jobs as $job ) {
					as_unschedule_all_actions( 'bxc_core_job', array( array( 'job' => $job, 'args' => array(), 'attempt' => 1 ) ), 'bxc-agency' );
				}
			};
			// Action Scheduler no admite operaciones antes de inicializar su almacén (el cambio de modo se detecta en plugins_loaded).
			if ( did_action( 'action_scheduler_init' ) ) {
				$as();
			} else {
				add_action( 'action_scheduler_init', $as, 5 ); // Antes de que Jobs::boot reprograme (prioridad 10).
			}
		}
		wp_unschedule_hook( self::HOOK ); // Todos los eventos del hook, con cualquier argumento.
		delete_transient( 'bxc_stats_schedules_ok' );
		delete_transient( 'bxc_stats_cron_ok' );
	}
}
