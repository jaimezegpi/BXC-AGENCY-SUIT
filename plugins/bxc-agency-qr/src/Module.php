<?php
namespace BXC\Qr;

use BXC\Core\Modules\ModuleRegistry;
use BXC\Core\Records\RecordsController;
use BXC\Core\Records\RecordType;
use BXC\Core\Url\UrlEngine;

defined( 'ABSPATH' ) || exit;

/**
 * BXC-AGENCY-QR: códigos QR administrados como registros (CPT bxc_qr).
 */
final class Module {
	public const ID      = 'qr';
	public const FORMATS = array( 'svg' => 'SVG', 'png' => 'PNG', 'both' => 'SVG y PNG' );
	public const VSTATES = array( 'valid' => 'Validado', 'warning' => 'Con advertencias', 'invalid' => 'No legible' );
	private static ?RecordType $type = null;

	public static function type(): RecordType {
		if ( null === self::$type ) {
			self::$type = new RecordType(
				array(
					'module'          => self::ID,
					'post_type'       => 'bxc_qr',
					'label'           => 'Código QR',
					'event_prefix'    => 'qr',
					'title_field'     => 'name',
					'statuses'        => array( 'active' => 'Activo', 'archived' => 'Archivado' ),
					'default_status'  => 'active',
					'archived_status' => 'archived',
					'search_fields'   => array( 'destination', 'final_url', 'tags', 'notes' ),
					'fields'          => array(
						'name'             => array( 'type' => 'string', 'required' => true, 'label' => 'Nombre', 'max' => 200 ),
						'content_type'     => array( 'type' => 'string', 'default' => 'url' ),
						'destination'      => array( 'type' => 'string', 'max' => 2000, 'sanitize' => static fn( $v ) => mb_substr( trim( wp_strip_all_tags( (string) $v ) ), 0, 2000 ) ),
						'utm'              => array( 'type' => 'json', 'sanitize' => array( UrlEngine::class, 'sanitize_utm' ) ),
						'custom_params'    => array( 'type' => 'json', 'sanitize' => array( UrlEngine::class, 'sanitize_custom' ) ),
						'inherit_campaign' => array( 'type' => 'bool', 'default' => true ),
						'url_id'           => array( 'type' => 'int' ),
						'payload'          => array( 'type' => 'json', 'sanitize' => array( Payload::class, 'sanitize' ) ),
						'data'             => array( 'type' => 'text', 'max' => 3000 ),
						'final_url'        => array( 'type' => 'string', 'max' => 4000 ),
						'warnings'         => array( 'type' => 'json' ),
						'style'            => array( 'type' => 'json', 'sanitize' => array( Renderer::class, 'normalize_style' ) ),
						'size'             => array( 'type' => 'int', 'default' => 1024 ),
						'ecc'              => array( 'type' => 'string', 'default' => 'M' ),
						'export_format'    => array( 'type' => 'string', 'default' => 'both' ),
						'validation'       => array( 'type' => 'json' ),
						'tags'             => array( 'type' => 'tags' ),
						'notes'            => array( 'type' => 'text', 'max' => 5000 ),
					),
					'hooks'           => array(
						'validate'   => array( self::class, 'validate' ),
						'after_save' => array( self::class, 'after_save' ),
						'format'     => array( self::class, 'format' ),
					),
				)
			);
		}
		return self::$type;
	}

	public static function boot(): void {
		add_action( 'init', array( self::type(), 'register_post_type' ) );
		add_action( 'bxc_core_register_modules', array( self::class, 'register' ) );
		add_action( 'bxc_core_rest_init', array( self::class, 'rest' ) );
		add_filter( 'bxc_records_query_' . self::ID, array( self::class, 'list_filters' ), 10, 2 );
		// Si se elimina la URL marcada de origen, el QR conserva su último contenido y queda desvinculado.
		add_action( 'bxc_event_url_deleted', array( self::class, 'on_url_deleted' ) );
		// Si cambia la URL marcada de origen, los QR vinculados se regeneran y revalidan.
		add_action( 'bxc_event_url_updated', array( self::class, 'on_url_updated' ) );
	}

