<?php
namespace BXC\Assets;

use BXC\Core\Modules\ModuleRegistry;
use BXC\Core\Records\RecordsController;
use BXC\Core\Records\RecordType;

defined( 'ABSPATH' ) || exit;

/**
 * BXC-AGENCY-ASSETS: biblioteca central de recursos digitales.
 * Cada recurso es un registro (CPT bxc_asset) que referencia un archivo del Media Manager del Core.
 */
final class Module {
	public const ID       = 'assets';
	public const TAX      = array(
		'folders'     => 'bxc_asset_folder',
		'collections' => 'bxc_asset_collection',
		'categories'  => 'bxc_asset_category',
	);
	public const KINDS    = array(
		'image'    => 'Imagen',
		'photo'    => 'Fotografía',
		'logo'     => 'Logotipo',
		'pdf'      => 'Documento PDF',
		'office'   => 'Documento Office',
		'video'    => 'Video',
		'audio'    => 'Audio',
		'zip'      => 'Archivo ZIP',
		'graphic'  => 'Archivo gráfico',
		'template' => 'Plantilla',
		'download' => 'Recurso descargable',
		'other'    => 'Otro',
	);
	/** Tipos visuales (se pueden publicar y tienen miniatura). */
	public const VISUAL   = array( 'image', 'photo', 'logo', 'graphic' );
	private static ?RecordType $type = null;

	public static function type(): RecordType {
		if ( null === self::$type ) {
			self::$type = new RecordType(
				array(
					'module'          => self::ID,
					'post_type'       => 'bxc_asset',
					'label'           => 'Recurso',
					'event_prefix'    => 'asset',
					'title_field'     => 'name',
					'statuses'        => array( 'active' => 'Disponible', 'archived' => 'Archivado' ),
					'default_status'  => 'active',
					'archived_status' => 'archived',
					'search_fields'   => array( 'description', 'tags', 'ext', 'project', 'filename' ),
					'fields'          => array(
						'name'           => array( 'type' => 'string', 'required' => true, 'label' => 'Nombre', 'max' => 200 ),
						'description'    => array( 'type' => 'text', 'max' => 5000 ),
						'media_id'       => array( 'type' => 'int', 'min' => 0 ),
						'kind'           => array( 'type' => 'string', 'max' => 20 ),
						'filename'       => array( 'type' => 'string' ),
						'mime'           => array( 'type' => 'string' ),
						'ext'            => array( 'type' => 'string', 'max' => 10 ),
						'size'           => array( 'type' => 'int', 'min' => 0 ),
						'width'          => array( 'type' => 'int', 'min' => 0 ),
						'height'         => array( 'type' => 'int', 'min' => 0 ),
						'folder_id'      => array( 'type' => 'int', 'min' => 0 ),
						'collection_ids' => array( 'type' => 'ids' ),
						'category_id'    => array( 'type' => 'int', 'min' => 0 ),
						'tags'           => array( 'type' => 'tags' ),
						'project'        => array( 'type' => 'string', 'max' => 120 ),
						'owner_id'       => array( 'type' => 'int', 'min' => 0 ),
						'shared'         => array( 'type' => 'bool', 'default' => false ),
					),
					'hooks'           => array(
						'validate'         => array( self::class, 'validate' ),
						'after_save'       => array( self::class, 'after_save' ),
						'format'           => array( self::class, 'format' ),
						'before_delete'    => array( self::class, 'before_delete' ),
						'after_delete'     => array( self::class, 'after_delete' ),
					),
				)
			);
		}
		return self::$type;
	}

	public static function boot(): void {
		add_action( 'init', array( self::class, 'register_types' ) );
		add_action( 'bxc_core_register_modules', array( self::class, 'register' ) );
		add_action( 'bxc_core_rest_init', array( self::class, 'rest' ) );
		add_filter( 'bxc_records_query_' . self::ID, array( self::class, 'list_filters' ), 10, 2 );
	}

