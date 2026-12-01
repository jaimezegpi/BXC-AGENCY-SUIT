<?php
namespace BXC\Stats;

use BXC\Stats\Lib\Http;
use BXC\Stats\Lib\RecordStore;
use BXC\Stats\Lib\RecordsRest;

defined( 'ABSPATH' ) || exit;

/**
 * Punto único de contacto con el entorno. STATS funciona de dos maneras:
 *
 * - Con BXC Agency Core (≥ BXC_STATS_REQUIRES_CORE) activo: módulo de la suite (permisos, REST, Scheduler,
 *   notificaciones, auditoría, bus de eventos, clientes, dashboard, REPORTS, CAMPAIGNS).
 * - Sin el Core (modo independiente): el propio plugin aporta panel, REST, tareas (WP-Cron), avisos por correo,
 *   registro de actividad y los mismos hooks `bxc_event_*`.
 *
 * Los datos (tablas, CPT, metadatos, cifrado) tienen el mismo formato en ambos modos: se puede activar o retirar
 * el Core sin perder nada.
 */
final class Host {
	private static ?bool $core = null;

	/** Se fija en plugins_loaded (el Core se carga antes, en la prioridad 5). */
	public static function detect(): bool {
		self::$core = function_exists( 'bxc_core_is_compatible' ) && bxc_core_is_compatible( BXC_STATS_REQUIRES_CORE );
		return self::$core;
	}

	public static function core(): bool {
		return self::$core ?? self::detect();
	}

	/** Solo para pruebas. */
	public static function force( ?bool $core ): void {
		self::$core = $core;
	}

	/** Versión del Core instalada pero incompatible (para avisos); '' si no hay Core. */
	public static function core_version(): string {
		return defined( 'BXC_CORE_VERSION' ) ? (string) BXC_CORE_VERSION : '';
	}

	public static function module_active( string $id ): bool {
		return self::core() && bxc_core()->modules()->is_active( $id );
	}

	/* ------------------------------------------------------------------ Bus de eventos */

	/** Mismos hooks que el EventBus del Core: bxc_event_{evento} y bxc_event. */
	public static function emit( string $event, array $payload = array() ): void {
		if ( self::core() ) {
			bxc_core_service( 'events' )->emit( $event, $payload );
			return;
		}
		$payload['event']     = $event;
		$payload['timestamp'] = $payload['timestamp'] ?? gmdate( 'c' );
		do_action( 'bxc_event_' . str_replace( array( '.', '-' ), '_', sanitize_key( str_replace( '.', '_', $event ) ) ), $payload );
		do_action( 'bxc_event', $event, $payload );
	}

	/* ------------------------------------------------------------------ Auditoría, errores y avisos */

	public static function audit( string $module, string $action, string $message, string $object_type = '', $object_id = '', array $context = array() ): void {
		if ( Remote::$serving ) {
			$message          .= ' (consulta remota de DATA-VIEWER)';
			$context['remote'] = Remote::client_ip();
		}
		if ( self::core() ) {
			bxc_core_service( 'audit' )->log( $module, $action, $message, $object_type, $object_id, $context );
			return;
		}
		Activity::add( 'audit', $action, $message, array( 'object' => $object_type ? $object_type . ':' . $object_id : '' ) );
	}