	public static function register( ModuleRegistry $r ): void {
		$r->register(
			array(
				'id'            => self::ID,
				'name'          => 'Códigos QR',
				'version'       => BXC_QR_VERSION,
				'requires_core' => BXC_QR_REQUIRES_CORE,
				'description'   => 'Generador de códigos QR con estilos, logotipo, validación automática, vista previa pública y exportación SVG, PNG y ZIP.',
				'icon'          => 'qr',
				'route'         => 'qr',
				'group'         => 'marketing',
				'order'         => 20,
				'capabilities'  => array(
					'bxc_qr_view'   => 'Ver y descargar códigos QR',
					'bxc_qr_edit'   => 'Crear, editar y publicar códigos QR',
					'bxc_qr_delete' => 'Eliminar códigos QR',
				),
				'services'      => array(
					'renderer' => array( 'factory' => static fn() => new Renderer() ),
					'service'  => array( 'factory' => static fn() => new Service( self::type() ) ),
				),
				'summary'       => array( self::class, 'summary' ),
				'resolver'      => static fn( array $ids ) => self::type()->resolve( $ids, 'qr' ),
				'public'        => array( PublicView::class, 'render' ),
				'assets'        => array( 'script' => BXC_QR_URL . 'assets/qr.js', 'style' => BXC_QR_URL . 'assets/qr.css' ),
			)
		);
	}

	public static function rest(): void {
		( new RecordsController( self::type(), 'qr', array( 'read' => 'bxc_qr_view', 'edit' => 'bxc_qr_edit', 'delete' => 'bxc_qr_delete' ), 'qr' ) )->register();
		( new Rest() )->register();
	}

	public static function list_filters( array $f, \WP_REST_Request $r ): array {
		$meta = array();
		$v    = sanitize_key( (string) $r->get_param( 'validation' ) );
		if ( isset( self::VSTATES[ $v ] ) ) {
			$meta[] = array( 'key' => '_bxc_qr_valid', 'value' => $v );
		}
		$ct = sanitize_key( (string) $r->get_param( 'content_type' ) );
		if ( isset( Payload::TYPES[ $ct ] ) ) {
			$meta[] = array( 'key' => '_bxc_qr_type', 'value' => $ct );
		}
		if ( $meta ) {
			$f['meta'] = $meta;
		}
		return $f;
	}

	public static function format( array $rec ): array {
		$rec['content_label'] = Payload::TYPES[ $rec['content_type'] ] ?? $rec['content_type'];
		$rec['style']         = Renderer::normalize_style( $rec['style'] );
		return $rec;
	}

	/** Resuelve el logotipo (recurso de ASSETS o archivo propio) y devuelve el estilo con logo_media_id verificado. */
	public static function resolve_logo( array $style ): array|\WP_Error {
		if ( $style['logo_asset_id'] ) {
			if ( ! bxc_core()->modules()->is_active( 'assets' ) ) {
				return new \WP_Error( 'bxc_qr_logo', 'BXC ASSETS no está activo: no se puede usar un recurso de la biblioteca como logotipo.', array( 'status' => 400, 'field' => 'style' ) );
			}
			$a = bxc_core_service( 'assets.service' )->get( $style['logo_asset_id'] );
			if ( ! $a ) {
				return new \WP_Error( 'bxc_qr_logo', 'El recurso del logotipo no existe.', array( 'status' => 400, 'field' => 'style' ) );
			}
			$style['logo_media_id'] = (int) $a['media_id'];
		} elseif ( $style['logo_media_id'] ) {
			$m = bxc_core_service( 'media' )->get( $style['logo_media_id'] );
			if ( ! $m || self::ID !== $m['module'] ) {
				return new \WP_Error( 'bxc_qr_logo', 'El archivo del logotipo no es válido.', array( 'status' => 400, 'field' => 'style' ) );
			}
		}
		if ( $style['logo_media_id'] && ! Renderer::logo_file( $style ) ) {
			return new \WP_Error( 'bxc_qr_logo', 'El logotipo debe ser una imagen PNG, JPG, WebP o GIF (los SVG no se incrustan en el PNG).', array( 'status' => 400, 'field' => 'style' ) );
		}
		return $style;
	}

