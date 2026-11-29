<?php
namespace BXC\Emms;

use BXC\Core\Modules\ModuleRegistry;
use BXC\Core\Records\RecordsController;
use BXC\Core\Records\RecordType;
use BXC\Core\Url\UrlEngine;

defined( 'ABSPATH' ) || exit;

/**
 * BXC-AGENCY-EMMS: emailings (CPT bxc_emailing). El diseño se guarda como JSON; el HTML final
 * se genera en cada guardado (post_content) y se valida automáticamente.
 */
final class Module {
	public const ID       = 'emms';
	public const VSTATES  = array( 'valid' => 'Validado', 'warning' => 'Con advertencias', 'invalid' => 'Con errores' );
	public const STATUSES = array( 'draft' => 'Borrador', 'review' => 'En revisión', 'approved' => 'Aprobado', 'scheduled' => 'Programado', 'sent' => 'Enviado', 'archived' => 'Archivado' );
	private static ?RecordType $type = null;

	public static function type(): RecordType {
		if ( null === self::$type ) {
			self::$type = new RecordType(
				array(
					'module'          => self::ID,
					'post_type'       => 'bxc_emailing',
					'label'           => 'Emailing',
					'event_prefix'    => 'emms',
					'title_field'     => 'name',
					'statuses'        => self::STATUSES,
					'default_status'  => 'draft',
					'archived_status' => 'archived',
					'search_fields'   => array( 'subject', 'general_url', 'tags' ),
					'fields'          => array(
						'name'             => array( 'type' => 'string', 'required' => true, 'label' => 'Nombre', 'max' => 200 ),
						'subject'          => array( 'type' => 'string', 'max' => 200 ),
						'preheader'        => array( 'type' => 'string', 'max' => 200 ),
						'general_url'      => array( 'type' => 'string', 'max' => 2000, 'sanitize' => static fn( $v ) => mb_substr( trim( wp_strip_all_tags( (string) $v ) ), 0, 2000 ) ),
						'utm'              => array( 'type' => 'json', 'sanitize' => array( UrlEngine::class, 'sanitize_utm' ) ),
						'custom_params'    => array( 'type' => 'json', 'sanitize' => array( UrlEngine::class, 'sanitize_custom' ) ),
						'inherit_campaign' => array( 'type' => 'bool', 'default' => true ),
						'final_url'        => array( 'type' => 'string', 'max' => 4000 ),
						'design'           => array( 'type' => 'json', 'sanitize' => array( Design::class, 'sanitize' ) ),
						'validation'       => array( 'type' => 'json' ),
						'send_date'        => array( 'type' => 'date' ),
						'tags'             => array( 'type' => 'tags' ),
						'notes'            => array( 'type' => 'text', 'max' => 5000 ),
					),
					'hooks'           => array(
						'validate'   => array( self::class, 'validate' ),
						'after_save' => array( self::class, 'after_save' ),
						'format'     => array( self::class, 'format' ),
						'before_delete' => array( self::class, 'before_delete' ),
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
	}

	public static function register( ModuleRegistry $r ): void {
		$r->register(
			array(
				'id'            => self::ID,
				'name'          => 'Emailings',
				'version'       => BXC_EMMS_VERSION,
				'requires_core' => BXC_EMMS_REQUIRES_CORE,
				'description'   => 'Editor visual de emailings con HTML compatible con Outlook, URL general con UTM, validación, vista pública y exportación ZIP.',
				'icon'          => 'mail',
				'route'         => 'emms',
				'group'         => 'marketing',
				'order'         => 10,
				'capabilities'  => array(
					'bxc_emms_view'   => 'Ver y exportar emailings',
					'bxc_emms_edit'   => 'Crear, editar y publicar emailings',
					'bxc_emms_delete' => 'Eliminar emailings',
				),
				'services'      => array( 'service' => array( 'factory' => static fn() => new Service( self::type() ) ) ),
				'summary'       => array( self::class, 'summary' ),
				'resolver'      => static fn( array $ids ) => self::type()->resolve( $ids, 'emms' ),
				'public'        => array( PublicView::class, 'render' ),
				'assets'        => array( 'script' => BXC_EMMS_URL . 'assets/emms.js', 'style' => BXC_EMMS_URL . 'assets/emms.css' ),
			)
		);
	}

	public static function rest(): void {
		( new RecordsController( self::type(), 'emms', array( 'read' => 'bxc_emms_view', 'edit' => 'bxc_emms_edit', 'delete' => 'bxc_emms_delete' ), 'emms' ) )->register();
		( new Rest() )->register();
	}

	public static function list_filters( array $f, \WP_REST_Request $r ): array {
		$v = sanitize_key( (string) $r->get_param( 'validation' ) );
		if ( isset( self::VSTATES[ $v ] ) ) {
			$f['meta'] = array( array( 'key' => '_bxc_emms_valid', 'value' => $v ) );
		}
		return $f;
	}

	public static function format( array $rec ): array {
		$rec['design']   = Design::sanitize( $rec['design'] ?: Design::defaults() );
		$thumb           = (int) get_post_meta( $rec['id'], '_bxc_emms_thumb', true );
		$rec['thumb_id'] = $thumb;
		return $rec;
	}

	/**
	 * Genera el HTML final (o de vista previa con marcadores de selección).
	 * @return array{html:string,final_url:string,url_warnings:array,warnings:array,images:array}|\WP_Error
	 */
	public static function build( array $d, bool $preview = false ): array|\WP_Error {
		$final = '';
		$uw    = array();
		if ( '' !== trim( (string) $d['general_url'] ) ) {
			$res = bxc_core_service( 'utm' )->compose( (string) $d['general_url'], (array) $d['utm'], (array) $d['custom_params'], (int) $d['campaign_id'], (bool) $d['inherit_campaign'] );
			if ( is_wp_error( $res ) ) {
				$res->add_data( array( 'status' => 400, 'field' => 'general_url' ) );
				return $res;
			}
			$final = $res['url'];
			$uw    = $res['warnings'];
		}
		$eng  = new Engine(
			array(
				'general'     => $final,
				'utm'         => (array) $d['utm'],
				'custom'      => (array) $d['custom_params'],
				'campaign_id' => (int) $d['campaign_id'],
				'inherit'     => (bool) $d['inherit_campaign'],
				'title'       => (string) ( $d['subject'] ?: $d['name'] ),
				'preheader'   => (string) $d['preheader'],
				'preview'     => $preview,
			)
		);
		$html = $eng->render( Design::sanitize( $d['design'] ) );
		return array( 'html' => $html, 'final_url' => $final, 'url_warnings' => $uw, 'warnings' => $eng->warnings(), 'images' => $eng->images() );
	}

	public static function validate( array $d, ?array $current, array $input = array() ): array|\WP_Error {
		$d['design'] = Design::sanitize( $d['design'] ?: Design::defaults() );
		$b           = self::build( $d );
		if ( is_wp_error( $b ) ) {
			return $b;
		}
		$d['final_url']  = $b['final_url'];
		$d['validation'] = Checker::check( $b['html'], $d['design'], $b['warnings'], array( 'subject' => $d['subject'], 'preheader' => $d['preheader'] ) );
		return $d;
	}

	public static function after_save( int $id, array $rec, bool $new, ?array $prev = null ): void {
		global $wpdb;
		$b = self::build( $rec );
		if ( ! is_wp_error( $b ) ) {
			// HTML generado en post_content (sin filtros de contenido: es código de email, no HTML del sitio).
			$wpdb->update( $wpdb->posts, array( 'post_content' => $b['html'] ), array( 'ID' => $id ) );
			clean_post_cache( $id );
		}
		update_post_meta( $id, '_bxc_emms_valid', $rec['validation']['state'] ?? 'invalid' );
		$assets = array();
		foreach ( Design::blocks( $rec['design'] ) as $bl ) {
			if ( 'image' === $bl['type'] && $bl['asset_id'] ) {
				$assets[] = (int) $bl['asset_id'];
			}
		}
		if ( bxc_core()->modules()->is_active( 'assets' ) ) {
			bxc_core_service( 'assets.service' )->sync_usage( self::ID, $id, $assets );
		}
		if ( $new || ! $prev || wp_json_encode( $prev['design'] ) !== wp_json_encode( $rec['design'] ) || ! get_post_meta( $id, '_bxc_emms_thumb', true ) ) {
			bxc_core_service( 'emms.service' )->refresh_thumbnail( $id, $rec );
		}
		if ( $prev && $prev['final_url'] !== $rec['final_url'] ) {
			bxc_core_service( 'audit' )->log( self::ID, 'general_url_changed', 'URL general: ' . ( $rec['final_url'] ?: '—' ), 'bxc_emailing', $id );
		}
	}

	/** La miniatura es un archivo derivado: se elimina con el emailing. */
	public static function before_delete( int $id, array $rec, array $opts = array() ): bool {
		$thumb = (int) get_post_meta( $id, '_bxc_emms_thumb', true );
		if ( $thumb ) {
			bxc_core_service( 'media' )->delete( $thumb );
		}
		return true;
	}

	public static function summary(): array {
		$c = self::type()->counts();
		return array(
			'count'   => array_sum( $c ) - ( $c['archived'] ?? 0 ),
			'status'  => 'ok',
			'metrics' => array( 'emailings' => array_sum( $c ), 'emailings_sent' => $c['sent'] ?? 0 ),
		);
	}
}
