<?php
namespace BXC\Stats;

use BXC\Core\Frontend\Router;
use BXC\Core\Security\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Leads atribuidos: nombre, correo y teléfono (y opcionalmente otros campos no sensibles) CIFRADOS con AES-256-GCM del Core.
 * Las columnas en claro solo contienen metadatos de atribución. Acceso con la capacidad bxc_stats_leads y auditoría.
 */
final class Leads {
	public const STATUSES = array( 'new' => 'Nuevo', 'contacted' => 'Contactado', 'qualified' => 'Calificado', 'won' => 'Ganado', 'lost' => 'Perdido', 'spam' => 'Spam' );

	/** Asigna nombre/correo/teléfono según las listas de campos configuradas (heurística del BXC-Stats original). */
	public static function map( array $fields ): array {
		$pick = static function ( string $setting ) use ( $fields ): string {
			$vals = array();
			foreach ( Settings::csv( $setting ) as $k ) {
				$k = sanitize_key( remove_accents( $k ) );
				if ( isset( $fields[ $k ] ) && '' !== $fields[ $k ] && ! in_array( $fields[ $k ], $vals, true ) ) {
					$vals[] = $fields[ $k ];
				}
			}
			return mb_substr( trim( implode( ' ', $vals ) ), 0, 200 );
		};
		$email = '';
		foreach ( Settings::csv( 'lead_email_fields' ) as $k ) {
			$k = sanitize_key( $k );
			if ( ! empty( $fields[ $k ] ) && is_email( $fields[ $k ] ) ) {
				$email = sanitize_email( $fields[ $k ] );
				break;
			}
		}
		if ( '' === $email ) {
			foreach ( $fields as $v ) {
				if ( is_email( $v ) ) {
					$email = sanitize_email( $v );
					break;
				}
			}
		}
		$out = array( 'name' => $pick( 'lead_name_fields' ), 'email' => $email, 'phone' => $pick( 'lead_phone_fields' ) );
		if ( Settings::get( 'lead_extra' ) ) {
			$used  = array_merge( Settings::csv( 'lead_name_fields' ), Settings::csv( 'lead_email_fields' ), Settings::csv( 'lead_phone_fields' ) );
			$extra = array();
			foreach ( $fields as $k => $v ) {
				if ( in_array( $k, $used, true ) || preg_match( Settings::SENSITIVE, $k ) || str_starts_with( $k, 'utm_' ) || 'gclid' === $k ) {
					continue;
				}
				$extra[ $k ] = mb_substr( (string) $v, 0, 1000 );
			}
			$out['fields'] = array_slice( $extra, 0, 40, true );
		}
		return $out;
	}

	public static function email_hash( string $email ): string {
		return '' === $email ? '' : hash_hmac( 'sha256', strtolower( trim( $email ) ), Settings::salt() );
	}

