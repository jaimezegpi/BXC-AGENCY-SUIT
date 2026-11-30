<?php
namespace BXC\Stats;

defined( 'ABSPATH' ) || exit;

/**
 * Registro de actividad del modo independiente (sin el Core): auditoría (consultas y exportaciones de leads,
 * cambios de ajustes, envíos), avisos y errores. Lista circular de las últimas MAX entradas en una opción sin autoload.
 * Con el Core activo no se usa: la auditoría, las notificaciones y los errores van a los servicios del Core.
 */
final class Activity {
	public const OPTION = 'bxc_stats_activity';
	public const MAX    = 300;
	public const KINDS  = array( 'audit' => 'Auditoría', 'notice' => 'Aviso', 'error' => 'Error' );

	public static function add( string $kind, string $action, string $message, array $extra = array() ): void {
		$log   = (array) get_option( self::OPTION, array() );
		$log[] = array(
			'at'      => gmdate( 'c' ),
			'kind'    => isset( self::KINDS[ $kind ] ) ? $kind : 'audit',
			'action'  => sanitize_key( $action ),
			'message' => mb_substr( wp_strip_all_tags( $message ), 0, 500 ),
			'user'    => get_current_user_id(),
		) + array_map( static fn( $v ) => mb_substr( sanitize_text_field( (string) $v ), 0, 500 ), $extra );
		if ( count( $log ) > self::MAX ) {
			$log = array_slice( $log, -self::MAX );
		}
		update_option( self::OPTION, $log, false );
	}

	/** @return array{0:array<int,array<string,mixed>>,1:int} Más recientes primero. */
	public static function query( string $kind, int $limit, int $offset ): array {
		$log = array_reverse( (array) get_option( self::OPTION, array() ) );
		if ( isset( self::KINDS[ $kind ] ) ) {
			$log = array_values( array_filter( $log, static fn( $e ) => ( $e['kind'] ?? '' ) === $kind ) );
		}
		$items = array_slice( $log, $offset, $limit );
		foreach ( $items as &$e ) {
			$u          = ! empty( $e['user'] ) ? get_userdata( (int) $e['user'] ) : null;
			$e['user_name'] = $u ? $u->display_name : 'Sistema';
		}
		return array( $items, count( $log ) );
	}

	public static function clear(): void {
		delete_option( self::OPTION );
	}
}
