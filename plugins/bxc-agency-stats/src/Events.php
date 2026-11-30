<?php
namespace BXC\Stats;

use BXC\Core\Records\RecordType;

defined( 'ABSPATH' ) || exit;

/**
 * Eventos propios configurados por el usuario (CPT bxc_stats_event mediante RecordType del Core).
 * Cada evento define un disparador (navegador o servidor), qué capturar como etiqueta/valor y si cuenta como conversión.
 * Los eventos automáticos (enlaces externos, descargas, scroll…) usan claves reservadas.
 */
final class Events {
	public const TRIGGERS = array(
		'click'    => array( 'Clic en elemento', 'selector' ),
		'submit'   => array( 'Envío de formulario', 'selector' ),
		'visible'  => array( 'Elemento visible en pantalla', 'selector' ),
		'pageview' => array( 'Visita a página/URL', 'match' ),
		'scroll'   => array( 'Scroll hasta un porcentaje', 'threshold' ),
		'time'     => array( 'Tiempo en página (segundos)', 'threshold' ),
		'js'       => array( 'Código JavaScript: bxcStats.track()', '' ),
		'server'   => array( 'Hook de WordPress (servidor)', 'hook' ),
	);
	public const MATCH   = array( 'equals' => 'Es igual a', 'starts' => 'Empieza por', 'contains' => 'Contiene', 'regex' => 'Expresión regular' );
	public const ONCE    = array( 'none' => 'Cada vez', 'page' => 'Una vez por página', 'session' => 'Una vez por sesión' );
	public const LABEL   = array( 'none' => 'Sin etiqueta', 'text' => 'Texto del elemento', 'href' => 'Destino del enlace', 'attr' => 'Atributo del elemento', 'path' => 'Ruta de la página' );
	public const RESERVED = array(
		'pageview'       => 'Página vista',
		'outbound_click' => 'Clic en enlace externo',
		'file_download'  => 'Descarga de archivo',
		'contact_click'  => 'Clic de contacto (tel/mail/WhatsApp)',
		'scroll_depth'   => 'Profundidad de scroll',
		'form_submit'    => 'Envío de formulario',
		'search'         => 'Búsqueda interna',
		'not_found'      => 'Página no encontrada (404)',
		'lead'           => 'Lead capturado (formulario de servidor)',
		'purchase'       => 'Compra (WooCommerce)',
	);
	/** Hooks de alta frecuencia que no se pueden usar como disparador. */
	private const BLOCKED_HOOKS = '/^(init|wp_loaded|plugins_loaded|setup_theme|after_setup_theme|wp|template_redirect|wp_head|wp_footer|wp_enqueue_scripts|the_content|the_post|loop_start|loop_end|shutdown|admin_init|admin_menu|rest_api_init|parse_request|pre_get_posts|posts_selection|query|all|gettext.*|sanitize_.*|option_.*|pre_option_.*|bxc_.*|wp_redirect|wp_mail|http_api_debug)$/';

	private static ?RecordType $type = null;

	public static function type(): RecordType {
		if ( null === self::$type ) {
			self::$type = new RecordType(
				array(
					'module'          => Module::ID,
					'post_type'       => 'bxc_stats_event',
					'label'           => 'Evento',
					'event_prefix'    => 'stats_event',
					'title_field'     => 'name',
					'statuses'        => array( 'active' => 'Activo', 'paused' => 'En pausa', 'archived' => 'Archivado' ),
					'default_status'  => 'active',
					'archived_status' => 'archived',
					'search_fields'   => array( 'key', 'selector', 'match_value', 'hook', 'category' ),
					'fields'          => array(
						'name'        => array( 'type' => 'string', 'required' => true, 'label' => 'Nombre', 'max' => 120 ),
						'key'         => array( 'type' => 'string', 'label' => 'Clave', 'max' => 64, 'sanitize' => array( self::class, 'sanitize_key' ) ),
						'trigger'     => array( 'type' => 'enum', 'options' => array_map( static fn( $t ) => $t[0], self::TRIGGERS ), 'default' => 'click' ),
						'selector'    => array( 'type' => 'string', 'max' => 300, 'sanitize' => array( self::class, 'sanitize_selector' ) ),
						'match_type'  => array( 'type' => 'enum', 'options' => self::MATCH, 'default' => 'starts' ),
						'match_value' => array( 'type' => 'string', 'max' => 300 ),
						'threshold'   => array( 'type' => 'int', 'min' => 0, 'max' => 86400, 'default' => 0 ),
						'hook'        => array( 'type' => 'string', 'max' => 120, 'sanitize' => static fn( $v ) => substr( preg_replace( '/[^a-z0-9_\/\-\.]/', '', strtolower( (string) $v ) ), 0, 120 ) ),
						'only_paths'  => array( 'type' => 'text', 'max' => 2000 ),
						'category'    => array( 'type' => 'string', 'max' => 60 ),
						'label_from'  => array( 'type' => 'enum', 'options' => self::LABEL, 'default' => 'text' ),
						'label_attr'  => array( 'type' => 'string', 'max' => 60, 'sanitize' => static fn( $v ) => substr( preg_replace( '/[^a-z0-9_\-:]/', '', strtolower( (string) $v ) ), 0, 60 ) ),
						'value'       => array( 'type' => 'float', 'default' => 0 ),
						'value_attr'  => array( 'type' => 'string', 'max' => 60, 'sanitize' => static fn( $v ) => substr( preg_replace( '/[^a-z0-9_\-:]/', '', strtolower( (string) $v ) ), 0, 60 ) ),
						'conversion'  => array( 'type' => 'bool', 'default' => false ),
						'once'        => array( 'type' => 'enum', 'options' => self::ONCE, 'default' => 'none' ),
						'notes'       => array( 'type' => 'text', 'max' => 3000 ),
						'tags'        => array( 'type' => 'tags' ),
					),
					'hooks'           => array(
						'validate'   => array( self::class, 'validate' ),
						'after_save' => array( self::class, 'after_save' ),
						'format'     => array( self::class, 'format' ),
						'before_delete' => static function () {
							Tracker::flush_config();
							return true;
						},
					),
				)
			);
		}
		return self::$type;
	}