	/**
	 * Calcula el contenido a codificar desde el tipo y los campos del registro.
	 * @return array{data:string,final_url:string,warnings:array}|\WP_Error
	 */
	public static function compute( array $d ): array|\WP_Error {
		$type = (string) $d['content_type'];
		if ( 'url' === $type ) {
			$res = bxc_core_service( 'utm' )->compose( (string) $d['destination'], (array) $d['utm'], (array) $d['custom_params'], (int) $d['campaign_id'], (bool) $d['inherit_campaign'] );
			if ( is_wp_error( $res ) ) {
				$res->add_data( array( 'status' => 400, 'field' => 'destination' ) );
				return $res;
			}
			return array( 'data' => $res['url'], 'final_url' => $res['url'], 'warnings' => $res['warnings'] );
		}
		if ( 'url_record' === $type ) {
			if ( ! bxc_core()->modules()->is_active( 'url' ) ) {
				return new \WP_Error( 'bxc_qr_url_module', 'BXC URL no está activo: elija «URL de destino».', array( 'status' => 400, 'field' => 'url_id' ) );
			}
			$u = bxc_core_service( 'url.service' )->get( (int) $d['url_id'] );
			if ( ! $u ) {
				return new \WP_Error( 'bxc_qr_url_missing', 'Seleccione una URL marcada existente.', array( 'status' => 400, 'field' => 'url_id' ) );
			}
			return array( 'data' => (string) $u['final_url'], 'final_url' => (string) $u['final_url'], 'warnings' => (array) $u['warnings'] );
		}
		$data = Payload::build( $type, Payload::sanitize( $d['payload'] ) );
		return is_wp_error( $data ) ? $data : array( 'data' => $data, 'final_url' => '', 'warnings' => array() );
	}

	public static function validate( array $d, ?array $current, array $input = array() ): array|\WP_Error {
		if ( ! isset( Payload::TYPES[ $d['content_type'] ] ) ) {
			return new \WP_Error( 'bxc_invalid', 'Tipo de contenido no válido.', array( 'status' => 400, 'field' => 'content_type' ) );
		}
		$d['ecc']           = in_array( $d['ecc'], Renderer::ECC, true ) ? $d['ecc'] : 'M';
		$d['size']          = max( Renderer::MIN_SIZE, min( Renderer::MAX_SIZE, (int) $d['size'] ?: 1024 ) );
		$d['export_format'] = isset( self::FORMATS[ $d['export_format'] ] ) ? $d['export_format'] : 'both';
		$d['payload']       = Payload::sanitize( $d['payload'] );
		$style              = self::resolve_logo( Renderer::normalize_style( $d['style'] ) );
		if ( is_wp_error( $style ) ) {
			return $style;
		}
		$d['style'] = $style;
		if ( 'url_record' !== $d['content_type'] ) {
			$d['url_id'] = 0;
		}
		$c = self::compute( $d );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$d = array_merge( $d, $c );
		if ( $style['logo_media_id'] && 'H' !== $d['ecc'] ) {
			$d['ecc']        = 'H';
			$d['warnings'][] = 'Con logotipo se usa corrección de errores H (máxima) para garantizar la lectura.';
		}
		// Validación automática en cada guardado (incluye decodificación real del PNG generado).
		$d['validation'] = bxc_core_service( 'qr.renderer' )->validate( $d['data'], $d['ecc'], $style );
		if ( 0 === $d['validation']['version'] ) {
			return new \WP_Error( 'bxc_qr_encode', $d['validation']['messages'][0] ?? 'No se pudo generar el QR.', array( 'status' => 400, 'field' => 'data' ) );
		}
		return $d;
	}

	public static function after_save( int $id, array $rec, bool $new, ?array $prev = null ): void {
		update_post_meta( $id, '_bxc_qr_valid', $rec['validation']['state'] ?? 'invalid' );
		update_post_meta( $id, '_bxc_qr_type', $rec['content_type'] );
		$rel = bxc_core_service( 'relations' );
		// Relación con la URL marcada utilizada (si corresponde).
		global $wpdb;
		$t    = $wpdb->prefix . 'bxc_relations';
		$olds = $wpdb->get_results( $wpdb->prepare( "SELECT id, target_id FROM $t WHERE source_module = %s AND source_id = %d AND target_module = 'url' AND relation_type = 'uses'", self::ID, $id ), ARRAY_A ); // phpcs:ignore
		foreach ( (array) $olds as $o ) {
			if ( (int) $o['target_id'] !== (int) $rec['url_id'] ) {
				$rel->unrelate( (int) $o['id'] );
			}
		}
		if ( $rec['url_id'] && ! $rel->find( self::ID, $id, 'url', (int) $rec['url_id'], 'uses' ) ) {
			$rel->relate( self::ID, $id, 'url', (int) $rec['url_id'], 'uses' );
		}
		if ( bxc_core()->modules()->is_active( 'assets' ) ) {
			bxc_core_service( 'assets.service' )->sync_usage( self::ID, $id, array( (int) $rec['style']['logo_asset_id'] ) );
		}
		if ( $prev && $prev['data'] !== $rec['data'] ) {
			bxc_core_service( 'audit' )->log( self::ID, 'content_changed', 'Contenido del QR modificado.', 'bxc_qr', $id, array( 'from' => mb_substr( (string) $prev['data'], 0, 200 ) ) );
		}
		if ( ! $prev || ( $prev['validation']['state'] ?? '' ) !== ( $rec['validation']['state'] ?? '' ) ) {
			bxc_core_service( 'events' )->emit( 'qr.validated', array( 'id' => $id, 'state' => $rec['validation']['state'] ?? '' ) );
		}
	}

