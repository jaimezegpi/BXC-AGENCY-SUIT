<?php
namespace BXC\QrCard;

use BXC\Core\Records\RecordType;

defined( 'ABSPATH' ) || exit;

/** Servicio de tarjetas: bxc_core_service( 'qrcard.service' ). */
final class Service {
	public function __construct( private RecordType $type ) {}

	public function get( int $id ): ?array {
		return $this->type->get( $id );
	}

	public static function slug( array $c ): string {
		return substr( sanitize_title( (string) $c['name'] ), 0, 60 ) ?: 'tarjeta-' . (int) $c['id'];
	}

	/** Foto reducida a JPEG ≤ 400 px en base64 para el VCF. */
	private function vcf_photo( array $c ): ?array {
		if ( ! $c['photo_media_id'] ) {
			return null;
		}
		$path = bxc_core_service( 'media' )->path( (int) $c['photo_media_id'] );
		if ( ! $path || ! is_readable( $path ) ) {
			return null;
		}
		$ed = wp_get_image_editor( $path );
		if ( is_wp_error( $ed ) ) {
			return null;
		}
		$ed->resize( 400, 400, true );
		$ed->set_quality( 80 );
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$base = wp_tempnam( 'vcf' );
		$res  = $ed->save( $base . '.jpg', 'image/jpeg' );
		wp_delete_file( $base );
		if ( is_wp_error( $res ) ) {
			return null;
		}
		$data = base64_encode( (string) file_get_contents( $res['path'] ) ); // phpcs:ignore
		wp_delete_file( $res['path'] );
		return array( 'data' => $data, 'type' => 'JPEG' );
	}

	/** Archivo VCF completo (con nota y foto). */
	public function vcf( int $id ): array|\WP_Error {
		$c = $this->type->get( $id );
		if ( ! $c ) {
			return new \WP_Error( 'bxc_not_found', 'Tarjeta no encontrada.', array( 'status' => 404 ) );
		}
		return array( 'content' => Vcard::build( $c, $this->vcf_photo( $c ) ), 'mime' => 'text/vcard; charset=utf-8', 'filename' => self::slug( $c ) . '.vcf' );
	}

	public function image( int $id, string $format, int $size = 1024 ): array|\WP_Error {
		$c = $this->type->get( $id );
		if ( ! $c ) {
			return new \WP_Error( 'bxc_not_found', 'Tarjeta no encontrada.', array( 'status' => 404 ) );
		}
		$r   = bxc_core_service( 'qr.renderer' );
		$out = 'png' === $format ? $r->png( $c['vcard'], $c['qr_ecc'], $c['qr_style'], $size ) : $r->svg( $c['vcard'], $c['qr_ecc'], $c['qr_style'], min( 1024, $size ) );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		return array( 'content' => $out, 'mime' => 'png' === $format ? 'image/png' : 'image/svg+xml', 'filename' => self::slug( $c ) . '-qr.' . ( 'png' === $format ? 'png' : 'svg' ) );
	}

	/** ZIP completo: QR SVG/PNG, VCF, foto, logotipo, información. Nombres fijos sin rutas. */
	public function zip( int $id ): array|\WP_Error {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new \WP_Error( 'bxc_zip', 'La extensión ZIP de PHP no está disponible.', array( 'status' => 500 ) );
		}
		$c = $this->type->get( $id );
		if ( ! $c ) {
			return new \WP_Error( 'bxc_not_found', 'Tarjeta no encontrada.', array( 'status' => 404 ) );
		}
		$slug = self::slug( $c );
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$tmp  = wp_tempnam( 'bxc-card.zip' );
		$zip  = new \ZipArchive();
		if ( true !== $zip->open( $tmp, \ZipArchive::OVERWRITE ) ) {
			return new \WP_Error( 'bxc_zip', 'No se pudo crear el ZIP.', array( 'status' => 500 ) );
		}
		foreach ( array( 'svg', 'png' ) as $f ) {
			$img = $this->image( $id, $f );
			if ( is_wp_error( $img ) ) {
				$zip->close();
				wp_delete_file( $tmp );
				return $img;
			}
			$zip->addFromString( $img['filename'], $img['content'] );
		}
		$zip->addFromString( $slug . '.vcf', $this->vcf( $id )['content'] );
		$media = bxc_core_service( 'media' );
		foreach ( array( 'photo' => 'foto', 'logo' => 'logotipo' ) as $k => $name ) {
			$mid = (int) $c[ $k . '_media_id' ];
			$p   = $mid ? $media->path( $mid ) : null;
			if ( $p && is_readable( $p ) ) {
				$ext = strtolower( pathinfo( $p, PATHINFO_EXTENSION ) );
				if ( in_array( $ext, array( 'png', 'jpg', 'jpeg', 'webp', 'gif' ), true ) ) {
					$zip->addFile( $p, $name . '.' . $ext );
				}
			}
		}
		$info = array(
			'Tarjeta: ' . $c['name'],
			'Cargo: ' . ( $c['job_title'] ?: '—' ),
			'Empresa: ' . ( $c['company'] ?: '—' ),
			'Diseño: ' . ( Module::DESIGNS[ $c['design'] ] ?? $c['design'] ),
			'Corrección de errores del QR: ' . $c['qr_ecc'],
			sprintf( 'Versión QR: %d · Validación: %s', $c['validation']['version'] ?? 0, $c['validation']['state'] ?? '—' ),
			'El código QR contiene la vCard: al escanearlo el teléfono ofrece agregar el contacto, sin conexión a Internet.',
			'Generado con BXC Agency QR-CARD ' . BXC_QRCARD_VERSION . ' · ' . gmdate( 'Y-m-d H:i' ) . ' UTC',
		);
		$zip->addFromString( 'informacion.txt', implode( "\r\n", $info ) . "\r\n" );
		$zip->close();
		$content = (string) file_get_contents( $tmp ); // phpcs:ignore
		wp_delete_file( $tmp );
		bxc_core_service( 'audit' )->log( Module::ID, 'exported', 'Exportación ZIP descargada.', 'bxc_qrcard', $id );
		return array( 'content' => $content, 'mime' => 'application/zip', 'filename' => $slug . '.zip' );
	}
}
