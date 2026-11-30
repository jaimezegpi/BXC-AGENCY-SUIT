<?php
namespace BXC\Stats;

use BXC\Core\Security\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Importación de BXC-Stats 1.x ({prefijo}bxc_stats_data): visitas (interaction = 1) → sesiones y páginas vistas;
 * formularios (interaction = 99) → conversiones `lead` y, solo si se pide explícitamente, leads cifrados.
 * Por lotes en segundo plano (Scheduler del Core), reanudable e idempotente por id de origen. No modifica la tabla original.
 */
final class Migration {
	public const OPTION = 'bxc_stats_migration';
	public const BATCH  = 2000;

	public static function legacy_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'bxc_stats_data';
	}

	public static function exists(): bool {
		global $wpdb;
		$t = self::legacy_table();
		return $t === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) );
	}

	public static function status(): array {
		$st = get_option( self::OPTION, array() );
		$st = is_array( $st ) ? $st : array();
		if ( ! self::exists() ) {
			return array( 'available' => false ) + $st;
		}
		global $wpdb;
		$t = self::legacy_table();
		return array(
			'available' => true,
			'rows'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" ), // phpcs:ignore
			'forms'     => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE interaction = 99" ), // phpcs:ignore
			'legacy_active' => self::legacy_plugin_active(),
		) + $st + array( 'status' => 'idle', 'last_id' => 0, 'imported' => 0, 'leads' => 0 );
	}

	public static function legacy_plugin_active(): bool {
		return function_exists( 'bxc_stats_add_unique_visit' );
	}

	public static function start( bool $with_leads ): array|\WP_Error {
		if ( ! self::exists() ) {
			return new \WP_Error( 'bxc_not_found', 'No se encontró la tabla de BXC-Stats 1.x en este sitio.', array( 'status' => 404 ) );
		}
		$st = self::status();
		if ( 'running' === ( $st['status'] ?? '' ) ) {
			return new \WP_Error( 'bxc_busy', 'La importación ya está en curso.', array( 'status' => 409 ) );
		}
		update_option( self::OPTION, array( 'status' => 'running', 'last_id' => (int) ( $st['last_id'] ?? 0 ), 'imported' => (int) ( $st['imported'] ?? 0 ), 'leads' => (int) ( $st['leads'] ?? 0 ), 'with_leads' => $with_leads, 'started_at' => gmdate( 'c' ) ), false );
		bxc_core_service( 'scheduler' )->enqueue( 'stats.migrate' );
		bxc_core_service( 'audit' )->log( Module::ID, 'migration_started', 'Importación desde BXC-Stats 1.x' . ( $with_leads ? ' (con leads)' : '' ) );
		return self::status();
	}

	/** Procesa un lote; se vuelve a encolar mientras queden filas. */
	public static function run(): int {
		global $wpdb;
		$st = get_option( self::OPTION, array() );
		if ( ! is_array( $st ) || 'running' !== ( $st['status'] ?? '' ) || ! self::exists() ) {
			return 0;
		}
		$t    = self::legacy_table();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE id > %d ORDER BY id ASC LIMIT %d", (int) $st['last_id'], self::BATCH ), ARRAY_A ); // phpcs:ignore
		foreach ( $rows as $r ) {
			self::import_row( $r, ! empty( $st['with_leads'] ) ) && ++$st['imported'];
			if ( 99 === (int) $r['interaction'] && ! empty( $st['with_leads'] ) ) {
				++$st['leads'];
			}
			$st['last_id'] = (int) $r['id'];
		}
		if ( count( $rows ) < self::BATCH ) {
			$st['status']      = 'done';
			$st['finished_at'] = gmdate( 'c' );
			// Reconsolida todo el histórico importado.
			delete_option( 'bxc_stats_rolled' );
			bxc_core_service( 'scheduler' )->enqueue( 'stats.rollup' );
			Query::bust();
			bxc_core_service( 'audit' )->log( Module::ID, 'migration_done', sprintf( 'Importación finalizada: %d registros, %d leads.', $st['imported'], $st['leads'] ) );
		} else {
			bxc_core_service( 'scheduler' )->enqueue( 'stats.migrate' );
		}
		update_option( self::OPTION, $st, false );
		return count( $rows );
	}

	private static function import_row( array $r, bool $with_leads ): bool {
		global $wpdb;
		$time = (string) ( $r['time'] ?? '' );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}/', $time ) || str_starts_with( $time, '0000' ) ) {
			return false;
		}
		$day  = substr( $time, 0, 10 );
		$gmt  = get_gmt_from_date( $time );
		$sess = Ingest::h( 'legacy', (string) $r['session_id'] );
		$vis  = Ingest::h( 'd', $day, (string) $r['ip'], 'legacy' );
		$path = Classify::path( (string) ( $r['url'] ?: '/' ) );
		$utm  = Ingest::utm( $r );
		$ref  = Classify::host( (string) $r['http_referer'] );
		if ( $ref && Tracker::host_allowed( $ref ) ) {
			$ref = '';
		}
		$cid  = '' !== (string) ( $r['gclid'] ?? '' ) ? 'gclid' : '';
		$s    = Installer::t( 'sessions' );
		$is99 = 99 === (int) $r['interaction'];
		$wpdb->query( // phpcs:ignore
			$wpdb->prepare(
				"INSERT INTO $s (sid, visitor, day, started_at, last_at, entry_path, exit_path, pageviews, events, conversions, referrer, channel, utm_source, utm_medium, utm_campaign, utm_term, utm_content, click_id)
				VALUES (%s, %s, %s, %s, %s, %s, %s, %d, %d, %d, %s, %s, %s, %s, %s, %s, %s, %s)
				ON DUPLICATE KEY UPDATE pageviews = pageviews + VALUES(pageviews), events = events + VALUES(events), conversions = conversions + VALUES(conversions), last_at = GREATEST(last_at, VALUES(last_at)), exit_path = IF(VALUES(pageviews) > 0, VALUES(exit_path), exit_path)", // phpcs:ignore
				$sess, $vis, $day, $gmt, $gmt, $path, $path, $is99 ? 0 : 1, $is99 ? 1 : 0, $is99 ? 1 : 0, $ref, Classify::channel( $utm, $ref, $cid ), $utm['utm_source'], $utm['utm_medium'], $utm['utm_campaign'], $utm['utm_term'], $utm['utm_content'], $cid
			)
		);
		$wpdb->insert(
			Installer::t( 'hits' ),
			array(
				'created_at' => $gmt,
				'day'        => $day,
				'session'    => $sess,
				'visitor'    => $vis,
				'pv'         => 'L' . substr( (string) $r['id'], 0, 15 ),
				'type'       => $is99 ? 2 : 1,
				'event_key'  => $is99 ? 'lead' : '',
				'path'       => $path,
				'post_id'    => (int) $r['post_id'],
				'label'      => $is99 ? 'cf7:' . (int) $r['form_id'] : '',
				'conversion' => $is99 ? 1 : 0,
			)
		);
		if ( $is99 && $with_leads ) {
			$data = array( 'name' => trim( (string) $r['name'] ), 'email' => sanitize_email( trim( (string) $r['email'] ) ), 'phone' => trim( (string) $r['phone'] ) );
			$wpdb->insert(
				Installer::t( 'leads' ),
				array(
					'created_at'   => $gmt,
					'session'      => $sess,
					'source'       => 'cf7',
					'form_ref'     => 'cf7:' . (int) $r['form_id'],
					'form_title'   => 'Formulario #' . (int) $r['form_id'] . ' (importado)',
					'page'         => $path,
					'channel'      => Classify::channel( $utm, $ref, $cid ),
					'referrer'     => $ref,
					'utm_source'   => $utm['utm_source'],
					'utm_medium'   => $utm['utm_medium'],
					'utm_campaign' => $utm['utm_campaign'],
					'utm_term'     => $utm['utm_term'],
					'utm_content'  => $utm['utm_content'],
					'click_id'     => $cid,
					'email_hash'   => Leads::email_hash( $data['email'] ),
					'status'       => 'new',
					'data'         => Crypto::encrypt( (string) wp_json_encode( $data ) ),
				)
			);
		}
		return true;
	}
}