	public static function register_types(): void {
		self::type()->register_post_type();
		foreach ( self::TAX as $key => $tax ) {
			register_taxonomy(
				$tax,
				'bxc_asset',
				array(
					'public'       => false,
					'show_ui'      => false,
					'show_in_rest' => false,
					'hierarchical' => 'folders' === $key,
					'rewrite'      => false,
					'query_var'    => false,
				)
			);
		}
	}

	public static function register( ModuleRegistry $r ): void {
		$r->register(
			array(
				'id'            => self::ID,
				'name'          => 'Recursos',
				'version'       => BXC_ASSETS_VERSION,
				'requires_core' => BXC_ASSETS_REQUIRES_CORE,
				'description'   => 'Biblioteca central de imágenes, documentos y archivos compartidos por toda la suite.',
				'icon'          => 'image',
				'route'         => 'assets',
				'group'         => 'management',
				'order'         => 10,
				'capabilities'  => array(
					'bxc_assets_view'   => 'Ver recursos',
					'bxc_assets_edit'   => 'Subir y editar recursos',
					'bxc_assets_delete' => 'Eliminar recursos',
				),
				'services'      => array( 'service' => array( 'factory' => static fn() => new Service( self::type() ) ) ),
				'summary'       => array( self::class, 'summary' ),
				'resolver'      => static fn( array $ids ) => self::type()->resolve( $ids, 'assets' ),
				'assets'        => array( 'script' => BXC_ASSETS_URL . 'assets/assets.js', 'style' => BXC_ASSETS_URL . 'assets/assets.css' ),
			)
		);
	}

	public static function rest(): void {
		( new RecordsController( self::type(), 'assets', array( 'read' => 'bxc_assets_view', 'edit' => 'bxc_assets_edit', 'delete' => 'bxc_assets_delete' ), 'assets' ) )->register();
		( new Rest() )->register();
	}

	/** Filtros adicionales del listado: carpeta, colección, categoría, tipo, responsable. */
	public static function list_filters( array $f, \WP_REST_Request $r ): array {
		$tax = array();
		if ( $r->get_param( 'folder_id' ) ) {
			$tax[ self::TAX['folders'] ] = absint( $r->get_param( 'folder_id' ) );
		}
		if ( $r->get_param( 'collection_id' ) ) {
			$tax[ self::TAX['collections'] ] = absint( $r->get_param( 'collection_id' ) );
		}
		if ( $r->get_param( 'category_id' ) ) {
			$tax[ self::TAX['categories'] ] = absint( $r->get_param( 'category_id' ) );
		}
		if ( $tax ) {
			$f['tax'] = $tax;
		}
		$meta = array();
		$kind = sanitize_key( (string) $r->get_param( 'kind' ) );
		if ( 'visual' === $kind ) {
			$meta[] = array( 'key' => '_bxc_asset_kind', 'value' => self::VISUAL, 'compare' => 'IN' );
		} elseif ( isset( self::KINDS[ $kind ] ) ) {
			$meta[] = array( 'key' => '_bxc_asset_kind', 'value' => $kind );
		}
		if ( '0' === (string) $r->get_param( 'folder_id' ) && null !== $r->get_param( 'root' ) ) {
			$f['tax'] = array();
		}
		if ( $r->get_param( 'owner_id' ) ) {
			$meta[] = array( 'key' => '_bxc_asset_owner', 'value' => absint( $r->get_param( 'owner_id' ) ), 'type' => 'NUMERIC' );
		}
		if ( $meta ) {
			$f['meta'] = $meta;
		}
		return $f;
	}

	/** Tipo de recurso a partir de extensión y MIME. */
	public static function detect_kind( string $ext, string $mime ): string {
		$ext = strtolower( $ext );
		return match ( true ) {
			'pdf' === $ext => 'pdf',
			in_array( $ext, array( 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'csv', 'txt' ), true ) => 'office',
			in_array( $ext, array( 'zip' ), true ) => 'zip',
			in_array( $ext, array( 'svg', 'ai', 'eps', 'psd' ), true ) => 'graphic',
			str_starts_with( $mime, 'video/' ) || in_array( $ext, array( 'mp4', 'webm', 'mov' ), true ) => 'video',
			str_starts_with( $mime, 'audio/' ) || 'mp3' === $ext => 'audio',
			in_array( $ext, array( 'jpg', 'jpeg' ), true ) => 'photo',
			str_starts_with( $mime, 'image/' ) => 'image',
			in_array( $ext, array( 'html', 'htm', 'json' ), true ) => 'template',
			default => 'other',
		};
	}

