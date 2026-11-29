<?php
namespace BXC\Qr;

use BXC\Core\Records\RecordType;

defined( 'ABSPATH' ) || exit;

/** Servicio de QR para otros módulos: bxc_core_service( 'qr.service' ). */
final class Service {
	public function __construct( private RecordType $type ) {}

	public function get( int $id ): ?array {
		return $this->type->get( $id );
	}

	private function renderer(): Renderer {
		return bxc_core_service( 'qr.renderer' );
	}

	public static function slug( array $q ): string {
		return substr( sanitize_title( (string) $q['name'] ), 0, 60 ) ?: 'qr-' . (int) $q['id'];
	}

	/** Imagen del registro. @return array{content:string,mime:string,filename:string}|\WP_Error */
	public function image( int $id, string $format, int $size = 0 ): array|\WP_Error {
		$q = $this->type->get( $id );
		if ( ! $q ) {
			return new \WP_Error( 'bxc_not_found', 'Código QR no encontrado.', array( 'status' => 404 ) );
		}
		$size = $size ?: (int) $q['size'];
		$out  = 'png' === $format ? $this->renderer()->png( $q['data'], $q['ecc'], $q['style'], $size ) : $this->renderer()->svg( $q['data'], $q['ecc'], $q['style'], min( 1024, $size ) );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		return array( 'content' => $out, 'mime' => 'png' === $format ? 'image/png' : 'image/svg+xml', 'filename' => self::slug( $q ) . '.' . ( 'png' === $format ? 'png' : 'svg' ) );
	}

	/** Texto de información del QR (incluido en el ZIP). */
	public function info( array $q ): string {
		$v     = (array) $q['validation'];
		$lines = array(
			'Código QR: ' . $q['name'],
			'Tipo de contenido: ' . ( Payload::TYPES[ $q['content_type'] ] ?? $q['content_type'] ),
			'Cliente: ' . ( $q['client_id'] ? ( bxc_core_service( 'clients' )->get( (int) $q['client_id'] )['trade_name'] ?? '—' ) : '—' ),
			'Campaña: ' . ( $q['campaign_id'] && bxc_core()->modules()->is_active( 'campaigns' ) ? ( bxc_core_service( 'campaigns.service' )->get( (int) $q['campaign_id'] )['name'] ?? '—' ) : '—' ),
			'URL de destino: ' . ( $q['final_url'] ?: '—' ),
			'Contenido codificado: ' . ( 'wifi' === $q['content_type'] ? 'Red Wi-Fi «' . $q['payload']['ssid'] . '»' : $q['data'] ),
			'Corrección de errores: ' . $q['ecc'],
			sprintf( 'Versión QR: %d (%d×%d módulos)', $v['version'] ?? 0, $v['modules'] ?? 0, $v['modules'] ?? 0 ),
			'Validación: ' . ( Module::VSTATES[ $v['state'] ?? '' ] ?? '—' ) . ( ! empty( $v['messages'] ) ? ' — ' . implode( ' ', $v['messages'] ) : '' ),
			'Tamaño PNG: ' . (int) $q['size'] . ' px',
			'Creado: ' . $q['created_at'],
			'Actualizado: ' . $q['updated_at'],
			'Generado con BXC Agency QR ' . BXC_QR_VERSION,
		);
		return implode( "\r\n", $lines ) . "\r\n";
	}

	/** ZIP con SVG, PNG, información, URL de destino y configuración. Nombres de entrada fijos (sin rutas). */
	public function zip( int $id ): array|\WP_Error {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new \WP_Error( 'bxc_zip', 'La extensión ZIP de PHP no está disponible.', array( 'status' => 500 ) );
		}
		$q = $this->type->get( $id );
		if ( ! $q ) {
			return new \WP_Error( 'bxc_not_found', 'Código QR no encontrado.', array( 'status' => 404 ) );
		}
		$svg = $this->image( $id, 'svg' );
		$png = $this->image( $id, 'png' );
		if ( is_wp_error( $svg ) ) {
			return $svg;
		}
		if ( is_wp_error( $png ) ) {
			return $png;
		}
		$slug = self::slug( $q );
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$tmp  = wp_tempnam( 'bxc-qr.zip' );
		$zip  = new \ZipArchive();
		if ( true !== $zip->open( $tmp, \ZipArchive::OVERWRITE ) ) {
			return new \WP_Error( 'bxc_zip', 'No se pudo crear el ZIP.', array( 'status' => 500 ) );
		}
		$zip->addFromString( $slug . '.svg', $svg['content'] );
		$zip->addFromString( $slug . '.png', $png['content'] );
		$zip->addFromString( 'informacion.txt', $this->info( $q ) );
		if ( $q['final_url'] ) {
			$zip->addFromString( 'url-destino.txt', $q['final_url'] . "\r\n" );
		}
		$conf = array(
			'name'          => $q['name'],
			'content_type'  => $q['content_type'],
			'ecc'           => $q['ecc'],
			'size'          => (int) $q['size'],
			'export_format' => $q['export_format'],
			'style'         => array_diff_key( $q['style'], array_flip( array( 'logo_media_id' ) ) ),
			'version'       => $q['validation']['version'] ?? 0,
			'utm'           => $q['utm'],
			'custom_params' => $q['custom_params'],
			'generator'     => 'BXC Agency QR ' . BXC_QR_VERSION,
		);
		$zip->addFromString( 'configuracion.json', (string) wp_json_encode( $conf, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
		$zip->close();
		$content = (string) file_get_contents( $tmp ); // phpcs:ignore
		wp_delete_file( $tmp );
		bxc_core_service( 'audit' )->log( Module::ID, 'exported', 'Exportación ZIP descargada.', 'bxc_qr', $id );
		return array( 'content' => $content, 'mime' => 'application/zip', 'filename' => $slug . '.zip' );
	}

	/** Revalida y guarda el resultado. */
	public function revalidate( int $id ): array|\WP_Error {
		$q = $this->type->get( $id );
		if ( ! $q ) {
			return new \WP_Error( 'bxc_not_found', 'Código QR no encontrado.', array( 'status' => 404 ) );
		}
		$r = $this->type->update( $id, array( 'name' => $q['name'] ) );
		return is_wp_error( $r ) ? $r : $this->type->get( $id );
	}
}
