<?php
namespace BXC\Core\Records;

use BXC\Core\Security\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Kit de registros para módulos: CPT propio del módulo + esquema de campos saneados,
 * estados, búsqueda, paginación, vínculo con cliente/campaña mediante el sistema de relaciones,
 * enlaces públicos revocables, duplicado, auditoría e historial.
 *
 * Cada módulo crea su propia instancia (su CPT y sus datos le pertenecen); el Core solo aporta el contrato.
 */
final class RecordType {
	public readonly string $module;
	public readonly string $post_type;
	public readonly string $label;
	public readonly string $event_prefix;
	/** @var array<string,array<string,mixed>> */
	public readonly array $fields;
	/** @var array<string,string> */
	public readonly array $statuses;
	public readonly string $default_status;
	public readonly string $archived_status;
	public readonly string $title_field;
	/** @var string[] */
	public readonly array $search_fields;
	/** @var array<string,callable> */
	private array $hooks;

	/** @param array<string,mixed> $cfg */
	private bool $female = false;

	/** Concordancia de género del participio en mensajes (creado/creada). */
	private function g( string $word ): string {
		return $this->female ? substr( $word, 0, -1 ) . 'a' : $word;
	}

	public function __construct( array $cfg ) {
		$this->module          = sanitize_key( $cfg['module'] );
		$this->post_type       = substr( sanitize_key( $cfg['post_type'] ), 0, 20 );
		$this->label           = (string) ( $cfg['label'] ?? $this->module );
		$this->female          = ! empty( $cfg['female'] );
		$this->event_prefix    = (string) ( $cfg['event_prefix'] ?? $this->module );
		$this->fields          = (array) $cfg['fields'];
		$this->statuses        = (array) ( $cfg['statuses'] ?? array( 'active' => 'Activo', 'archived' => 'Archivado' ) );
		$this->default_status  = (string) ( $cfg['default_status'] ?? array_key_first( $this->statuses ) );
		$this->archived_status = (string) ( $cfg['archived_status'] ?? 'archived' );
		$this->title_field     = (string) ( $cfg['title_field'] ?? 'name' );
		$this->search_fields   = (array) ( $cfg['search_fields'] ?? array() );
		$this->hooks           = array_filter( (array) ( $cfg['hooks'] ?? array() ), 'is_callable' );
	}

	public function register_post_type(): void {
		register_post_type(
			$this->post_type,
			array(
				'labels'              => array( 'name' => $this->label ),
				'public'              => false,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
			)
		);
	}

	/* ------------------------------------------------------------------ Saneamiento */

