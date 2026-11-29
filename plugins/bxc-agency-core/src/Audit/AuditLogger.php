<?php
namespace BXC\Core\Audit;

use BXC\Core\Install\Schema;
use BXC\Core\Security\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Auditoría de operaciones importantes y acciones de usuarios.
 */
final class AuditLogger {
	/** @param array<string,mixed> $context */
	public function log( string $module, string $action, string $message, string $object_type = '', string|int $object_id = '', array $context = array() ): int {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'audit' ),
			array(
				'created_at'  => current_time( 'mysql', true ),
				'user_id'     => get_current_user_id(),
				'module'      => sanitize_key( $module ),
				'action'      => sanitize_key( $action ),
				'object_type' => sanitize_key( $object_type ),
				'object_id'   => (string) $object_id,
				'message'     => wp_strip_all_tags( $message ),
				'context'     => $context ? wp_json_encode( Redactor::redact( $context ) ) : null,
				'ip'          => Crypto::client_ip(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * @param array<string,mixed> $f module, action, user_id, object_type, object_id, search, from, to
	 * @return array{0:array<int,array<string,mixed>>,1:int}
	 */
	public function query( array $f, int $limit, int $offset ): array {
		global $wpdb;
		$t     = Schema::table( 'audit' );
		$where = array( '1=1' );
		$args  = array();
		foreach ( array( 'module', 'action', 'object_type', 'object_id' ) as $col ) {
			if ( isset( $f[ $col ] ) && '' !== $f[ $col ] ) {
				$where[] = "$col = %s";
				$args[]  = (string) $f[ $col ];
			}
		}
		if ( ! empty( $f['user_id'] ) ) {
			$where[] = 'user_id = %d';
			$args[]  = (int) $f['user_id'];
		}
		if ( ! empty( $f['search'] ) ) {
			$where[] = 'message LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( (string) $f['search'] ) . '%';
		}
		if ( ! empty( $f['from'] ) ) {
			$where[] = 'created_at >= %s';
			$args[]  = (string) $f['from'];
		}
		if ( ! empty( $f['to'] ) ) {
			$where[] = 'created_at <= %s';
			$args[]  = (string) $f['to'];
		}
		$w     = implode( ' AND ', $where );
		$total = (int) $wpdb->get_var( $args ? $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE $w", $args ) : "SELECT COUNT(*) FROM $t WHERE $w" ); // phpcs:ignore
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, created_at, user_id, module, action, object_type, object_id, message, ip FROM $t WHERE $w ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $limit, $offset ) ) ), ARRAY_A ); // phpcs:ignore
		return array( $rows ?: array(), $total );
	}
}
