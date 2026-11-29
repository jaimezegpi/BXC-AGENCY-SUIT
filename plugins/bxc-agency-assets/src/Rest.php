<?php
namespace BXC\Assets;

use BXC\Core\Security\Access;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoints propios de ASSETS: carga múltiple, uso, organización (carpetas/colecciones/categorías) y acciones masivas.
 */
final class Rest {
	private const NS = 'bxc/v1';

	public function register(): void {
		$id = array( 'id' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ) );
		register_rest_route( self::NS, '/assets/upload', array( 'methods' => 'POST', 'callback' => array( $this, 'upload' ), 'permission_callback' => Access::rest( 'bxc_assets_edit' ) ) );
		register_rest_route( self::NS, '/assets/items/(?P<id>\d+)/usage', array( 'methods' => 'GET', 'callback' => array( $this, 'usage' ), 'permission_callback' => Access::rest( 'bxc_assets_view' ), 'args' => $id ) );
		register_rest_route( self::NS, '/assets/items/(?P<id>\d+)/use', array( 'methods' => 'POST', 'callback' => array( $this, 'use' ), 'permission_callback' => Access::rest( 'bxc_assets_view' ), 'args' => $id ) );
		register_rest_route( self::NS, '/assets/bulk', array( 'methods' => 'POST', 'callback' => array( $this, 'bulk' ), 'permission_callback' => Access::rest( 'bxc_assets_edit' ) ) );
		register_rest_route( self::NS, '/assets/stats', array( 'methods' => 'GET', 'callback' => array( $this, 'stats' ), 'permission_callback' => Access::rest( 'bxc_assets_view' ) ) );
		$tax = '(?P<tax>folders|collections|categories)';
		register_rest_route( self::NS, '/assets/' . $tax, array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'terms' ), 'permission_callback' => Access::rest( 'bxc_assets_view' ) ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'create_term' ), 'permission_callback' => Access::rest( 'bxc_assets_edit' ) ),
		) );
		register_rest_route( self::NS, '/assets/' . $tax . '/(?P<id>\d+)', array(
			array( 'methods' => 'PUT', 'callback' => array( $this, 'update_term' ), 'permission_callback' => Access::rest( 'bxc_assets_edit' ), 'args' => $id ),
			array( 'methods' => 'DELETE', 'callback' => array( $this, 'delete_term' ), 'permission_callback' => Access::rest( 'bxc_assets_edit' ), 'args' => $id ),
		) );
	}

	/** Carga múltiple (campo files[]). Devuelve recursos creados y errores por archivo. */
	public function upload( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$files = $r->get_file_params()['files'] ?? $r->get_file_params()['file'] ?? null;
		if ( ! $files ) {
			return new \WP_Error( 'bxc_no_files', 'No se recibieron archivos.', array( 'status' => 400 ) );
		}
		$list = array();
		if ( is_array( $files['name'] ) ) {
			foreach ( $files['name'] as $i => $n ) {
				$list[] = array( 'name' => $n, 'tmp_name' => $files['tmp_name'][ $i ], 'error' => $files['error'][ $i ], 'size' => $files['size'][ $i ] );
			}
		} else {
			$list[] = $files;
		}
		if ( count( $list ) > 50 ) {
			return new \WP_Error( 'bxc_too_many', 'Máximo 50 archivos por carga.', array( 'status' => 400 ) );
		}
		$meta = array(
			'folder_id'      => absint( $r->get_param( 'folder_id' ) ),
			'client_id'      => absint( $r->get_param( 'client_id' ) ),
			'campaign_id'    => absint( $r->get_param( 'campaign_id' ) ),
			'collection_ids' => array_filter( array( absint( $r->get_param( 'collection_id' ) ) ) ),
			'category_id'    => absint( $r->get_param( 'category_id' ) ),
		);
		if ( null !== $r->get_param( 'shared' ) && '' !== $r->get_param( 'shared' ) ) {
			$meta['shared'] = rest_sanitize_boolean( $r->get_param( 'shared' ) );
		}
		$svc     = bxc_core_service( 'assets.service' );
		$created = array();
		$errors  = array();
		$max     = wp_max_upload_size();
		foreach ( $list as $f ) {
			$name = sanitize_file_name( (string) $f['name'] );
			if ( UPLOAD_ERR_OK !== (int) $f['error'] ) {
				$errors[] = array( 'file' => $name, 'message' => UPLOAD_ERR_INI_SIZE === (int) $f['error'] || UPLOAD_ERR_FORM_SIZE === (int) $f['error'] ? 'Supera el tamaño máximo permitido.' : 'Error en la transferencia del archivo.' );
				continue;
			}
			if ( (int) $f['size'] > $max ) {
				$errors[] = array( 'file' => $name, 'message' => 'Supera el tamaño máximo permitido (' . size_format( $max ) . ').' );
				continue;
			}
			if ( ! is_uploaded_file( $f['tmp_name'] ) && ! apply_filters( 'bxc_assets_allow_local_upload', false, $f ) ) {
				$errors[] = array( 'file' => $name, 'message' => 'Archivo no válido.' );
				continue;
			}
			$id = $svc->import_file( $f['tmp_name'], $name, $meta, true );
			if ( is_wp_error( $id ) ) {
				$errors[] = array( 'file' => $name, 'message' => $id->get_error_message() );
			} else {
				$created[] = Module::type()->get( $id );
			}
		}
		return new \WP_REST_Response( array( 'created' => $created, 'errors' => $errors ), $created ? 201 : 400 );
	}

	public function usage( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		if ( ! Module::type()->exists( (int) $r['id'] ) ) {
			return new \WP_Error( 'bxc_not_found', 'Recurso no encontrado.', array( 'status' => 404 ) );
		}
		$usage = bxc_core_service( 'assets.service' )->usage( (int) $r['id'] );
		$rec   = Module::type()->get( (int) $r['id'] );
		return new \WP_REST_Response(
			array(
				'usage'      => $usage,
				'references' => array_map(
					static fn( $id ) => array( 'id' => $id, 'name' => get_the_title( $id ), 'route' => 'assets/' . $id ),
					Module::references( (int) $rec['media_id'], (int) $r['id'] )
				),
			)
		);
	}

	/** Registro de uso desde otro módulo (el usuario debe poder ver ese módulo). */
	public function use( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$module = sanitize_key( (string) $r->get_param( 'module' ) );
		$m      = bxc_core()->modules()->get( $module );
		if ( ! $m || ! bxc_core()->modules()->is_active( $module ) || ! current_user_can( $m->access_cap ) ) {
			return new \WP_Error( 'bxc_forbidden', 'Módulo no disponible.', array( 'status' => 403 ) );
		}
		$rid = bxc_core_service( 'assets.service' )->use( (int) $r['id'], $module, absint( $r->get_param( 'record_id' ) ) );
		return is_wp_error( $rid ) ? $rid : new \WP_REST_Response( array( 'relation_id' => $rid ), 201 );
	}

	/** Acciones masivas: move, archive, restore, collect (añadir a colección), uncollect. */
	public function bulk( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$ids    = array_slice( array_filter( array_map( 'absint', (array) $r->get_param( 'ids' ) ) ), 0, 200 );
		$action = sanitize_key( (string) $r->get_param( 'action' ) );
		if ( ! $ids || ! in_array( $action, array( 'move', 'archive', 'restore', 'collect', 'uncollect' ), true ) ) {
			return new \WP_Error( 'bxc_bulk', 'Acción o selección no válida.', array( 'status' => 400 ) );
		}
		$type = Module::type();
		$done = 0;
		$errs = array();
		foreach ( $ids as $id ) {
			$rec = $type->get( $id );
			if ( ! $rec ) {
				continue;
			}
			$patch = match ( $action ) {
				'move'      => array( 'folder_id' => absint( $r->get_param( 'folder_id' ) ) ),
				'archive'   => array( 'status' => 'archived' ),
				'restore'   => array( 'status' => 'active' ),
				'collect'   => array( 'collection_ids' => array_merge( $rec['collection_ids'], array( absint( $r->get_param( 'collection_id' ) ) ) ) ),
				'uncollect' => array( 'collection_ids' => array_diff( $rec['collection_ids'], array( absint( $r->get_param( 'collection_id' ) ) ) ) ),
			};
			$res = $type->update( $id, $patch );
			if ( is_wp_error( $res ) ) {
				$errs[] = array( 'id' => $id, 'message' => $res->get_error_message() );
			} else {
				++$done;
			}
		}
		return new \WP_REST_Response( array( 'updated' => $done, 'errors' => $errs ) );
	}

	public function stats(): \WP_REST_Response {
		global $wpdb;
		$rows  = $wpdb->get_results( "SELECT k.meta_value kind, COUNT(*) c FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} k ON k.post_id = p.ID AND k.meta_key = '_bxc_asset_kind' JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_bxc_status' AND s.meta_value = 'active' WHERE p.post_type = 'bxc_asset' AND p.post_status = 'publish' GROUP BY k.meta_value", ARRAY_A ); // phpcs:ignore
		$kinds = array();
		foreach ( Module::KINDS as $k => $label ) {
			$kinds[] = array( 'kind' => $k, 'label' => $label, 'count' => 0 );
		}
		foreach ( (array) $rows as $row ) {
			foreach ( $kinds as &$k ) {
				if ( $k['kind'] === $row['kind'] ) {
					$k['count'] = (int) $row['c'];
				}
			}
			unset( $k );
		}
		$counts = Module::type()->counts();
		$bytes  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(size),0) FROM {$wpdb->prefix}bxc_media WHERE module = %s", Module::ID ) ); // phpcs:ignore
		return new \WP_REST_Response( array( 'kinds' => $kinds, 'active' => $counts['active'], 'archived' => $counts['archived'], 'bytes' => $bytes, 'max_upload' => wp_max_upload_size(), 'allowed_ext' => bxc_core_service( 'media' )->allowed_ext() ) );
	}

	/* ---------------------------------------------------------------- Organización */

	private function tax( \WP_REST_Request $r ): string {
		return Module::TAX[ (string) $r['tax'] ];
	}

	/** Lista plana (con parent y conteo); el cliente arma el árbol de carpetas. */
	public function terms( \WP_REST_Request $r ): \WP_REST_Response {
		$terms = get_terms( array( 'taxonomy' => $this->tax( $r ), 'hide_empty' => false, 'orderby' => 'name', 'number' => 1000 ) );
		$out   = array();
		foreach ( is_wp_error( $terms ) ? array() : $terms as $t ) {
			$out[] = array( 'id' => (int) $t->term_id, 'name' => $t->name, 'parent' => (int) $t->parent, 'count' => (int) $t->count, 'description' => $t->description );
		}
		return new \WP_REST_Response( $out );
	}

	public function create_term( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$tax    = $this->tax( $r );
		$name   = sanitize_text_field( (string) $r->get_param( 'name' ) );
		$parent = 'bxc_asset_folder' === $tax ? absint( $r->get_param( 'parent' ) ) : 0;
		if ( '' === $name ) {
			return new \WP_Error( 'bxc_required', 'Indique un nombre.', array( 'status' => 400 ) );
		}
		if ( $parent && ! term_exists( $parent, $tax ) ) {
			return new \WP_Error( 'bxc_parent', 'La carpeta superior no existe.', array( 'status' => 400 ) );
		}
		$res = wp_insert_term( mb_substr( $name, 0, 100 ), $tax, array( 'parent' => $parent, 'description' => sanitize_textarea_field( (string) $r->get_param( 'description' ) ), 'slug' => sanitize_title( $name ) . '-' . strtolower( wp_generate_password( 5, false ) ) ) );
		if ( is_wp_error( $res ) ) {
			return new \WP_Error( 'bxc_term', 'term_exists' === $res->get_error_code() ? 'Ya existe un elemento con ese nombre en esta ubicación.' : $res->get_error_message(), array( 'status' => 400 ) );
		}
		bxc_core_service( 'audit' )->log( Module::ID, 'term_created', sprintf( 'Creado (%s): %s', $r['tax'], $name ), $tax, $res['term_id'] );
		return new \WP_REST_Response( array( 'id' => (int) $res['term_id'], 'name' => $name, 'parent' => $parent, 'count' => 0 ), 201 );
	}

	public function update_term( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$tax  = $this->tax( $r );
		$id   = (int) $r['id'];
		$term = get_term( $id, $tax );
		if ( ! $term || is_wp_error( $term ) ) {
			return new \WP_Error( 'bxc_not_found', 'Elemento no encontrado.', array( 'status' => 404 ) );
		}
		$args = array();
		if ( null !== $r->get_param( 'name' ) ) {
			$args['name'] = mb_substr( sanitize_text_field( (string) $r->get_param( 'name' ) ), 0, 100 );
			if ( '' === $args['name'] ) {
				return new \WP_Error( 'bxc_required', 'Indique un nombre.', array( 'status' => 400 ) );
			}
		}
		if ( 'bxc_asset_folder' === $tax && null !== $r->get_param( 'parent' ) ) {
			$parent = absint( $r->get_param( 'parent' ) );
			// Evita ciclos: el nuevo padre no puede ser la propia carpeta ni una descendiente.
			if ( $parent === $id || in_array( $id, get_ancestors( $parent, $tax, 'taxonomy' ), true ) ) {
				return new \WP_Error( 'bxc_cycle', 'No puede mover una carpeta dentro de sí misma.', array( 'status' => 400 ) );
			}
			$args['parent'] = $parent;
		}
		$res = wp_update_term( $id, $tax, $args );
		if ( is_wp_error( $res ) ) {
			return new \WP_Error( 'bxc_term', $res->get_error_message(), array( 'status' => 400 ) );
		}
		$t = get_term( $id, $tax );
		return new \WP_REST_Response( array( 'id' => $id, 'name' => $t->name, 'parent' => (int) $t->parent, 'count' => (int) $t->count ) );
	}

	/** Eliminar carpeta: subcarpetas y recursos pasan a la carpeta superior. Nunca borra archivos. */
	public function delete_term( \WP_REST_Request $r ): \WP_REST_Response|\WP_Error {
		$tax  = $this->tax( $r );
		$id   = (int) $r['id'];
		$term = get_term( $id, $tax );
		if ( ! $term || is_wp_error( $term ) ) {
			return new \WP_Error( 'bxc_not_found', 'Elemento no encontrado.', array( 'status' => 404 ) );
		}
		$field  = array( 'bxc_asset_folder' => 'folder_id', 'bxc_asset_category' => 'category_id', 'bxc_asset_collection' => 'collection_ids' )[ $tax ];
		$parent = (int) $term->parent;
		$ids    = get_posts( array( 'post_type' => 'bxc_asset', 'numberposts' => -1, 'fields' => 'ids', 'tax_query' => array( array( 'taxonomy' => $tax, 'terms' => $id, 'include_children' => false ) ) ) ); // phpcs:ignore
		foreach ( $ids as $aid ) {
			$rec   = Module::type()->get( (int) $aid );
			$value = 'collection_ids' === $field ? array_values( array_diff( $rec['collection_ids'], array( $id ) ) ) : $parent;
			Module::type()->update( (int) $aid, array( $field => $value ) );
		}
		if ( 'bxc_asset_folder' === $tax ) {
			foreach ( get_terms( array( 'taxonomy' => $tax, 'parent' => $id, 'hide_empty' => false, 'fields' => 'ids' ) ) as $child ) {
				wp_update_term( (int) $child, $tax, array( 'parent' => $parent ) );
			}
		}
		wp_delete_term( $id, $tax );
		bxc_core_service( 'audit' )->log( Module::ID, 'term_deleted', sprintf( 'Eliminado (%s): %s', $r['tax'], $term->name ), $tax, $id, array( 'moved_assets' => count( $ids ) ) );
		return new \WP_REST_Response( array( 'deleted' => true, 'moved' => count( $ids ) ) );
	}
}