	public static function sanitize_key( $v ): string {
		$k = strtolower( remove_accents( (string) $v ) );
		$k = preg_replace( '/[^a-z0-9_]+/', '_', $k );
		return substr( trim( $k, '_' ), 0, 64 );
	}

	public static function sanitize_selector( $v ): string {
		$s = trim( wp_strip_all_tags( (string) $v ) );
		return mb_substr( str_replace( array( '<', '>', '{', '}', ';' ), '', $s ), 0, 300 );
	}

	public static function validate( array $d, ?array $current, array $input = array() ): array|\WP_Error {
		$err = static fn( string $f, string $m ) => new \WP_Error( 'bxc_invalid', $m, array( 'status' => 400, 'field' => $f ) );
		$d['key'] = self::sanitize_key( $d['key'] ?: $d['name'] );
		if ( strlen( $d['key'] ) < 2 ) {
			return $err( 'key', 'La clave debe tener al menos 2 caracteres (a-z, 0-9, _).' );
		}
		if ( isset( self::RESERVED[ $d['key'] ] ) ) {
			return $err( 'key', 'Esa clave está reservada para un evento automático.' );
		}
		$dupe = self::find_by_key( $d['key'] );
		if ( $dupe && ( ! $current || (int) $current['id'] !== $dupe ) ) {
			return $err( 'key', 'Ya existe un evento con esa clave.' );
		}
		$need = self::TRIGGERS[ $d['trigger'] ][1] ?? '';
		if ( 'selector' === $need && '' === $d['selector'] ) {
			return $err( 'selector', 'Indique un selector CSS (p. ej. #btn-cotizar, .cta, a[href*="agenda"]).' );
		}
		if ( 'match' === $need ) {
			if ( '' === trim( (string) $d['match_value'] ) ) {
				return $err( 'match_value', 'Indique la ruta o patrón de la página.' );
			}
			if ( 'regex' === $d['match_type'] && false === @preg_match( '#' . str_replace( '#', '\#', $d['match_value'] ) . '#', '' ) ) { // phpcs:ignore
				return $err( 'match_value', 'La expresión regular no es válida.' );
			}
		}
		if ( 'threshold' === $need && $d['threshold'] < 1 ) {
			return $err( 'threshold', 'Indique un umbral mayor que 0.' );
		}
		if ( 'scroll' === $d['trigger'] ) {
			$d['threshold'] = min( 100, $d['threshold'] );
		}
		if ( 'server' === $d['trigger'] ) {
			if ( '' === $d['hook'] ) {
				return $err( 'hook', 'Indique el nombre del hook (p. ej. user_register, woocommerce_thankyou).' );
			}
			if ( preg_match( self::BLOCKED_HOOKS, $d['hook'] ) ) {
				return $err( 'hook', 'Ese hook se ejecuta en cada carga o es interno: no puede usarse como evento.' );
			}
		}
		if ( 'attr' === $d['label_from'] && '' === $d['label_attr'] ) {
			$d['label_from'] = 'text';
		}
		$d['value'] = null === $d['value'] ? 0.0 : max( -1e9, min( 1e9, (float) $d['value'] ) );
		return $d;
	}