	private function sanitize_value( string $name, array $def, mixed $v ): mixed {
		if ( isset( $def['sanitize'] ) && is_callable( $def['sanitize'] ) ) {
			return call_user_func( $def['sanitize'], $v );
		}
		$type = $def['type'] ?? 'string';
		switch ( $type ) {
			case 'text':
				return mb_substr( sanitize_textarea_field( (string) $v ), 0, (int) ( $def['max'] ?? 20000 ) );
			case 'int':
				$i = (int) $v;
				return isset( $def['min'] ) ? max( (int) $def['min'], isset( $def['max'] ) ? min( (int) $def['max'], $i ) : $i ) : $i;
			case 'float':
				return is_numeric( $v ) ? (float) $v : null;
			case 'bool':
				return (bool) filter_var( $v, FILTER_VALIDATE_BOOLEAN );
			case 'url':
				return '' === trim( (string) $v ) ? '' : esc_url_raw( trim( (string) $v ), array( 'http', 'https' ) );
			case 'email':
				return sanitize_email( (string) $v );
			case 'color':
				return sanitize_hex_color( (string) $v ) ?: (string) ( $def['default'] ?? '' );
			case 'enum':
				return array_key_exists( (string) $v, (array) $def['options'] ) ? (string) $v : (string) ( $def['default'] ?? array_key_first( (array) $def['options'] ) );
			case 'date':
				$v = trim( (string) $v );
				return preg_match( '/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $v ) ? $v : '';
			case 'tags':
				$items = is_array( $v ) ? $v : explode( ',', (string) $v );
				$items = array_filter( array_map( static fn( $t ) => mb_substr( sanitize_text_field( (string) $t ), 0, 60 ), $items ) );
				return array_slice( array_values( array_unique( $items ) ), 0, 50 );
			case 'ids':
				return array_slice( array_values( array_unique( array_filter( array_map( 'absint', (array) $v ) ) ) ), 0, 500 );
			case 'json':
				return is_array( $v ) ? $v : array();
			default:
				return mb_substr( sanitize_text_field( (string) $v ), 0, (int) ( $def['max'] ?? 255 ) );
		}
	}

	/** @return array<string,mixed>|\WP_Error */
	private function sanitize( array $input, ?array $current ): array|\WP_Error {
		$out = array();
		foreach ( $this->fields as $name => $def ) {
			if ( array_key_exists( $name, $input ) ) {
				$out[ $name ] = $this->sanitize_value( $name, $def, $input[ $name ] );
			} elseif ( $current && array_key_exists( $name, $current ) ) {
				$out[ $name ] = $current[ $name ];
			} else {
				$out[ $name ] = array_key_exists( 'default', $def ) ? $def['default'] : ( in_array( $def['type'] ?? 'string', array( 'tags', 'ids', 'json' ), true ) ? array() : ( 'int' === ( $def['type'] ?? '' ) ? 0 : ( 'float' === ( $def['type'] ?? '' ) ? null : ( 'bool' === ( $def['type'] ?? '' ) ? false : '' ) ) ) );
			}
		}
		$out['status']      = isset( $input['status'] ) && isset( $this->statuses[ $input['status'] ] ) ? (string) $input['status'] : ( $current['status'] ?? $this->default_status );
		$out['client_id']   = array_key_exists( 'client_id', $input ) ? absint( $input['client_id'] ) : (int) ( $current['client_id'] ?? 0 );
		$out['campaign_id'] = array_key_exists( 'campaign_id', $input ) ? absint( $input['campaign_id'] ) : (int) ( $current['campaign_id'] ?? 0 );
		if ( isset( $input['status'] ) && ! isset( $this->statuses[ $input['status'] ] ) ) {
			return new \WP_Error( 'bxc_status', 'Estado no válido.', array( 'status' => 400 ) );
		}
		foreach ( $this->fields as $name => $def ) {
			if ( ! empty( $def['required'] ) && ( '' === $out[ $name ] || array() === $out[ $name ] || null === $out[ $name ] ) ) {
				return new \WP_Error( 'bxc_required', sprintf( 'El campo "%s" es obligatorio.', $def['label'] ?? $name ), array( 'status' => 400, 'field' => $name ) );
			}
		}
		if ( $out['client_id'] && ! bxc_core_service( 'clients' )->exists( $out['client_id'] ) ) {
			return new \WP_Error( 'bxc_client', 'El cliente indicado no existe.', array( 'status' => 400 ) );
		}
		if ( $out['campaign_id'] && 'campaign' !== $this->event_prefix && 'bxc_campaign' !== get_post_type( $out['campaign_id'] ) ) {
			return new \WP_Error( 'bxc_campaign', 'La campaña indicada no existe.', array( 'status' => 400 ) );
		}
		if ( isset( $this->hooks['validate'] ) ) {
			$out = call_user_func( $this->hooks['validate'], $out, $current, $input );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ Persistencia */

	private function persist( int $id, array $d ): int|\WP_Error {
		$index = array();
		foreach ( $this->search_fields as $f ) {
			$v       = $d[ $f ] ?? '';
			$index[] = is_array( $v ) ? implode( ' ', array_filter( $v, 'is_scalar' ) ) : (string) $v;
		}
		$post = array(
			'post_type'    => $this->post_type,
			'post_status'  => 'publish',
			'post_title'   => (string) $d[ $this->title_field ],
			'post_excerpt' => mb_substr( implode( ' ', array_filter( $index ) ), 0, 5000 ),
		);
		if ( $id ) {
			$post['ID'] = $id;
		}
		$res = $id ? wp_update_post( wp_slash( $post ), true ) : wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$id   = (int) $res;
		$data = $d;
		unset( $data[ $this->title_field ], $data['status'], $data['client_id'], $data['campaign_id'] );
		update_post_meta( $id, '_bxc_status', $d['status'] );
		update_post_meta( $id, '_bxc_client_id', (int) $d['client_id'] );
		update_post_meta( $id, '_bxc_campaign_id', (int) $d['campaign_id'] );
		update_post_meta( $id, '_bxc_data', wp_slash( wp_json_encode( $data, JSON_UNESCAPED_UNICODE ) ) );
		clean_post_cache( $id );
		return $id;
	}

	/** Sincroniza las relaciones con cliente y campaña (una por tipo). */
	private function sync_links( int $id, array $d, ?array $old ): void {
		$rel = bxc_core_service( 'relations' );
		$map = array( 'client_id' => array( 'clients', 'client' ), 'campaign_id' => array( 'campaigns', 'campaign' ) );
		foreach ( $map as $field => [ $target, $type ] ) {
			$prev = (int) ( $old[ $field ] ?? 0 );
			$new  = (int) $d[ $field ];
			if ( $prev === $new ) {
				continue;
			}
			if ( $prev ) {
				$rid = $rel->find( $this->module, $id, $target, $prev, $type );
				if ( $rid ) {
					$rel->unrelate( $rid );
				}
			}
			if ( $new && ( 'clients' === $target || bxc_core()->modules()->is_active( 'campaigns' ) ) && $target !== $this->module ) {
				$rel->relate( $this->module, $id, $target, $new, $type );
			}
		}
	}

	public function create( array $input ): int|\WP_Error {
		$d = $this->sanitize( $input, null );
		if ( is_wp_error( $d ) ) {
			return $d;
		}
		$id = $this->persist( 0, $d );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$this->sync_links( $id, $d, null );
		if ( isset( $this->hooks['after_save'] ) ) {
			call_user_func( $this->hooks['after_save'], $id, $this->get( $id ), true );
		}
		bxc_core_service( 'audit' )->log( $this->module, 'created', sprintf( '%s %s: %s', $this->label, $this->g( 'creado' ), $d[ $this->title_field ] ), $this->post_type, $id );
		bxc_core_service( 'events' )->emit( $this->event_prefix . '.created', array( 'id' => $id, 'module' => $this->module ) );
		bxc_core_service( 'summary' )->invalidate( $this->module );
		return $id;
	}

	public function update( int $id, array $input ): int|\WP_Error {
		$current = $this->get( $id );
		if ( ! $current ) {
			return new \WP_Error( 'bxc_not_found', 'Registro no encontrado.', array( 'status' => 404 ) );
		}
		$d = $this->sanitize( $input, $current );
		if ( is_wp_error( $d ) ) {
			return $d;
		}
		$res = $this->persist( $id, $d );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$this->sync_links( $id, $d, $current );
		$changed = array();
		foreach ( $d as $k => $v ) {
			if ( ( $current[ $k ] ?? null ) != $v ) { // phpcs:ignore -- comparación laxa intencional.
				$changed[] = $k;
			}
		}
		if ( isset( $this->hooks['after_save'] ) ) {
			call_user_func( $this->hooks['after_save'], $id, $this->get( $id ), false, $current );
		}
		if ( $changed ) {
			$status_changed = in_array( 'status', $changed, true );
			bxc_core_service( 'audit' )->log(
				$this->module,
				$status_changed ? 'status_changed' : 'updated',
				$status_changed ? sprintf( 'Estado: %s → %s', $this->statuses[ $current['status'] ] ?? $current['status'], $this->statuses[ $d['status'] ] ) : sprintf( 'Modificado: %s', implode( ', ', array_slice( $changed, 0, 8 ) ) ),
				$this->post_type,
				$id,
				array( 'fields' => $changed )
			);
			bxc_core_service( 'events' )->emit( $this->event_prefix . '.updated', array( 'id' => $id, 'module' => $this->module, 'fields' => $changed, 'previous_status' => $current['status'] ) );
		}
		bxc_core_service( 'summary' )->invalidate( $this->module );
		return $id;
	}

	public function exists( int $id ): bool {
		return $id > 0 && get_post_type( $id ) === $this->post_type;
	}

	public function get( int $id ): ?array {
		$p = get_post( $id );
		return ( $p && $p->post_type === $this->post_type ) ? $this->format( $p ) : null;
	}

	/** @return array<string,mixed> */
	public function format( \WP_Post $p ): array {
		$data = json_decode( (string) get_post_meta( $p->ID, '_bxc_data', true ), true );
		$data = is_array( $data ) ? $data : array();
		$rec  = array( 'id' => $p->ID, $this->title_field => $p->post_title );
		foreach ( $this->fields as $name => $def ) {
			if ( $name === $this->title_field ) {
				continue;
			}
			$rec[ $name ] = $data[ $name ] ?? ( $def['default'] ?? ( in_array( $def['type'] ?? 'string', array( 'tags', 'ids', 'json' ), true ) ? array() : '' ) );
		}
		$rec['status']      = (string) ( get_post_meta( $p->ID, '_bxc_status', true ) ?: $this->default_status );
		$rec['client_id']   = (int) get_post_meta( $p->ID, '_bxc_client_id', true );
		$rec['campaign_id'] = (int) get_post_meta( $p->ID, '_bxc_campaign_id', true );
		$rec['created_at']  = mysql_to_rfc3339( $p->post_date_gmt );
		$rec['updated_at']  = mysql_to_rfc3339( $p->post_modified_gmt );
		$rec['author']      = (int) $p->post_author;
		$rec['public']      = (bool) get_post_meta( $p->ID, '_bxc_pub_hash', true );
		if ( isset( $this->hooks['format'] ) ) {
			$rec = call_user_func( $this->hooks['format'], $rec );
		}
		return $rec;
	}

	/**
	 * Eliminación definitiva (borra relaciones y token público).
	 * @param array<string,mixed> $opts p.ej. force=true para confirmar eliminación con dependencias.
	 */
	public function delete( int $id, array $opts = array() ): bool|\WP_Error {
		$rec = $this->get( $id );
		if ( ! $rec ) {
			return new \WP_Error( 'bxc_not_found', 'Registro no encontrado.', array( 'status' => 404 ) );
		}
		if ( isset( $this->hooks['before_delete'] ) ) {
			$chk = call_user_func( $this->hooks['before_delete'], $id, $rec, $opts );
			if ( is_wp_error( $chk ) ) {
				return $chk;
			}
		}
		bxc_core_service( 'relations' )->delete_for_record( $this->module, $id );
		wp_delete_post( $id, true );
		if ( isset( $this->hooks['after_delete'] ) ) {
			call_user_func( $this->hooks['after_delete'], $id, $rec );
		}
		bxc_core_service( 'audit' )->log( $this->module, 'deleted', sprintf( '%s %s: %s', $this->label, $this->g( 'eliminado' ), $rec[ $this->title_field ] ), $this->post_type, $id );
		bxc_core_service( 'events' )->emit( $this->event_prefix . '.deleted', array( 'id' => $id, 'module' => $this->module ) );
		bxc_core_service( 'summary' )->invalidate( $this->module );
		return true;
	}

	public function duplicate( int $id ): int|\WP_Error {
		$rec = $this->get( $id );
		if ( ! $rec ) {
			return new \WP_Error( 'bxc_not_found', 'Registro no encontrado.', array( 'status' => 404 ) );
		}
		$copy                       = $rec;
		$copy[ $this->title_field ] = mb_substr( $rec[ $this->title_field ] . ' (copia)', 0, 250 );
		unset( $copy['id'], $copy['public'] );
		if ( isset( $this->hooks['before_duplicate'] ) ) {
			$copy = call_user_func( $this->hooks['before_duplicate'], $copy, $rec );
		}
		$copy['status'] = $this->default_status;
		return $this->create( $copy );
	}

	/**
	 * @param array<string,mixed> $f search, status, client_id, campaign_id, include_archived, orderby, order, ids, meta[]
	 * @return array{0:array<int,array<string,mixed>>,1:int}
	 */
	public function query( array $f, int $limit, int $offset ): array {
		$orderby = in_array( $f['orderby'] ?? '', array( 'title', 'date', 'modified' ), true ) ? $f['orderby'] : 'date';
		$order   = strtolower( (string) ( $f['order'] ?? '' ) );
		$args    = array(
			'post_type'              => $this->post_type,
			'post_status'            => 'publish',
			'posts_per_page'         => $limit,
			'offset'                 => $offset,
			'orderby'                => $orderby,
			'order'                  => in_array( $order, array( 'asc', 'desc' ), true ) ? strtoupper( $order ) : ( 'title' === $orderby ? 'ASC' : 'DESC' ),
			'update_post_term_cache' => false,
		);
		if ( ! empty( $f['search'] ) ) {
			$args['s'] = (string) $f['search'];
		}
		if ( ! empty( $f['ids'] ) ) {
			$args['post__in'] = array_map( 'absint', (array) $f['ids'] );
		}
		$mq = array();
		if ( ! empty( $f['status'] ) && isset( $this->statuses[ $f['status'] ] ) ) {
			$mq[] = array( 'key' => '_bxc_status', 'value' => $f['status'] );
		} elseif ( empty( $f['include_archived'] ) && isset( $this->statuses[ $this->archived_status ] ) ) {
			$mq[] = array( 'key' => '_bxc_status', 'value' => $this->archived_status, 'compare' => '!=' );
		}
		foreach ( array( 'client_id', 'campaign_id' ) as $k ) {
			if ( ! empty( $f[ $k ] ) ) {
				$mq[] = array( 'key' => '_bxc_' . $k, 'value' => (int) $f[ $k ], 'type' => 'NUMERIC' );
			}
		}
		if ( ! empty( $f['tax'] ) ) {
			$tq = array( 'relation' => 'AND' );
			foreach ( (array) $f['tax'] as $tax => $terms ) {
				$tq[] = array( 'taxonomy' => sanitize_key( $tax ), 'terms' => array_map( 'absint', (array) $terms ), 'include_children' => false );
			}
			$args['tax_query'] = $tq; // phpcs:ignore
		}
		if ( ! empty( $f['owner'] ) ) {
			$args['author'] = absint( $f['owner'] );
		}
		foreach ( (array) ( $f['meta'] ?? array() ) as $clause ) {
			$mq[] = $clause;
		}
		if ( $mq ) {
			$args['meta_query'] = array_merge( array( 'relation' => 'AND' ), $mq ); // phpcs:ignore
		}
		$q = new \WP_Query( $args );
		return array( array_map( array( $this, 'format' ), $q->posts ), (int) $q->found_posts );
	}

	/** @return array<string,int> */
	public function counts(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT pm.meta_value s, COUNT(*) c FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_bxc_status' WHERE p.post_type = %s AND p.post_status = 'publish' GROUP BY pm.meta_value", $this->post_type ), ARRAY_A );
		$out  = array_fill_keys( array_keys( $this->statuses ), 0 );
		foreach ( (array) $rows as $r ) {
			$out[ $r['s'] ] = (int) $r['c'];
		}
		return $out;
	}

	public function count_since( string $gmt_date ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND post_date_gmt >= %s", $this->post_type, $gmt_date ) );
	}

	/** Resolver para relaciones/ficha de cliente. */
	public function resolve( array $ids, string $route_prefix ): array {
		$out = array();
		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( ! $ids ) {
			return $out;
		}
		$q = new \WP_Query( array( 'post_type' => $this->post_type, 'post__in' => $ids, 'posts_per_page' => count( $ids ), 'no_found_rows' => true ) );
		foreach ( $q->posts as $p ) {
			$out[ $p->ID ] = array( 'title' => $p->post_title, 'route' => $route_prefix . '/' . $p->ID, 'status' => get_post_meta( $p->ID, '_bxc_status', true ), 'available' => true );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ Enlaces públicos */

	/** Crea (o rota) el identificador público aleatorio. Devuelve el token. */
	public function enable_public( int $id ): string|\WP_Error {
		if ( ! $this->exists( $id ) ) {
			return new \WP_Error( 'bxc_not_found', 'Registro no encontrado.', array( 'status' => 404 ) );
		}
		$token = Crypto::token( 24 );
		update_post_meta( $id, '_bxc_pub_hash', Crypto::hash_token( $token ) );
		update_post_meta( $id, '_bxc_pub_token', Crypto::encrypt( $token ) );
		bxc_core_service( 'audit' )->log( $this->module, 'public_enabled', 'Enlace público generado.', $this->post_type, $id );
		return $token;
	}

	public function revoke_public( int $id ): void {
		delete_post_meta( $id, '_bxc_pub_hash' );
		delete_post_meta( $id, '_bxc_pub_token' );
		bxc_core_service( 'audit' )->log( $this->module, 'public_revoked', 'Enlace público revocado.', $this->post_type, $id );
	}

	public function public_token( int $id ): ?string {
		$enc = (string) get_post_meta( $id, '_bxc_pub_token', true );
		return '' === $enc ? null : Crypto::decrypt( $enc );
	}

	public function find_by_token( string $token ): ?int {
		if ( ! preg_match( '/^[A-Za-z0-9_-]{20,64}$/', $token ) ) {
			return null;
		}
		$ids = get_posts(
			array(
				'post_type'      => $this->post_type,
				'post_status'    => 'publish',
				'meta_key'       => '_bxc_pub_hash', // phpcs:ignore
				'meta_value'     => Crypto::hash_token( $token ), // phpcs:ignore
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
			)
		);
		return $ids ? (int) $ids[0] : null;
	}

	/** @return array{0:array<int,array<string,mixed>>,1:int} */
	public function history( int $id, int $limit, int $offset ): array {
		return bxc_core_service( 'audit' )->query( array( 'object_type' => $this->post_type, 'object_id' => (string) $id ), $limit, $offset );
	}
}