	/** @return int[] QR que usan la URL marcada indicada. */
	private static function linked_to_url( int $url_id ): array {
		global $wpdb;
		$t = $wpdb->prefix . 'bxc_relations';
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT source_id FROM $t WHERE source_module = %s AND target_module = 'url' AND target_id = %d AND relation_type = 'uses'", self::ID, $url_id ) ) ); // phpcs:ignore
	}

	public static function on_url_updated( array $p ): void {
		$url_id = (int) ( $p['id'] ?? 0 );
		$fields = (array) ( $p['fields'] ?? array() );
		if ( ! $url_id || ( $fields && ! array_intersect( $fields, array( 'final_url', 'original_url', 'utm', 'custom_params', 'campaign_id', 'inherit_campaign' ) ) ) ) {
			return;
		}
		foreach ( self::linked_to_url( $url_id ) as $qid ) {
			$q = self::type()->get( $qid );
			if ( $q && 'url_record' === $q['content_type'] && (int) $q['url_id'] === $url_id ) {
				$before = $q['data'];
				$res    = self::type()->update( $qid, array( 'url_id' => $url_id ) );
				$after  = is_wp_error( $res ) ? $before : ( self::type()->get( $qid )['data'] ?? $before );
				if ( $after !== $before ) {
					bxc_core_service( 'notifications' )->notify(
						array(
							'module'   => self::ID,
							'user_ids' => array( (int) $q['author'] ),
							'level'    => 'warning',
							'title'    => 'El QR «' . $q['name'] . '» cambió de contenido',
							'message'  => 'Su URL marcada de origen fue modificada. Revise que los códigos ya impresos sigan siendo correctos.',
							'link'     => \BXC\Core\Frontend\Router::url( 'qr/' . $qid ),
						)
					);
				}
			}
		}
	}

	public static function on_url_deleted( array $p ): void {
		$url_id = (int) ( $p['id'] ?? 0 );
		if ( ! $url_id ) {
			return;
		}
		$ids = get_posts( array( 'post_type' => 'bxc_qr', 'post_status' => 'publish', 'fields' => 'ids', 'numberposts' => -1, 'meta_key' => '_bxc_qr_type', 'meta_value' => 'url_record' ) ); // phpcs:ignore
		foreach ( $ids as $qid ) {
			$q = self::type()->get( (int) $qid );
			if ( $q && (int) $q['url_id'] === $url_id ) {
				// Conserva el contenido codificado como URL directa: los códigos impresos siguen funcionando.
				self::type()->update( (int) $qid, array( 'content_type' => 'url', 'destination' => $q['final_url'], 'utm' => array(), 'custom_params' => array(), 'inherit_campaign' => false ) );
				bxc_core_service( 'audit' )->log( self::ID, 'url_unlinked', 'La URL marcada de origen fue eliminada; el QR conserva su destino como URL directa.', 'bxc_qr', (int) $qid );
			}
		}
	}

	public static function summary(): array {
		$c = self::type()->counts();
		global $wpdb;
		$bad = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type = 'bxc_qr' AND p.post_status = 'publish' AND m.meta_key = '_bxc_qr_valid' AND m.meta_value = 'invalid'" ); // phpcs:ignore
		return array(
			'count'   => $c['active'],
			'status'  => $bad ? 'warning' : 'ok',
			'message' => $bad ? sprintf( '%d QR no superan la validación', $bad ) : '',
			'metrics' => array( 'qr_codes' => $c['active'] + $c['archived'] ),
		);
	}
}