	public static function store( string $source, string $ref, string $title, array $fields ): int {
		global $wpdb;
		$data = self::map( $fields );
		if ( '' === $data['email'] && '' === $data['phone'] && '' === $data['name'] && empty( $data['fields'] ) ) {
			return 0;
		}
		$row  = Ingest::current_session();
		$hint = isset( $_POST['_bxc_stats'] ) ? json_decode( wp_unslash( (string) $_POST['_bxc_stats'] ), true ) : null; // phpcs:ignore
		$hint = is_array( $hint ) ? $hint : array();
		$utm  = $row ? array_intersect_key( $row, array_flip( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ) ) ) : Ingest::utm( (array) ( $hint['utm'] ?? array() ) );
		// Respaldo: campos UTM enviados en el propio formulario (como hacía BXC-Stats 1.x).
		foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ) as $k ) {
			if ( empty( $utm[ $k ] ) && ! empty( $fields[ $k ] ) ) {
				$utm[ $k ] = mb_substr( strtolower( $fields[ $k ] ), 0, 150 );
			}
		}
		$utm += array_fill_keys( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ), '' );
		$ref_host = $row['referrer'] ?? Classify::host( (string) ( $hint['ref'] ?? '' ) );
		$page     = Classify::path( (string) ( wp_get_referer() ?: ( $hint['landing'] ?? '/' ) ) );
		$wpdb->insert(
			Installer::t( 'leads' ),
			array(
				'created_at'   => Ingest::now(),
				'session'      => $row['sid'] ?? '',
				'source'       => substr( sanitize_key( $source ), 0, 20 ),
				'form_ref'     => substr( sanitize_text_field( $ref ), 0, 60 ),
				'form_title'   => $title,
				'page'         => $page,
				'channel'      => $row['channel'] ?? Classify::channel( $utm, $ref_host, '' ),
				'referrer'     => $ref_host,
				'utm_source'   => $utm['utm_source'],
				'utm_medium'   => $utm['utm_medium'],
				'utm_campaign' => $utm['utm_campaign'],
				'utm_term'     => $utm['utm_term'],
				'utm_content'  => $utm['utm_content'],
				'click_id'     => $row['click_id'] ?? '',
				'email_hash'   => self::email_hash( $data['email'] ),
				'status'       => 'new',
				'data'         => Crypto::encrypt( (string) wp_json_encode( $data ) ),
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( $id ) {
			bxc_core_service( 'events' )->emit( 'stats.lead.created', array( 'id' => $id, 'form' => $ref, 'source' => $source, 'channel' => $row['channel'] ?? '', 'utm_campaign' => $utm['utm_campaign'] ) );
			bxc_core_service( 'notifications' )->notify(
				array(
					'module'     => Module::ID,
					'level'      => 'info',
					'title'      => 'Nuevo lead: ' . ( $title ?: $ref ),
					'message'    => $utm['utm_campaign'] ? 'Campaña: ' . $utm['utm_campaign'] : 'Canal: ' . ( Classify::CHANNELS[ $row['channel'] ?? 'direct' ] ?? 'Directo' ),
					'link'       => '/' . Router::base() . '/stats/leads',
					'group_key'  => 'stats:lead:' . $ref,
					'capability' => 'bxc_stats_leads',
				)
			);
			bxc_core_service( 'summary' )->invalidate( Module::ID );
		}
		return $id;
	}

	/** @return array{0:string,1:array} WHERE + argumentos. */
	private static function where( array $f ): array {
		global $wpdb;
		$w = array( '1=1' );
		if ( ! empty( $f['from'] ) ) {
			$w[] = $wpdb->prepare( 'created_at >= %s', get_gmt_from_date( $f['from'] . ' 00:00:00' ) );
		}
		if ( ! empty( $f['to'] ) ) {
			$w[] = $wpdb->prepare( 'created_at <= %s', get_gmt_from_date( $f['to'] . ' 23:59:59' ) );
		}
		foreach ( array( 'utm_campaign', 'utm_source', 'utm_medium', 'channel', 'source', 'form_ref', 'status' ) as $k ) {
			if ( isset( $f[ $k ] ) && '' !== $f[ $k ] ) {
				$w[] = $wpdb->prepare( "$k = %s", (string) $f[ $k ] ); // phpcs:ignore -- columna de lista blanca.
			}
		}
		if ( ! empty( $f['search'] ) ) {
			$s   = (string) $f['search'];
			$w[] = is_email( $s ) ? $wpdb->prepare( 'email_hash = %s', self::email_hash( $s ) ) : $wpdb->prepare( '(form_title LIKE %s OR utm_campaign LIKE %s OR page LIKE %s)', '%' . $wpdb->esc_like( $s ) . '%', '%' . $wpdb->esc_like( $s ) . '%', '%' . $wpdb->esc_like( $s ) . '%' );
		}
		return array( implode( ' AND ', $w ), array() );
	}

	public static function query( array $f, int $limit, int $offset, bool $decrypt = false ): array {
		global $wpdb;
		$t        = Installer::t( 'leads' );
		[ $where ] = self::where( $f );
		$total    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $where" ); // phpcs:ignore
		$rows     = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE $where ORDER BY id DESC LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A ); // phpcs:ignore
		return array( array_map( static fn( $r ) => self::row( $r, $decrypt ), $rows ), $total );
	}

	public static function get( int $id ): ?array {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Installer::t( 'leads' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore
		return $r ? self::row( $r, true ) : null;
	}

	public static function row( array $r, bool $decrypt ): array {
		$out = array(
			'id'           => (int) $r['id'],
			'created_at'   => mysql_to_rfc3339( $r['created_at'] ),
			'source'       => $r['source'],
			'source_label' => Settings::LEAD_SOURCES[ $r['source'] ] ?? $r['source'],
			'form_ref'     => $r['form_ref'],
			'form_title'   => $r['form_title'],
			'page'         => $r['page'],
			'channel'      => $r['channel'],
			'channel_label'=> Classify::CHANNELS[ $r['channel'] ] ?? $r['channel'],
			'referrer'     => $r['referrer'],
			'utm_source'   => $r['utm_source'],
			'utm_medium'   => $r['utm_medium'],
			'utm_campaign' => $r['utm_campaign'],
			'utm_term'     => $r['utm_term'],
			'utm_content'  => $r['utm_content'],
			'click_id'     => $r['click_id'],
			'status'       => $r['status'],
			'status_label' => self::STATUSES[ $r['status'] ] ?? $r['status'],
		);
		if ( $decrypt ) {
			$d   = json_decode( (string) Crypto::decrypt( (string) $r['data'] ), true );
			$d   = is_array( $d ) ? $d : array();
			$out += array( 'name' => (string) ( $d['name'] ?? '' ), 'email' => (string) ( $d['email'] ?? '' ), 'phone' => (string) ( $d['phone'] ?? '' ), 'fields' => (array) ( $d['fields'] ?? array() ) );
		}
		return $out;
	}

	public static function set_status( int $id, string $status ): bool {
		global $wpdb;
		if ( ! isset( self::STATUSES[ $status ] ) ) {
			return false;
		}
		return false !== $wpdb->update( Installer::t( 'leads' ), array( 'status' => $status ), array( 'id' => $id ) );
	}

	public static function delete( int $id ): bool {
		global $wpdb;
		return (bool) $wpdb->delete( Installer::t( 'leads' ), array( 'id' => $id ) );
	}

	/** Totales por formulario para informes (sin datos personales). */
	public static function by_form( string $from, string $to ): array {
		global $wpdb;
		$t = Installer::t( 'leads' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT form_title, form_ref, source, COUNT(*) AS leads, SUM(utm_campaign <> '') AS with_campaign FROM $t WHERE created_at BETWEEN %s AND %s AND status <> 'spam' GROUP BY form_ref, form_title, source ORDER BY leads DESC LIMIT 50", get_gmt_from_date( $from . ' 00:00:00' ), get_gmt_from_date( $to . ' 23:59:59' ) ), ARRAY_A ) ?: array(); // phpcs:ignore
	}

	public static function count( string $from, string $to, array $f = array() ): int {
		[ , $total ] = self::query( $f + array( 'from' => $from, 'to' => $to ), 1, 0 );
		return $total;
	}

	public static function cleanup(): int {
		global $wpdb;
		$limit = gmdate( 'Y-m-d H:i:s', time() - (int) Settings::get( 'lead_retention_days' ) * DAY_IN_SECONDS );
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Installer::t( 'leads' ) . ' WHERE created_at < %s LIMIT 5000', $limit ) ); // phpcs:ignore
	}
}
