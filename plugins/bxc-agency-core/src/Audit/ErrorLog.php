<?php
namespace BXC\Core\Audit;

use BXC\Core\Install\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Registro de errores técnicos (inicialización, jobs, integraciones). Nunca registra secretos.
 */
final class ErrorLog {
	public const LEVELS = array( 'debug', 'info', 'warning', 'error', 'critical' );

	/** @param array<string,mixed> $context */
	public static function write( string $level, string $source, string $message, array $context = array() ): void {
		global $wpdb;
		$level = in_array( $level, self::LEVELS, true ) ? $level : 'error';
		$table = Schema::table( 'logs' );
		if ( ! self::table_ready( $table ) ) {
			error_log( sprintf( '[BXC %s] %s: %s', $level, $source, $message ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			return;
		}
		$wpdb->insert(
			$table,
			array(
				'created_at' => current_time( 'mysql', true ),
				'level'      => $level,
				'source'     => sanitize_key( $source ),
				'message'    => wp_strip_all_tags( $message ),
				'context'    => $context ? wp_json_encode( Redactor::redact( $context ) ) : null,
			)
		);
	}

	private static function table_ready( string $table ): bool {
		static $ready = null;
		if ( null === $ready ) {
			$ready = (int) get_option( 'bxc_core_db_version', 0 ) > 0;
		}
		return $ready;
	}

	/** @return array{0:array<int,array<string,mixed>>,1:int} */
	public static function query( array $filters, int $limit, int $offset ): array {
		global $wpdb;
		$table = Schema::table( 'logs' );
		$where = array( '1=1' );
		$args  = array();
		if ( ! empty( $filters['level'] ) ) {
			$where[] = 'level = %s';
			$args[]  = $filters['level'];
		}
		if ( ! empty( $filters['source'] ) ) {
			$where[] = 'source = %s';
			$args[]  = $filters['source'];
		}
		$w     = implode( ' AND ', $where );
		$total = (int) $wpdb->get_var( $args ? $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE $w", $args ) : "SELECT COUNT(*) FROM $table WHERE $w" ); // phpcs:ignore
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, created_at, level, source, message FROM $table WHERE $w ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $limit, $offset ) ) ), ARRAY_A ); // phpcs:ignore
		return array( $rows ?: array(), $total );
	}
}