	public static function after_save( int $id, array $rec, bool $new, ?array $prev = null ): void {
		Tracker::flush_config();
	}

	public static function format( array $rec ): array {
		$rec['trigger_label'] = self::TRIGGERS[ $rec['trigger'] ][0] ?? $rec['trigger'];
		$rec['snippet']       = 'js' === $rec['trigger'] ? sprintf( "bxcStats.track('%s', { label: '', value: 0 });", $rec['key'] ) : '';
		return $rec;
	}

	public static function find_by_key( string $key ): int {
		foreach ( self::all_active( true ) as $e ) {
			if ( $e['key'] === $key ) {
				return (int) $e['id'];
			}
		}
		return 0;
	}

	/** @return array<int,array> Eventos configurados (cacheados por petición). */
	public static function all_active( bool $include_paused = false ): array {
		$k = $include_paused ? 'all' : 'active';
		if ( ! isset( self::$cache[ $k ] ) ) {
			[ $items ]         = self::type()->query( array( 'include_archived' => false ), 500, 0 );
			self::$cache[ $k ] = array_values( array_filter( $items, static fn( $e ) => $include_paused ? 'archived' !== $e['status'] : 'active' === $e['status'] ) );
		}
		return self::$cache[ $k ];
	}

	/** @var array<string,array> */
	private static array $cache = array();

	public static function reset(): void {
		self::$cache = array();
		self::$names = null;
	}

	/** Definiciones por clave para validar en la recolección. @return array<string,array> */
	public static function by_key(): array {
		$out = array();
		foreach ( self::all_active() as $e ) {
			$out[ $e['key'] ] = $e;
		}
		return $out;
	}

	/** Nombre legible de una clave (configurada o reservada). */
	private static ?array $names = null;

	public static function label( string $key ): string {
		if ( null === self::$names ) {
			self::$names = self::RESERVED;
			foreach ( self::all_active( true ) as $e ) {
				self::$names[ $e['key'] ] = $e['name'];
			}
		}
		return self::$names[ $key ] ?? $key;
	}

	/** Configuración compacta para el script del navegador (sin eventos de servidor). */
	public static function js_config(): array {
		$out = array();
		foreach ( self::all_active() as $e ) {
			if ( 'server' === $e['trigger'] ) {
				continue;
			}
			$out[] = array_filter(
				array(
					'k'    => $e['key'],
					'tr'   => $e['trigger'],
					'sel'  => $e['selector'],
					'mt'   => $e['match_type'],
					'mv'   => $e['match_value'],
					'th'   => (int) $e['threshold'],
					'once' => 'none' === $e['once'] ? '' : $e['once'],
					'lf'   => $e['label_from'],
					'la'   => $e['label_attr'],
					'va'   => $e['value_attr'],
					'pp'   => array_values( array_filter( array_map( 'trim', explode( "\n", (string) $e['only_paths'] ) ) ) ),
				),
				static fn( $v ) => '' !== $v && array() !== $v && 0 !== $v
			);
		}
		return $out;
	}

	/** Suscribe los eventos de servidor a sus hooks (una vez por petición y evento). */
	public static function bind_server_hooks(): void {
		foreach ( self::all_active() as $e ) {
			if ( 'server' !== $e['trigger'] || '' === $e['hook'] || preg_match( self::BLOCKED_HOOKS, $e['hook'] ) ) {
				continue;
			}
			$key = $e['key'];
			add_action(
				$e['hook'],
				static function ( ...$args ) use ( $key ) {
					static $fired = array();
					if ( isset( $fired[ $key ] ) ) {
						return $args[0] ?? null;
					}
					$fired[ $key ] = true;
					$label         = isset( $args[0] ) && is_scalar( $args[0] ) ? (string) $args[0] : '';
					Ingest::server_event( $key, array( 'label' => $label ) );
					return $args[0] ?? null;
				},
				20,
				5
			);
		}
	}

	/** Catálogo para el editor. */
	public static function catalog(): array {
		$tr = array();
		foreach ( self::TRIGGERS as $k => $t ) {
			$tr[] = array( 'value' => $k, 'label' => $t[0], 'needs' => $t[1] );
		}
		$opt = static fn( array $m ) => array_map( static fn( $k, $v ) => array( 'value' => $k, 'label' => $v ), array_keys( $m ), $m );
		return array(
			'triggers' => $tr,
			'match'    => $opt( self::MATCH ),
			'once'     => $opt( self::ONCE ),
			'label'    => $opt( self::LABEL ),
			'reserved' => $opt( self::RESERVED ),
		);
	}
}
