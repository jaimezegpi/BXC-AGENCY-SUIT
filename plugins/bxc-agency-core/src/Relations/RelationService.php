<?php
namespace BXC\Core\Relations;

use BXC\Core\Contracts\RelationsContract;
use BXC\Core\Events\EventBus;
use BXC\Core\Install\Schema;
use BXC\Core\Modules\ModuleRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Sistema central de relaciones entre registros de distintos módulos.
 * Una relación A→B de un tipo es equivalente a B→A del mismo tipo: no se duplican.
 * El Client Manager usa el identificador de módulo `clients`.
 */
final class RelationService implements RelationsContract {
	public const CORE_ENTITIES = array( 'clients', 'media' );

	public function __construct( private ModuleRegistry $modules, private EventBus $events ) {}

	private function valid_module( string $module ): bool {
		return in_array( $module, self::CORE_ENTITIES, true ) || null !== $this->modules->get( $module );
	}

	public function find( string $sm, int $sid, string $tm, int $tid, string $type ): ?int {
		global $wpdb;
		$t  = Schema::table( 'relations' );
		$id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM $t WHERE relation_type = %s AND ((source_module = %s AND source_id = %d AND target_module = %s AND target_id = %d) OR (source_module = %s AND source_id = %d AND target_module = %s AND target_id = %d)) LIMIT 1", // phpcs:ignore
				$type, $sm, $sid, $tm, $tid, $tm, $tid, $sm, $sid
			)
		);
		return $id ? (int) $id : null;
	}

	public function relate( string $source_module, int $source_id, string $target_module, int $target_id, string $type = 'related' ): int|\WP_Error {
		global $wpdb;
		$sm   = sanitize_key( $source_module );
		$tm   = sanitize_key( $target_module );
		$type = sanitize_key( $type ) ?: 'related';
		if ( ! $this->valid_module( $sm ) || ! $this->valid_module( $tm ) ) {
			return new \WP_Error( 'bxc_relation_module', 'Módulo de relación no registrado.', array( 'status' => 400 ) );
		}
		if ( $source_id <= 0 || $target_id <= 0 || ( $sm === $tm && $source_id === $target_id ) ) {
			return new \WP_Error( 'bxc_relation_ids', 'Identificadores de relación no válidos.', array( 'status' => 400 ) );
		}
		$existing = $this->find( $sm, $source_id, $tm, $target_id, $type );
		if ( $existing ) {
			return $existing;
		}
		$ok = $wpdb->insert(
			Schema::table( 'relations' ),
			array(
				'source_module' => $sm,
				'source_id'     => $source_id,
				'target_module' => $tm,
				'target_id'     => $target_id,
				'relation_type' => $type,
				'created_at'    => current_time( 'mysql', true ),
				'created_by'    => get_current_user_id(),
			)
		);
		if ( ! $ok ) {
			// Carrera con el índice único: devolver la existente.
			$existing = $this->find( $sm, $source_id, $tm, $target_id, $type );
			return $existing ?: new \WP_Error( 'bxc_relation_db', 'No se pudo guardar la relación.', array( 'status' => 500 ) );
		}
		$id = (int) $wpdb->insert_id;
		$this->events->emit( 'relation.created', compact( 'id', 'sm', 'source_id', 'tm', 'target_id', 'type' ) );
		return $id;
	}

	public function get( int $id ): ?array {
		global $wpdb;
		$t   = Schema::table( 'relations' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore
		return $row ?: null;
	}

	public function unrelate( int $relation_id ): bool {
		global $wpdb;
		$ok = (bool) $wpdb->delete( Schema::table( 'relations' ), array( 'id' => $relation_id ), array( '%d' ) );
		if ( $ok ) {
			$this->events->emit( 'relation.deleted', array( 'id' => $relation_id ) );
		}
		return $ok;
	}

	/**
	 * Relaciones de un registro en ambos sentidos, normalizadas como "otro extremo".
	 *
	 * @return array{0:array<int,array<string,mixed>>,1:int}
	 */
	public function for_record( string $module, int $id, ?string $other_module = null, int $limit = 20, int $offset = 0 ): array {
		global $wpdb;
		$t   = Schema::table( 'relations' );
		$sql = "SELECT id, relation_type, created_at, created_by, target_module AS module, target_id AS record_id FROM $t WHERE source_module = %s AND source_id = %d"
			. ( $other_module ? ' AND target_module = %s' : '' )
			. " UNION ALL SELECT id, relation_type, created_at, created_by, source_module AS module, source_id AS record_id FROM $t WHERE target_module = %s AND target_id = %d"
			. ( $other_module ? ' AND source_module = %s' : '' );
		$args = $other_module ? array( $module, $id, $other_module, $module, $id, $other_module ) : array( $module, $id, $module, $id );

		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ($sql) r", $args ) ); // phpcs:ignore
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM ($sql) r ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $limit, $offset ) ) ), ARRAY_A ); // phpcs:ignore
		foreach ( $rows as &$r ) {
			$r['id']        = (int) $r['id'];
			$r['record_id'] = (int) $r['record_id'];
		}
		return array( $rows ?: array(), $total );
	}

	public function count_by_module( string $module, int $id ): array {
		global $wpdb;
		$t    = Schema::table( 'relations' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT m, COUNT(*) c FROM (SELECT target_module m FROM $t WHERE source_module = %s AND source_id = %d UNION ALL SELECT source_module m FROM $t WHERE target_module = %s AND target_id = %d) x GROUP BY m", // phpcs:ignore
				$module, $id, $module, $id
			),
			ARRAY_A
		);
		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[ $r['m'] ] = (int) $r['c'];
		}
		return $out;
	}

	public function delete_for_record( string $module, int $id ): int {
		global $wpdb;
		$t = Schema::table( 'relations' );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE (source_module = %s AND source_id = %d) OR (target_module = %s AND target_id = %d)", $module, $id, $module, $id ) ); // phpcs:ignore
	}

	/**
	 * Resuelve etiquetas de registros relacionados usando el resolver de cada módulo (una llamada por módulo, sin N+1).
	 *
	 * @param array<int,array<string,mixed>> $rows
	 * @return array<int,array<string,mixed>>
	 */
	public function hydrate( array $rows, callable $core_resolver ): array {
		$by_module = array();
		foreach ( $rows as $r ) {
			$by_module[ $r['module'] ][] = (int) $r['record_id'];
		}
		$resolved = array();
		foreach ( $by_module as $module => $ids ) {
			$m = $this->modules->get( $module );
			if ( $m && $m->resolver && $this->modules->is_active( $module ) ) {
				$resolved[ $module ] = (array) call_user_func( $m->resolver, array_unique( $ids ) );
			} else {
				$resolved[ $module ] = (array) $core_resolver( $module, array_unique( $ids ) );
			}
		}
		foreach ( $rows as &$r ) {
			$r['record'] = $resolved[ $r['module'] ][ $r['record_id'] ] ?? array( 'title' => sprintf( '%s #%d', $r['module'], $r['record_id'] ), 'available' => false );
		}
		return $rows;
	}
}