	public static function validate( array $d, ?array $current, array $input = array() ): array|\WP_Error {
		$media = $d['media_id'] ? bxc_core_service( 'media' )->get( (int) $d['media_id'] ) : null;
		if ( ! $media ) {
			return new \WP_Error( 'bxc_asset_file', 'El recurso debe tener un archivo válido.', array( 'status' => 400 ) );
		}
		if ( $current && (int) $current['media_id'] !== (int) $d['media_id'] && 'assets' !== $media['module'] ) {
			return new \WP_Error( 'bxc_asset_file', 'El archivo no pertenece a la biblioteca.', array( 'status' => 400 ) );
		}
		// Metadatos técnicos: siempre desde el Media Manager (no editables).
		$d['mime']   = (string) $media['mime'];
		$d['size']   = (int) $media['size'];
		$d['width']  = (int) $media['width'];
		$d['height'] = (int) $media['height'];
		$d['ext']    = strtolower( (string) pathinfo( (string) ( $d['filename'] ?: $media['title'] ), PATHINFO_EXTENSION ) ) ?: ( $current['ext'] ?? '' );
		if ( ! $d['filename'] && $current ) {
			$d['filename'] = $current['filename'];
		}
		if ( ! isset( self::KINDS[ $d['kind'] ] ) ) {
			$d['kind'] = self::detect_kind( $d['ext'], $d['mime'] );
		}
		foreach ( array( 'folder_id' => 'folders', 'category_id' => 'categories' ) as $field => $key ) {
			if ( $d[ $field ] && ! term_exists( (int) $d[ $field ], self::TAX[ $key ] ) ) {
				return new \WP_Error( 'bxc_asset_term', 'La carpeta o categoría indicada no existe.', array( 'status' => 400 ) );
			}
		}
		$d['collection_ids'] = array_values( array_filter( $d['collection_ids'], static fn( $id ) => (bool) term_exists( (int) $id, self::TAX['collections'] ) ) );
		if ( $d['owner_id'] && ! user_can( (int) $d['owner_id'], 'bxc_access_suite' ) ) {
			return new \WP_Error( 'bxc_owner', 'El responsable debe tener acceso a la suite.', array( 'status' => 400 ) );
		}
		if ( ! $d['owner_id'] && ! $current ) {
			$d['owner_id'] = get_current_user_id();
		}
		// Publicación: solo formatos seguros. SVG/HTML nunca se exponen públicamente.
		if ( $d['shared'] && in_array( $d['ext'], array( 'svg', 'html', 'htm' ), true ) ) {
			return new \WP_Error( 'bxc_asset_shared', 'Este tipo de archivo no puede publicarse por seguridad (SVG/HTML).', array( 'status' => 400 ) );
		}
		return $d;
	}

