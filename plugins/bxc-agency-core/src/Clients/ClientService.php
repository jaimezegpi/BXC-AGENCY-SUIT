<?php
namespace BXC\Core\Clients;

use BXC\Core\Audit\AuditLogger;
use BXC\Core\Contracts\ClientsContract;
use BXC\Core\Contracts\RelationsContract;
use BXC\Core\Events\EventBus;

defined( 'ABSPATH' ) || exit;

/**
 * Client Manager: directorio único de clientes compartido por todos los módulos (CPT `bxc_client`).
 */
final class ClientService implements ClientsContract {
	public const POST_TYPE = 'bxc_client';
	public const STATUSES  = array(
		'active'   => 'Activo',
		'prospect' => 'Prospecto',
		'paused'   => 'En pausa',
		'archived' => 'Archivado',
	);

	public function __construct( private RelationsContract $relations, private EventBus $events, private AuditLogger $audit ) {}

	public static function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array( 'name' => 'Clientes BXC', 'singular_name' => 'Cliente BXC' ),
				'public'              => false,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'publicly_queryable'  => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
			)
		);
	}

	/** @param array<string,mixed> $data @return array<string,mixed>|\WP_Error */
	private function sanitize( array $data, ?array $current = null ): array|\WP_Error {
		$c   = $current ?? array();
		$out = array(
			'trade_name' => isset( $data['trade_name'] ) ? sanitize_text_field( (string) $data['trade_name'] ) : ( $c['trade_name'] ?? '' ),
			'legal_name' => isset( $data['legal_name'] ) ? sanitize_text_field( (string) $data['legal_name'] ) : ( $c['legal_name'] ?? '' ),
			'tax_id'     => isset( $data['tax_id'] ) ? sanitize_text_field( (string) $data['tax_id'] ) : ( $c['tax_id'] ?? '' ),
			'status'     => isset( $data['status'] ) ? sanitize_key( (string) $data['status'] ) : ( $c['status'] ?? 'active' ),
			'notes'      => isset( $data['notes'] ) ? sanitize_textarea_field( (string) $data['notes'] ) : ( $c['notes'] ?? '' ),
			'emails'     => $c['emails'] ?? array(),
			'phones'     => $c['phones'] ?? array(),
			'websites'   => $c['websites'] ?? array(),
			'contacts'   => $c['contacts'] ?? array(),
		);
		if ( '' === $out['trade_name'] ) {
			return new \WP_Error( 'bxc_client_name', 'El nombre comercial es obligatorio.', array( 'status' => 400 ) );
		}
		if ( ! isset( self::STATUSES[ $out['status'] ] ) ) {
			return new \WP_Error( 'bxc_client_status', 'Estado de cliente no válido.', array( 'status' => 400 ) );
		}
		if ( isset( $data['emails'] ) ) {
			$out['emails'] = array();
			foreach ( (array) $data['emails'] as $e ) {
				$e = sanitize_email( (string) $e );
				if ( '' === $e ) {
					continue;
				}
				$out['emails'][] = $e;
			}
		}
		if ( isset( $data['phones'] ) ) {
			$out['phones'] = array_values( array_filter( array_map( static fn( $p ) => preg_replace( '/[^0-9+()\-\s]/', '', (string) $p ), (array) $data['phones'] ) ) );
		}
		if ( isset( $data['websites'] ) ) {
			$out['websites'] = array();
			foreach ( (array) $data['websites'] as $w ) {
				$w = esc_url_raw( trim( (string) $w ), array( 'http', 'https' ) );
				if ( $w ) {
					$out['websites'][] = $w;
				}
			}
		}
		if ( isset( $data['contacts'] ) ) {
			$out['contacts'] = array();
			foreach ( (array) $data['contacts'] as $ct ) {
				$ct = (array) $ct;
				$row = array(
					'name'  => sanitize_text_field( (string) ( $ct['name'] ?? '' ) ),
					'role'  => sanitize_text_field( (string) ( $ct['role'] ?? '' ) ),
					'email' => sanitize_email( (string) ( $ct['email'] ?? '' ) ),
					'phone' => preg_replace( '/[^0-9+()\-\s]/', '', (string) ( $ct['phone'] ?? '' ) ),
				);
				if ( $row['name'] || $row['email'] ) {
					$out['contacts'][] = $row;
				}
			}
		}
		foreach ( array( 'emails', 'phones', 'websites', 'contacts' ) as $k ) {
			$out[ $k ] = array_slice( array_values( array_unique( $out[ $k ], SORT_REGULAR ) ), 0, 50 );
		}
		return $out;
	}

	/** @param array<string,mixed> $d */
	private function persist( int $id, array $d ): int|\WP_Error {
		$contact_text = implode( ' ', array_map( static fn( $c ) => $c['name'] . ' ' . $c['email'], $d['contacts'] ) );
		$postarr      = array(
			'post_type'    => self::POST_TYPE,
			'post_status'  => 'publish',
			'post_title'   => $d['trade_name'],
			// Índice de búsqueda: permite buscar por razón social, RUT, correos, webs y contactos con la búsqueda nativa.
			'post_excerpt' => implode( ' ', array_filter( array( $d['legal_name'], $d['tax_id'], implode( ' ', $d['emails'] ), implode( ' ', $d['websites'] ), $contact_text ) ) ),
		);
		if ( $id ) {
			$postarr['ID'] = $id;
		}
		$result = $id ? wp_update_post( wp_slash( $postarr ), true ) : wp_insert_post( wp_slash( $postarr ), true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$id = (int) $result;
		update_post_meta( $id, '_bxc_status', $d['status'] );
		update_post_meta( $id, '_bxc_data', wp_slash( wp_json_encode( array_diff_key( $d, array( 'trade_name' => 1, 'status' => 1 ) ) ) ) );
		clean_post_cache( $id );
		return $id;
	}

	public function create( array $data ): int|\WP_Error {
		$d = $this->sanitize( $data );
		if ( is_wp_error( $d ) ) {
			return $d;
		}
		$id = $this->persist( 0, $d );
		if ( ! is_wp_error( $id ) ) {
			$this->audit->log( 'core', 'client_created', sprintf( 'Cliente creado: %s', $d['trade_name'] ), 'client', $id );
			$this->events->emit( 'client.created', array( 'client_id' => $id ) );
		}
		return $id;
	}

	public function update( int $id, array $data ): int|\WP_Error {
		$current = $this->get( $id );
		if ( ! $current ) {
			return new \WP_Error( 'bxc_client_not_found', 'Cliente no encontrado.', array( 'status' => 404 ) );
		}
		$d = $this->sanitize( $data, $current );
		if ( is_wp_error( $d ) ) {
			return $d;
		}
		$res = $this->persist( $id, $d );
		if ( ! is_wp_error( $res ) ) {
			$this->audit->log( 'core', 'client_updated', sprintf( 'Cliente actualizado: %s', $d['trade_name'] ), 'client', $id, array( 'fields' => array_keys( $data ) ) );
			$this->events->emit( 'client.updated', array( 'client_id' => $id ) );
		}
		return $res;
	}

	public function exists( int $id ): bool {
		return $id > 0 && self::POST_TYPE === get_post_type( $id );
	}

	public function get( int $id ): ?array {
		$post = get_post( $id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}
		return $this->format( $post );
	}

	/** @return array<string,mixed> */
	private function format( \WP_Post $p ): array {
		$data = json_decode( (string) get_post_meta( $p->ID, '_bxc_data', true ), true );
		$data = is_array( $data ) ? $data : array();
		return array(
			'id'         => $p->ID,
			'trade_name' => $p->post_title,
			'legal_name' => (string) ( $data['legal_name'] ?? '' ),
			'tax_id'     => (string) ( $data['tax_id'] ?? '' ),
			'status'     => (string) ( get_post_meta( $p->ID, '_bxc_status', true ) ?: 'active' ),
			'notes'      => (string) ( $data['notes'] ?? '' ),
			'emails'     => (array) ( $data['emails'] ?? array() ),
			'phones'     => (array) ( $data['phones'] ?? array() ),
			'websites'   => (array) ( $data['websites'] ?? array() ),
			'contacts'   => (array) ( $data['contacts'] ?? array() ),
			'created_at' => mysql_to_rfc3339( $p->post_date_gmt ),
			'updated_at' => mysql_to_rfc3339( $p->post_modified_gmt ),
		);
	}

	public function archive( int $id ): bool|\WP_Error {
		$res = $this->update( $id, array( 'status' => 'archived' ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$this->events->emit( 'client.archived', array( 'client_id' => $id ) );
		return true;
	}

	/** Eliminación definitiva: borra el cliente y sus relaciones. Los módulos reciben `client.deleted` para desvincular sus registros. */
	public function delete( int $id ): bool|\WP_Error {
		$client = $this->get( $id );
		if ( ! $client ) {
			return new \WP_Error( 'bxc_client_not_found', 'Cliente no encontrado.', array( 'status' => 404 ) );
		}
		$this->events->emit( 'client.deleted', array( 'client_id' => $id ) );
		$removed = $this->relations->delete_for_record( 'clients', $id );
		wp_delete_post( $id, true );
		$this->audit->log( 'core', 'client_deleted', sprintf( 'Cliente eliminado: %s', $client['trade_name'] ), 'client', $id, array( 'relations_removed' => $removed ) );
		return true;
	}

	public function query( array $filters, int $limit, int $offset ): array {
		$orderby = in_array( $filters['orderby'] ?? '', array( 'title', 'date', 'modified' ), true ) ? $filters['orderby'] : 'title';
		$args    = array(
			'post_type'              => self::POST_TYPE,
			'post_status'            => 'publish',
			'posts_per_page'         => $limit,
			'offset'                 => $offset,
			'orderby'                => $orderby,
			'order'                  => 'desc' === strtolower( (string) ( $filters['order'] ?? '' ) ) ? 'DESC' : ( 'title' === $orderby ? 'ASC' : 'DESC' ),
			'no_found_rows'          => false,
			'update_post_term_cache' => false,
		);
		if ( ! empty( $filters['search'] ) ) {
			$args['s'] = (string) $filters['search'];
		}
		if ( ! empty( $filters['status'] ) && isset( self::STATUSES[ $filters['status'] ] ) ) {
			$args['meta_query'] = array( array( 'key' => '_bxc_status', 'value' => $filters['status'] ) ); // phpcs:ignore
		} elseif ( empty( $filters['include_archived'] ) ) {
			$args['meta_query'] = array( array( 'key' => '_bxc_status', 'value' => 'archived', 'compare' => '!=' ) ); // phpcs:ignore
		}
		$q = new \WP_Query( $args );
		return array( array_map( array( $this, 'format' ), $q->posts ), (int) $q->found_posts );
	}

	public function lookup( string $search = '', int $limit = 20 ): array {
		[ $items ] = $this->query( array( 'search' => $search ), min( 50, max( 1, $limit ) ), 0 );
		return array_map( static fn( $c ) => array( 'id' => $c['id'], 'name' => $c['trade_name'] ), $items );
	}

	/** Resolver para relaciones. @param int[] $ids */
	public function resolve( array $ids ): array {
		$out = array();
		if ( ! $ids ) {
			return $out;
		}
		$q = new \WP_Query( array( 'post_type' => self::POST_TYPE, 'post__in' => $ids, 'posts_per_page' => count( $ids ), 'no_found_rows' => true ) );
		foreach ( $q->posts as $p ) {
			$out[ $p->ID ] = array( 'title' => $p->post_title, 'route' => 'clients/' . $p->ID, 'available' => true );
		}
		return $out;
	}

	/** @return array<string,int> */
	public function counts(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT pm.meta_value s, COUNT(*) c FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_bxc_status' WHERE p.post_type = %s AND p.post_status = 'publish' GROUP BY pm.meta_value", self::POST_TYPE ), ARRAY_A );
		$out  = array_fill_keys( array_keys( self::STATUSES ), 0 );
		foreach ( (array) $rows as $r ) {
			$out[ $r['s'] ] = (int) $r['c'];
		}
		return $out;
	}
}
