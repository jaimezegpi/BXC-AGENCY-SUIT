<?php
namespace BXC\Assets;

use BXC\Core\Records\RecordType;

defined( 'ABSPATH' ) || exit;

/**
 * Servicio común de ASSETS para el resto de módulos (bxc_core_service( 'assets.service' )).
 * Relación de uso: {modulo}#{registro} --uses--> assets#{recurso}.
 */
final class Service {
	public const REL = 'uses';

	public function __construct( private RecordType $type ) {}

	/** Importa un archivo local como recurso. @param array<string,mixed> $meta name, folder_id, client_id, campaign_id, shared, tags, description, collection_ids, category_id */
	public function import_file( string $path, string $filename, array $meta = array(), bool $move = false ): int|\WP_Error {
		$ext    = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
		$shared = array_key_exists( 'shared', $meta ) ? (bool) $meta['shared'] : in_array( Module::detect_kind( $ext, '' ), array( 'photo' ), true ) || in_array( $ext, array( 'png', 'gif', 'webp' ), true );
		if ( in_array( $ext, array( 'svg', 'html', 'htm' ), true ) ) {
			$shared = false;
		}
		$mid = bxc_core_service( 'media' )->store_file(
			$path,
			array(
				'module'     => Module::ID,
				'client_id'  => absint( $meta['client_id'] ?? 0 ),
				'title'      => (string) ( $meta['name'] ?? $filename ),
				'filename'   => $filename,
				'visibility' => $shared ? 'public' : 'private',
			),
			$move
		);
		if ( is_wp_error( $mid ) ) {
			return $mid;
		}
		$name = trim( (string) ( $meta['name'] ?? '' ) ) ?: ( trim( preg_replace( '/[-_]+/', ' ', pathinfo( $filename, PATHINFO_FILENAME ) ) ) ?: $filename );
		$id   = $this->type->create( array_merge( $meta, array( 'name' => $name, 'media_id' => $mid, 'filename' => sanitize_file_name( $filename ), 'shared' => $shared ) ) );
		if ( is_wp_error( $id ) ) {
			bxc_core_service( 'media' )->delete( $mid );
		}
		return $id;
	}

	/** Importa contenido generado (p.ej. gráficos de REPORTS). */
	public function import_contents( string $contents, string $filename, array $meta = array() ): int|\WP_Error {
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$tmp = wp_tempnam( $filename );
		file_put_contents( $tmp, $contents ); // phpcs:ignore
		$id = $this->import_file( $tmp, $filename, $meta, true );
		if ( file_exists( $tmp ) ) {
			wp_delete_file( $tmp );
		}
		return $id;
	}

	/** Datos mínimos para usar un recurso desde otro módulo. */
	public function get( int $id ): ?array {
		$r = $this->type->get( $id );
		if ( ! $r ) {
			return null;
		}
		return array(
			'id'        => $r['id'],
			'name'      => $r['name'],
			'kind'      => $r['kind'],
			'mime'      => $r['mime'],
			'ext'       => $r['ext'],
			'width'     => $r['width'],
			'height'    => $r['height'],
			'size'      => $r['size'],
			'url'       => $r['url'],
			'thumb_url' => $r['thumb_url'] ?: ( $r['visual'] ? $r['url'] : '' ),
			'download'  => $r['download'],
			'public'    => (bool) $r['shared'],
			'media_id'  => (int) $r['media_id'],
			'status'    => $r['status'],
		);
	}

	/** Ruta local del archivo (para exportaciones ZIP de otros módulos). */
	public function path( int $id ): ?string {
		$r = $this->type->get( $id );
		return $r ? bxc_core_service( 'media' )->path( (int) $r['media_id'] ) : null;
	}

	/** Registra que {module}#{record} utiliza el recurso. */
	public function use( int $asset_id, string $module, int $record_id ): int|\WP_Error {
		if ( ! $this->type->exists( $asset_id ) ) {
			return new \WP_Error( 'bxc_not_found', 'Recurso no encontrado.', array( 'status' => 404 ) );
		}
		$rel = bxc_core_service( 'relations' );
		return $rel->find( $module, $record_id, Module::ID, $asset_id, self::REL ) ?: $rel->relate( $module, $record_id, Module::ID, $asset_id, self::REL );
	}

	public function release( int $asset_id, string $module, int $record_id ): void {
		$rel = bxc_core_service( 'relations' );
		$id  = $rel->find( $module, $record_id, Module::ID, $asset_id, self::REL );
		if ( $id ) {
			$rel->unrelate( $id );
		}
	}

	/** Sincroniza el conjunto exacto de recursos usados por un registro. @param int[] $asset_ids */
	public function sync_usage( string $module, int $record_id, array $asset_ids ): void {
		$want = array_values( array_unique( array_filter( array_map( 'absint', $asset_ids ) ) ) );
		$have = $this->used_by( $module, $record_id );
		foreach ( array_diff( $have, $want ) as $gone ) {
			$this->release( $gone, $module, $record_id );
		}
		foreach ( array_diff( $want, $have ) as $new ) {
			if ( $this->type->exists( $new ) ) {
				$this->use( $new, $module, $record_id );
			}
		}
	}

	/** @return int[] recursos usados por un registro. */
	public function used_by( string $module, int $record_id ): array {
		global $wpdb;
		$t = $wpdb->prefix . 'bxc_relations';
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT target_id FROM $t WHERE source_module = %s AND source_id = %d AND target_module = %s AND relation_type = %s", $module, $record_id, Module::ID, self::REL ) ) ); // phpcs:ignore
	}

	/** Dónde se utiliza un recurso. @return list<array{relation_id:int,module:string,module_name:string,record_id:int,title:string,route:string}> */
	public function usage( int $asset_id ): array {
		global $wpdb;
		$t    = $wpdb->prefix . 'bxc_relations';
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, source_module, source_id, created_at FROM $t WHERE target_module = %s AND target_id = %d AND relation_type = %s ORDER BY id DESC LIMIT 500", Module::ID, $asset_id, self::REL ), ARRAY_A ); // phpcs:ignore
		$reg  = bxc_core()->modules();
		$by   = array();
		foreach ( (array) $rows as $r ) {
			$by[ $r['source_module'] ][] = (int) $r['source_id'];
		}
		$titles = array();
		foreach ( $by as $mod => $ids ) {
			$m = $reg->get( $mod );
			if ( $m && $m->resolver ) {
				$titles[ $mod ] = (array) call_user_func( $m->resolver, $ids );
			}
		}
		$out = array();
		foreach ( (array) $rows as $r ) {
			$m   = $reg->get( $r['source_module'] );
			$res = $titles[ $r['source_module'] ][ (int) $r['source_id'] ] ?? null;
			$out[] = array(
				'relation_id' => (int) $r['id'],
				'module'      => $r['source_module'],
				'module_name' => $m ? $m->name : $r['source_module'],
				'record_id'   => (int) $r['source_id'],
				'title'       => $res['title'] ?? ( '#' . $r['source_id'] ),
				'route'       => $res['route'] ?? '',
				'available'   => (bool) $res,
				'created_at'  => $r['created_at'],
			);
		}
		return $out;
	}
}