	public static function after_save( int $id, array $rec, bool $new, ?array $prev = null ): void {
		wp_set_object_terms( $id, $rec['folder_id'] ? array( (int) $rec['folder_id'] ) : array(), self::TAX['folders'] );
		wp_set_object_terms( $id, array_map( 'intval', $rec['collection_ids'] ), self::TAX['collections'] );
		wp_set_object_terms( $id, $rec['category_id'] ? array( (int) $rec['category_id'] ) : array(), self::TAX['categories'] );
		update_post_meta( $id, '_bxc_asset_kind', $rec['kind'] );
		update_post_meta( $id, '_bxc_asset_media', (int) $rec['media_id'] );
		update_post_meta( $id, '_bxc_asset_owner', (int) $rec['owner_id'] );
		$media = bxc_core_service( 'media' );
		if ( ! $prev || (bool) $prev['shared'] !== (bool) $rec['shared'] ) {
			// Un archivo compartido por varias referencias es público si alguna lo comparte.
			$public = $rec['shared'] || self::media_shared_elsewhere( (int) $rec['media_id'], $id );
			$media->set_visibility( (int) $rec['media_id'], $public ? 'public' : 'private' );
		}
		if ( $prev && $prev['name'] !== $rec['name'] ) {
			$media->rename( (int) $rec['media_id'], $rec['name'] );
		}
		if ( $rec['owner_id'] && ( $new || ( $prev && (int) $prev['owner_id'] !== (int) $rec['owner_id'] ) ) && (int) $rec['owner_id'] !== get_current_user_id() ) {
			bxc_core_service( 'notifications' )->notify(
				array(
					'module'   => self::ID,
					'level'    => 'info',
					'title'    => 'Recurso asignado: ' . $rec['name'],
					'message'  => 'Se le asignó como responsable del recurso.',
					'link'     => '/' . \BXC\Core\Frontend\Router::base() . '/assets/' . $id,
					'user_ids' => array( (int) $rec['owner_id'] ),
				)
			);
		}
	}

	/** Referencias (otros registros de ASSETS) que apuntan al mismo archivo. @return int[] */
	public static function references( int $media_id, int $exclude = 0 ): array {
		$ids = get_posts( array( 'post_type' => 'bxc_asset', 'post_status' => 'publish', 'fields' => 'ids', 'numberposts' => 200, 'meta_key' => '_bxc_asset_media', 'meta_value' => $media_id ) ); // phpcs:ignore
		return array_values( array_diff( array_map( 'intval', $ids ), array( $exclude ) ) );
	}

	private static function media_shared_elsewhere( int $media_id, int $exclude ): bool {
		foreach ( self::references( $media_id, $exclude ) as $other ) {
			$o = self::type()->get( $other );
			if ( $o && $o['shared'] ) {
				return true;
			}
		}
		return false;
	}

	public static function format( array $rec ): array {
		$m                = $rec['media_id'] ? bxc_core_service( 'media' )->get( (int) $rec['media_id'] ) : null;
		$rec['url']       = $m ? $m['url'] : '';
		$rec['thumb_url'] = $m ? $m['thumb_url'] : '';
		$rec['download']  = $m ? $m['download'] : '';
		$rec['visual']    = in_array( $rec['kind'], self::VISUAL, true );
		$rec['kind_label'] = self::KINDS[ $rec['kind'] ] ?? $rec['kind'];
		$rec['available'] = (bool) $m;
		return $rec;
	}

	/** Bloquea la eliminación si hay dependencias activas, salvo confirmación explícita (force). */
	public static function before_delete( int $id, array $rec, array $opts = array() ): bool|\WP_Error {
		$usage = bxc_core_service( 'assets.service' )->usage( $id );
		if ( $usage && empty( $opts['force'] ) ) {
			return new \WP_Error(
				'bxc_asset_in_use',
				sprintf( 'El recurso se utiliza en %d registro(s). Confirme para eliminarlo de todas formas.', count( $usage ) ),
				array( 'status' => 409, 'usage' => $usage )
			);
		}
		if ( $usage ) {
			bxc_core_service( 'audit' )->log( self::ID, 'deleted_in_use', sprintf( 'Recurso eliminado con %d dependencia(s) confirmadas: %s', count( $usage ), $rec['name'] ), 'bxc_asset', $id, array( 'usage' => wp_list_pluck( $usage, 'module' ) ) );
		}
		return true;
	}

	/** El archivo físico se elimina solo si ninguna otra referencia lo usa. */
	public static function after_delete( int $id, array $rec ): void {
		if ( $rec['media_id'] && ! self::references( (int) $rec['media_id'], $id ) ) {
			bxc_core_service( 'media' )->delete( (int) $rec['media_id'] );
		}
	}

	public static function summary(): array {
		$c = self::type()->counts();
		return array(
			'count'   => $c['active'],
			'status'  => 'ok',
			'metrics' => array( 'assets' => $c['active'] ),
		);
	}
}
