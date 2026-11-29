<?php
namespace BXC\Reports;

defined( 'ABSPATH' ) || exit;

/** Versiones generadas: datos congelados + HTML + PDF (medios privados). */
final class Versions {
	public const KEEP = 20;

	public static function create( int $report_id, array $definition, int $user_id, string $mode, int $client_id, string $title, array $period ): int|\WP_Error {
		global $wpdb;
		$t = Installer::t();
		for ( $try = 0; $try < 3; $try++ ) {
			$next = 1 + (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(version) FROM $t WHERE report_id = %d", $report_id ) ); // phpcs:ignore
			$ok   = $wpdb->insert(
				$t,
				array(
					'report_id'   => $report_id,
					'version'     => $next,
					'status'      => 'queued',
					'mode'        => $mode,
					'user_id'     => $user_id,
					'client_id'   => $client_id,
					'title'       => mb_substr( $title, 0, 255 ),
					'period_from' => $period['from'],
					'period_to'   => $period['to'],
					'definition'  => wp_json_encode( $definition ),
					'created_at'  => current_time( 'mysql', true ),
				)
			);
			if ( $ok ) {
				return (int) $wpdb->insert_id;
			}
		}
		return new \WP_Error( 'bxc_db', 'No se pudo registrar la versión del informe.', array( 'status' => 500 ) );
	}

	public static function update( int $id, array $data ): void {
		global $wpdb;
		$wpdb->update( Installer::t(), $data, array( 'id' => $id ) );
	}

	public static function raw( int $id ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Installer::t() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore
		return $r ?: null;
	}

	public static function get( int $id ): ?array {
		$r = self::raw( $id );
		return $r ? self::row( $r ) : null;
	}

	public static function row( array $r ): array {
		$u = (int) $r['user_id'] ? get_userdata( (int) $r['user_id'] ) : null;
		return array(
			'id'          => (int) $r['id'],
			'report_id'   => (int) $r['report_id'],
			'version'     => (int) $r['version'],
			'status'      => $r['status'],
			'mode'        => $r['mode'],
			'user_id'     => (int) $r['user_id'],
			'user_name'   => $u ? $u->display_name : '',
			'title'       => $r['title'],
			'period_from' => $r['period_from'],
			'period_to'   => $r['period_to'],
			'data_as_of'  => $r['data_as_of'] ? mysql2date( 'c', $r['data_as_of'], false ) : null,
			'has_pdf'     => (int) $r['pdf_media_id'] > 0,
			'has_html'    => (int) $r['html_media_id'] > 0,
			'pdf_pages'   => (int) $r['pdf_pages'],
			'pdf_size'    => (int) $r['pdf_size'],
			'error'       => (string) $r['error'],
			'duration_ms' => (int) $r['duration_ms'],
			'created_at'  => mysql2date( 'c', $r['created_at'], false ),
			'finished_at' => $r['finished_at'] ? mysql2date( 'c', $r['finished_at'], false ) : null,
		);
	}

	/** Última versión (cualquier estado) de un informe. */
	public static function latest( int $report_id, bool $only_done = false ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Installer::t() . ' WHERE report_id = %d' . ( $only_done ? " AND status = 'done'" : '' ) . ' ORDER BY version DESC LIMIT 1', $report_id ), ARRAY_A ); // phpcs:ignore
		return $r ? self::row( $r ) : null;
	}

	public static function count( int $report_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Installer::t() . " WHERE report_id = %d AND status = 'done'", $report_id ) ); // phpcs:ignore
	}

	public static function count_since( string $gmt ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Installer::t() . " WHERE status = 'done' AND finished_at >= %s", $gmt ) ); // phpcs:ignore
	}

	/** @return array{0:array,1:int} */
	public static function list( int $report_id, int $limit = 20, int $offset = 0 ): array {
		global $wpdb;
		$t     = Installer::t();
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE report_id = %d", $report_id ) ); // phpcs:ignore
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE report_id = %d ORDER BY version DESC LIMIT %d OFFSET %d", $report_id, $limit, $offset ), ARRAY_A ); // phpcs:ignore
		return array( array_map( array( self::class, 'row' ), $rows ?: array() ), $total );
	}

	/** Informes generados recientemente (para paneles: campañas, clientes). */
	public static function recent( array $report_ids, int $limit = 10 ): array {
		global $wpdb;
		if ( ! $report_ids ) {
			return array();
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Installer::t() . " WHERE status = 'done' AND report_id IN (" . implode( ',', array_map( 'intval', $report_ids ) ) . ') ORDER BY finished_at DESC LIMIT %d', $limit ), ARRAY_A ); // phpcs:ignore
		return array_map( array( self::class, 'row' ), $rows ?: array() );
	}

	public static function delete( int $id ): bool {
		global $wpdb;
		$r = self::raw( $id );
		if ( ! $r ) {
			return false;
		}
		foreach ( array( 'html_media_id', 'pdf_media_id' ) as $k ) {
			if ( (int) $r[ $k ] ) {
				bxc_core_service( 'media' )->delete( (int) $r[ $k ] );
			}
		}
		return (bool) $wpdb->delete( Installer::t(), array( 'id' => $id ) );
	}

	public static function purge_report( int $report_id ): int {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . Installer::t() . ' WHERE report_id = %d', $report_id ) ); // phpcs:ignore
		foreach ( $ids as $id ) {
			self::delete( (int) $id );
		}
		return count( $ids );
	}

	/** Conserva las últimas KEEP versiones terminadas (las en curso no se tocan). */
	public static function retention( int $report_id ): int {
		global $wpdb;
		$keep = max( 1, (int) apply_filters( 'bxc_reports_keep_versions', self::KEEP ) );
		$ids  = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . Installer::t() . " WHERE report_id = %d AND status IN ('done','error') ORDER BY version DESC LIMIT 1000 OFFSET %d", $report_id, $keep ) ); // phpcs:ignore
		foreach ( $ids as $id ) {
			self::delete( (int) $id );
		}
		return count( $ids );
	}

	/** Versiones atascadas (proceso interrumpido) pasan a error tras 30 minutos. */
	public static function reap(): int {
		global $wpdb;
		return (int) $wpdb->query( $wpdb->prepare( 'UPDATE ' . Installer::t() . " SET status = 'error', error = %s, finished_at = %s WHERE status = 'running' AND created_at < %s", 'Proceso interrumpido (tiempo agotado).', current_time( 'mysql', true ), gmdate( 'Y-m-d H:i:s', time() - 30 * MINUTE_IN_SECONDS ) ) ); // phpcs:ignore
	}
}