	public static function error( string $message ): void {
		if ( self::core() ) {
			\BXC\Core\Audit\ErrorLog::write( 'error', Module::ID, $message );
			return;
		}
		Activity::add( 'error', 'error', $message );
		error_log( '[BXC STATS] ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
	}

	/**
	 * Aviso a los usuarios con la capacidad indicada. Con el Core: centro de notificaciones (y su correo según
	 * preferencias). Sin el Core: registro de actividad y, para niveles warning/critical, correo (agrupado por group_key).
	 *
	 * @param array{level?:string,title:string,message?:string,route?:string,group_key?:string,capability?:string} $n
	 */
	public static function notify( array $n ): void {
		$link = self::url( (string) ( $n['route'] ?? 'stats' ) );
		if ( self::core() ) {
			unset( $n['route'] );
			bxc_core_service( 'notifications' )->notify( $n + array( 'module' => Module::ID, 'link' => $link ) );
			return;
		}
		$level = (string) ( $n['level'] ?? 'info' );
		Activity::add( 'notice', $level, (string) $n['title'], array( 'detail' => (string) ( $n['message'] ?? '' ), 'link' => $link ) );
		if ( ! in_array( $level, array( 'warning', 'critical', 'error' ), true ) ) {
			return;
		}
		$group = 'bxc_stats_n_' . md5( (string) ( $n['group_key'] ?? $n['title'] ) );
		if ( get_transient( $group ) ) {
			return;
		}
		set_transient( $group, 1, 6 * HOUR_IN_SECONDS );
		$users = get_users( array( 'capability' => sanitize_key( (string) ( $n['capability'] ?? 'bxc_stats_view' ) ), 'fields' => array( 'user_email' ), 'number' => 20 ) );
		$to    = array_values( array_filter( array_map( static fn( $u ) => $u->user_email, $users ), 'is_email' ) );
		if ( $to ) {
			wp_mail( $to, sprintf( '[%s] %s', self::brand(), $n['title'] ), sprintf( "%s\n\n%s\n\nVer: %s", $n['title'], (string) ( $n['message'] ?? '' ), $link ) );
		}
	}

	public static function invalidate_summary(): void {
		if ( self::core() ) {
			bxc_core_service( 'summary' )->invalidate( Module::ID );
		}
	}

	/* ------------------------------------------------------------------ Tareas */

	public static function enqueue( string $job, array $args = array() ): void {
		Jobs::enqueue( $job, $args );
	}

	/* ------------------------------------------------------------------ Datos del entorno */

	/** URL absoluta del panel de STATS (Front-End de la suite o panel propio). */
	public static function url( string $route = 'stats' ): string {
		return self::core() ? \BXC\Core\Frontend\Router::url( $route ) : App::url( $route );
	}

	public static function brand(): string {
		$b = self::core() ? (string) \BXC\Core\Install\Settings::get( 'brand_name' ) : '';
		return '' !== $b ? $b : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	}

	public static function email_from_name(): string {
		$n = self::core() ? (string) \BXC\Core\Install\Settings::get( 'email_from_name' ) : '';
		return '' !== $n ? $n : self::brand();
	}

	public static function rate_limit_default(): int {
		return self::core() ? (int) \BXC\Core\Install\Settings::get( 'rate_limit_per_minute' ) : (int) apply_filters( 'bxc_stats_rest_rate_limit', 300 );
	}

	/** Clientes de la suite (solo con el Core). */
	public static function client_exists( int $id ): bool {
		return self::core() && $id > 0 && bxc_core_service( 'clients' )->exists( $id );
	}

	public static function client_name( int $id ): string {
		return self::client_exists( $id ) ? (string) ( bxc_core_service( 'clients' )->get( $id )['trade_name'] ?? '' ) : '';
	}

	/* ------------------------------------------------------------------ Registros y REST */

	/**
	 * Tipo de registro (CPT con campos saneados). Con el Core, su RecordType; sin él, RecordStore (mismo
	 * almacenamiento: post meta _bxc_status, _bxc_data…).
	 *
	 * @return \BXC\Core\Records\RecordType|RecordStore
	 */
	public static function record_type( array $cfg ): object {
		return self::core() ? new \BXC\Core\Records\RecordType( $cfg ) : new RecordStore( $cfg );
	}

	/** Rutas /bxc/v1/{base}/items para un tipo de registro. */
	public static function register_records( object $type, string $base, array $caps, string $route_prefix ): void {
		if ( self::core() ) {
			( new \BXC\Core\Records\RecordsController( $type, $base, $caps, $route_prefix ) )->register();
			return;
		}
		( new RecordsRest( $type, $base, $caps, $route_prefix ) )->register();
	}

	/** permission_callback: sesión + capacidad + rate limiting (y acceso a la suite con el Core). */
	public static function rest_permission( string $cap ): callable {
		if ( self::core() ) {
			return \BXC\Core\Security\Access::rest( $cap );
		}
		return static function () use ( $cap ) {
			if ( ! is_user_logged_in() ) {
				return new \WP_Error( 'bxc_unauthenticated', 'Debe iniciar sesión.', array( 'status' => 401 ) );
			}
			if ( ! current_user_can( $cap ) ) {
				return new \WP_Error( 'bxc_forbidden', 'No tiene permisos para esta operación.', array( 'status' => 403 ) );
			}
			if ( ! Lib\RateLimiter::hit( 'rest:' . get_current_user_id() ) ) {
				return new \WP_Error( 'bxc_rate_limited', 'Demasiadas solicitudes. Intente en un minuto.', array( 'status' => 429 ) );
			}
			return true;
		};
	}

	/** Respuesta binaria (descargas) desde un endpoint REST. */
	public static function raw( string $content, string $mime, string $filename = '', bool $inline = false ): \WP_REST_Response {
		return self::core() ? \BXC\Core\Rest\RestApi::raw( $content, $mime, $filename, $inline ) : Http::raw( $content, $mime, $filename, $inline );
	}
}
