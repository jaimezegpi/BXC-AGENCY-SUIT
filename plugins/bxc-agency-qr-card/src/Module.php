<?php
namespace BXC\QrCard;

use BXC\Core\Modules\ModuleRegistry;
use BXC\Core\Records\RecordsController;
use BXC\Core\Records\RecordType;
use BXC\Qr\Payload;
use BXC\Qr\Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * BXC-AGENCY-QR-CARD: tarjetas digitales (CPT bxc_qrcard). El QR contiene la vCard completa
 * (se agrega a la agenda sin conexión); la página pública es un complemento opcional.
 */
final class Module {
	public const ID      = 'qrcard';
	public const DESIGNS = array( 'classic' => 'Clásico', 'modern' => 'Moderno', 'minimal' => 'Minimalista', 'dark' => 'Oscuro' );
	public const IMAGE_MIMES = array( 'image/png', 'image/jpeg', 'image/webp', 'image/gif' );
	private static ?RecordType $type = null;

	public static function type(): RecordType {
		if ( null === self::$type ) {
			$s            = static fn( int $max ) => array( 'type' => 'string', 'max' => $max );
			self::$type = new RecordType(
				array(
					'module'          => self::ID,
					'post_type'       => 'bxc_qrcard',
					'label'           => 'Tarjeta',
					'female'          => true,
					'event_prefix'    => 'qrcard',
					'title_field'     => 'name',
					'statuses'        => array( 'active' => 'Activa', 'archived' => 'Archivada' ),
					'default_status'  => 'active',
					'archived_status' => 'archived',
					'search_fields'   => array( 'company', 'job_title', 'email', 'tags' ),
					'fields'          => array(
						'name'           => $s( 200 ),
						'first_name'     => array( 'type' => 'string', 'required' => true, 'label' => 'Nombre', 'max' => 80 ),
						'last_name'      => $s( 80 ),
						'job_title'      => $s( 120 ),
						'company'        => $s( 120 ),
						'phone'          => array( 'type' => 'string', 'sanitize' => array( Payload::class, 'phone' ) ),
						'mobile'         => array( 'type' => 'string', 'sanitize' => array( Payload::class, 'phone' ) ),
						'email'          => array( 'type' => 'email' ),
						'website'        => array( 'type' => 'url' ),
						'street'         => $s( 150 ),
						'city'           => $s( 80 ),
						'region'         => $s( 80 ),
						'postal_code'    => $s( 20 ),
						'country'        => $s( 80 ),
						'socials'        => array( 'type' => 'json', 'sanitize' => array( self::class, 'sanitize_socials' ) ),
						'about'          => array( 'type' => 'text', 'max' => 600 ),
						'photo_asset_id' => array( 'type' => 'int' ),
						'photo_media_id' => array( 'type' => 'int' ),
						'logo_asset_id'  => array( 'type' => 'int' ),
						'logo_media_id'  => array( 'type' => 'int' ),
						'design'         => array( 'type' => 'enum', 'options' => self::DESIGNS, 'default' => 'classic' ),
						'accent'         => array( 'type' => 'color', 'default' => '#2563eb' ),
						'qr_style'       => array( 'type' => 'json', 'sanitize' => array( self::class, 'sanitize_qr_style' ) ),
						'qr_ecc'         => array( 'type' => 'enum', 'options' => array_combine( Renderer::ECC, Renderer::ECC ), 'default' => 'M' ),
						'vcard'          => array( 'type' => 'text', 'max' => 3000 ),
						'validation'     => array( 'type' => 'json' ),
						'tags'           => array( 'type' => 'tags' ),
						'notes'          => array( 'type' => 'text', 'max' => 5000 ),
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
	}

	public static function register( ModuleRegistry $r ): void {
		$r->register(
			array(
				'id'               => self::ID,
				'name'             => 'Tarjetas QR',
				'version'          => BXC_QRCARD_VERSION,
				'requires_core'    => BXC_QRCARD_REQUIRES_CORE,
				'requires_modules' => array( 'qr' ),
				'description'      => 'Tarjetas digitales de presentación con vCard en código QR, página pública y descargas.',
				'icon'             => 'user',
				'route'            => 'qrcard',
				'group'            => 'marketing',
				'order'            => 25,
				'capabilities'     => array(
					'bxc_qrcard_view'   => 'Ver y descargar tarjetas QR',
					'bxc_qrcard_edit'   => 'Crear, editar y publicar tarjetas QR',
					'bxc_qrcard_delete' => 'Eliminar tarjetas QR',
				),
				'services'         => array( 'service' => array( 'factory' => static fn() => new Service( self::type() ) ) ),
				'summary'          => array( self::class, 'summary' ),
				'resolver'         => static fn( array $ids ) => self::type()->resolve( $ids, 'qrcard' ),
				'public'           => array( PublicView::class, 'render' ),
				'assets'           => array( 'script' => BXC_QRCARD_URL . 'assets/qrcard.js', 'style' => BXC_QRCARD_URL . 'assets/card.css' ),
			)
		);
	}

	public static function rest(): void {
		( new RecordsController( self::type(), 'qrcard', array( 'read' => 'bxc_qrcard_view', 'edit' => 'bxc_qrcard_edit', 'delete' => 'bxc_qrcard_delete' ), 'qrcard' ) )->register();
		( new Rest() )->register();
	}

	public static function list_filters( array $f, \WP_REST_Request $r ): array {
		$d = sanitize_key( (string) $r->get_param( 'design' ) );
		if ( isset( self::DESIGNS[ $d ] ) ) {
			$f['meta'] = array( array( 'key' => '_bxc_qrcard_design', 'value' => $d ) );
		}
		return $f;
	}

	public static function sanitize_socials( mixed $v ): array {
		$out = array();
		foreach ( array_slice( is_array( $v ) ? $v : array(), 0, 10 ) as $row ) {
			$net = sanitize_key( (string) ( $row['network'] ?? '' ) );
			$url = trim( (string) ( $row['url'] ?? '' ) );
			if ( ! isset( Vcard::NETWORKS[ $net ] ) || '' === $url ) {
				continue;
			}
			if ( 'whatsapp' === $net && ! preg_match( '#^https?://#i', $url ) ) {
				$digits = preg_replace( '/\D+/', '', $url );
				$url    = strlen( $digits ) >= 8 ? 'https://wa.me/' . $digits : '';
			}
			$url = esc_url_raw( $url, array( 'http', 'https' ) );
			if ( '' !== $url ) {
				$out[] = array( 'network' => $net, 'url' => mb_substr( $url, 0, 300 ) );
			}
		}
		return $out;
	}

	/** Estilo del QR de la tarjeta: los del motor QR, sin logotipo (la vCard ya es densa). */
	public static function sanitize_qr_style( mixed $v ): array {
		return array_merge( Renderer::normalize_style( $v ), array( 'logo_asset_id' => 0, 'logo_media_id' => 0 ) );
	}

	public static function format( array $rec ): array {
		$rec['qr_style']     = self::sanitize_qr_style( $rec['qr_style'] );
		$rec['design_label'] = self::DESIGNS[ $rec['design'] ] ?? $rec['design'];
		$media               = bxc_core_service( 'media' );
		$rec['photo_url']    = $rec['photo_media_id'] ? $media->url( (int) $rec['photo_media_id'], 'thumb' ) : '';
		$rec['logo_url']     = $rec['logo_media_id'] ? $media->url( (int) $rec['logo_media_id'] ) : '';
		return $rec;
	}

	/** Foto/logotipo: recurso de ASSETS o imagen propia del módulo; siempre ráster. */
	private static function resolve_image( array $d, string $kind ): array|\WP_Error {
		$asset = (int) $d[ $kind . '_asset_id' ];
		$media = (int) $d[ $kind . '_media_id' ];
		$label = 'photo' === $kind ? 'La fotografía' : 'El logotipo';
		if ( $asset ) {
			if ( ! bxc_core()->modules()->is_active( 'assets' ) ) {
				return new \WP_Error( 'bxc_qrcard_image', 'BXC ASSETS no está activo.', array( 'status' => 400, 'field' => $kind ) );
			}
			$a = bxc_core_service( 'assets.service' )->get( $asset );
			if ( ! $a ) {
				return new \WP_Error( 'bxc_qrcard_image', $label . ' seleccionado no existe.', array( 'status' => 400, 'field' => $kind ) );
			}
			$media = (int) $a['media_id'];
		} elseif ( $media ) {
			$m = bxc_core_service( 'media' )->get( $media );
			if ( ! $m || self::ID !== $m['module'] ) {
				return new \WP_Error( 'bxc_qrcard_image', $label . ' no es un archivo válido.', array( 'status' => 400, 'field' => $kind ) );
			}
		}
		if ( $media ) {
			$m = bxc_core_service( 'media' )->get( $media );
			if ( ! $m || ! in_array( $m['mime'], self::IMAGE_MIMES, true ) ) {
				return new \WP_Error( 'bxc_qrcard_image', $label . ' debe ser PNG, JPG, WebP o GIF.', array( 'status' => 400, 'field' => $kind ) );
			}
		}
		$d[ $kind . '_media_id' ] = $media;
		return $d;
	}

	/** vCard compacta para el QR + validación. @return array{vcard:string,validation:array}|\WP_Error */
	public static function compute( array $d, bool $decode = true ): array|\WP_Error {
		$vcard = Vcard::build( $d, null, true );
		$v     = bxc_core_service( 'qr.renderer' )->validate( $vcard, (string) $d['qr_ecc'], (array) $d['qr_style'], $decode );
		if ( 0 === $v['version'] ) {
			return new \WP_Error( 'bxc_qrcard_encode', 'Los datos de contacto exceden la capacidad del QR. Acorte el texto o use corrección L/M.', array( 'status' => 400 ) );
		}
		return array( 'vcard' => $vcard, 'validation' => $v );
	}

	public static function validate( array $d, ?array $current, array $input = array() ): array|\WP_Error {
		$d['name'] = trim( $d['first_name'] . ' ' . $d['last_name'] );
		if ( '' === $d['phone'] . $d['mobile'] . $d['email'] . $d['website'] ) {
			return new \WP_Error( 'bxc_qrcard_contact', 'Indique al menos un teléfono, correo electrónico o sitio web.', array( 'status' => 400, 'field' => 'email' ) );
		}
		if ( array_key_exists( 'email', $input ) && '' !== trim( (string) $input['email'] ) && '' === $d['email'] ) {
			return new \WP_Error( 'bxc_invalid', 'Correo electrónico no válido.', array( 'status' => 400, 'field' => 'email' ) );
		}
		if ( array_key_exists( 'website', $input ) && '' !== trim( (string) $input['website'] ) && '' === $d['website'] ) {
			return new \WP_Error( 'bxc_invalid', 'Sitio web no válido (use http:// o https://).', array( 'status' => 400, 'field' => 'website' ) );
		}
		foreach ( array( 'photo', 'logo' ) as $k ) {
			$d = self::resolve_image( $d, $k );
			if ( is_wp_error( $d ) ) {
				return $d;
			}
		}
		$c = self::compute( $d );
		return is_wp_error( $c ) ? $c : array_merge( $d, $c );
	}

	public static function after_save( int $id, array $rec, bool $new, ?array $prev = null ): void {
		update_post_meta( $id, '_bxc_qrcard_valid', $rec['validation']['state'] ?? 'invalid' );
		update_post_meta( $id, '_bxc_qrcard_design', $rec['design'] );
		if ( bxc_core()->modules()->is_active( 'assets' ) ) {
			bxc_core_service( 'assets.service' )->sync_usage( self::ID, $id, array( (int) $rec['photo_asset_id'], (int) $rec['logo_asset_id'] ) );
		}
	}

	public static function summary(): array {
		$c = self::type()->counts();
		return array(
			'count'   => $c['active'],
			'status'  => 'ok',
			'metrics' => array( 'qrcards' => $c['active'] + $c['archived'] ),
		);
	}
}
