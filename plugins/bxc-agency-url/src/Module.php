<?php
namespace BXC\Url;

use BXC\Core\Modules\ModuleRegistry;
use BXC\Core\Records\RecordsController;
use BXC\Core\Records\RecordType;
use BXC\Core\Url\UrlEngine;

defined( 'ABSPATH' ) || exit;

/**
 * BXC-AGENCY-URL: URLs marcadas administradas como registros, con verificación de destino.
 */
final class Module {
	public const ID     = 'url';
	public const STATES = array(
		'unchecked'    => 'Sin verificar',
		'reachable'    => 'Destino accesible',
		'error'        => 'Destino con error',
		'unverifiable' => 'Destino no verificable',
		'invalid'      => 'URL no válida',
	);
	private static ?RecordType $type = null;

	public static function type(): RecordType {
		if ( null === self::$type ) {
			self::$type = new RecordType(
				array(
					'module'          => self::ID,
					'post_type'       => 'bxc_url',
					'label'           => 'URL',
					'female'          => true,
					'event_prefix'    => 'url',
					'title_field'     => 'name',
					'statuses'        => array( 'active' => 'Activa', 'archived' => 'Archivada' ),
					'default_status'  => 'active',
					'archived_status' => 'archived',
					'search_fields'   => array( 'original_url', 'final_url', 'tags', 'notes' ),
					'fields'          => array(
						'name'          => array( 'type' => 'string', 'required' => true, 'label' => 'Nombre', 'max' => 200 ),
						'original_url'  => array( 'type' => 'string', 'required' => true, 'label' => 'URL original', 'max' => 2000, 'sanitize' => static fn( $v ) => mb_substr( trim( wp_strip_all_tags( (string) $v ) ), 0, 2000 ) ),
						'utm'           => array( 'type' => 'json', 'sanitize' => array( UrlEngine::class, 'sanitize_utm' ) ),
						'custom_params' => array( 'type' => 'json', 'sanitize' => array( UrlEngine::class, 'sanitize_custom' ) ),
						'inherit_campaign' => array( 'type' => 'bool', 'default' => true ),
						'final_url'     => array( 'type' => 'string', 'max' => 4000 ),
						'warnings'      => array( 'type' => 'json' ),
						'check_state'   => array( 'type' => 'string', 'default' => 'unchecked' ),
						'check_message' => array( 'type' => 'string', 'max' => 300 ),
						'check_hops'    => array( 'type' => 'json' ),
						'checked_at'    => array( 'type' => 'string' ),
						'tags'          => array( 'type' => 'tags' ),
						'notes'         => array( 'type' => 'text', 'max' => 5000 ),
					),
					'hooks'           => array(
						'validate'         => array( self::class, 'validate' ),
						'before_duplicate' => static function ( $copy ) {
							return array_merge( $copy, array( 'check_state' => 'unchecked', 'check_message' => '', 'check_hops' => array(), 'checked_at' => '' ) );
						},
						'after_save'       => array( self::class, 'after_save' ),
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
				'name'          => 'URLs marcadas',
				'version'       => BXC_URL_VERSION,
				'requires_core' => BXC_URL_REQUIRES_CORE,
				'description'   => 'Constructor de URLs con UTM y parámetros personalizados, verificación de destino e historial.',
				'icon'          => 'link',
				'route'         => 'url',
				'group'         => 'marketing',
				'order'         => 30,
				'capabilities'  => array(
					'bxc_url_view'   => 'Ver URLs marcadas',
					'bxc_url_edit'   => 'Crear, editar y verificar URLs',
					'bxc_url_delete' => 'Eliminar URLs',
				),
				'services'      => array( 'service' => array( 'factory' => static fn() => new Service( self::type() ) ) ),
				'summary'       => array( self::class, 'summary' ),
				'resolver'      => static fn( array $ids ) => self::type()->resolve( $ids, 'url' ),
				'assets'        => array( 'script' => BXC_URL_URL . 'assets/url.js' ),
			)
		);
	}

	public static function rest(): void {
		( new RecordsController( self::type(), 'url', array( 'read' => 'bxc_url_view', 'edit' => 'bxc_url_edit', 'delete' => 'bxc_url_delete' ), 'url' ) )->register();
		( new Rest() )->register();
	}

	public static function list_filters( array $f, \WP_REST_Request $r ): array {
		$state = sanitize_key( (string) $r->get_param( 'check_state' ) );
		if ( isset( self::STATES[ $state ] ) ) {
			$f['meta'] = array( array( 'key' => '_bxc_url_state', 'value' => $state ) );
		}
		return $f;
	}

	/** Compone la URL final con el URL & UTM Engine (herencia de campaña incluida). */
	public static function validate( array $d, ?array $current, array $input = array() ): array|\WP_Error {
		$res = bxc_core_service( 'utm' )->compose( $d['original_url'], (array) $d['utm'], (array) $d['custom_params'], (int) $d['campaign_id'], (bool) $d['inherit_campaign'] );
		if ( is_wp_error( $res ) ) {
			$res->add_data( array( 'status' => 400, 'field' => 'original_url' ) );
			return $res;
		}
		$changed           = ! $current || $current['final_url'] !== $res['url'];
		$d['final_url']    = $res['url'];
		$d['warnings']     = $res['warnings'];
		// Si cambia el destino, la verificación previa deja de ser válida.
		if ( $changed && ! array_key_exists( 'check_state', $input ) ) {
			$d['check_state']   = 'unchecked';
			$d['check_message'] = '';
			$d['check_hops']    = array();
			$d['checked_at']    = '';
		}
		if ( ! isset( self::STATES[ $d['check_state'] ] ) ) {
			$d['check_state'] = 'unchecked';
		}
		return $d;
	}

	public static function after_save( int $id, array $rec, bool $new, ?array $prev = null ): void {
		update_post_meta( $id, '_bxc_url_state', $rec['check_state'] );
		if ( $prev && $prev['final_url'] !== $rec['final_url'] ) {
			bxc_core_service( 'audit' )->log( self::ID, 'final_url_changed', 'URL resultante: ' . $rec['final_url'], 'bxc_url', $id, array( 'from' => $prev['final_url'] ) );
		}
	}

	public static function summary(): array {
		$c = self::type()->counts();
		return array(
			'count'   => $c['active'],
			'status'  => 'ok',
			'metrics' => array( 'urls' => $c['active'] + $c['archived'] ),
		);
	}
}
