<?php
namespace BXC\Emms;

use BXC\Core\Records\RecordType;

defined( 'ABSPATH' ) || exit;

/** Servicio de emailings: bxc_core_service( 'emms.service' ). */
final class Service {
	public function __construct( private RecordType $type ) {}

	public function get( int $id ): ?array {
		return $this->type->get( $id );
	}

	public static function slug( array $e ): string {
		return substr( sanitize_title( (string) $e['name'] ), 0, 60 ) ?: 'emailing-' . (int) $e['id'];
	}

	/** HTML final guardado (se regenera si falta). */
	public function html( int $id ): string|\WP_Error {
		$e = $this->type->get( $id );
		if ( ! $e ) {
			return new \WP_Error( 'bxc_not_found', 'Emailing no encontrado.', array( 'status' => 404 ) );
		}
		$html = (string) get_post_field( 'post_content', $id, 'raw' );
		if ( '' === $html ) {
			$b = Module::build( $e );
			return is_wp_error( $b ) ? $b : $b['html'];
		}
		return $html;
	}

	public function refresh_thumbnail( int $id, array $rec ): void {
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			return;
		}
		$png   = Thumbnail::render( Design::sanitize( $rec['design'] ) );
		$media = bxc_core_service( 'media' );
		$new   = $media->store_contents( $png, 'emailing-' . $id . '-miniatura.png', array( 'module' => Module::ID, 'title' => 'Miniatura: ' . $rec['name'], 'client_id' => (int) $rec['client_id'] ) );
		if ( is_wp_error( $new ) ) {
			return;
		}
		$old = (int) get_post_meta( $id, '_bxc_emms_thumb', true );
		update_post_meta( $id, '_bxc_emms_thumb', $new );
		if ( $old && $old !== $new ) {
			$media->delete( $old );
		}
	}

	public function thumbnail( int $id ): array|\WP_Error {
		$mid  = (int) get_post_meta( $id, '_bxc_emms_thumb', true );
		$path = $mid ? bxc_core_service( 'media' )->path( $mid ) : null;
		if ( ! $path || ! is_readable( $path ) ) {
			$e = $this->type->get( $id );
			if ( ! $e ) {
				return new \WP_Error( 'bxc_not_found', 'Emailing no encontrado.', array( 'status' => 404 ) );
			}
			return array( 'content' => Thumbnail::render( $e['design'] ), 'mime' => 'image/png', 'filename' => 'miniatura.png' );
		}
		return array( 'content' => (string) file_get_contents( $path ), 'mime' => 'image/png', 'filename' => 'miniatura.png' ); // phpcs:ignore
	}

	/**
	 * ZIP: index.html (imágenes de la biblioteca en images/), index-online.html (todas las URLs absolutas),
	 * images/ y LEEME.txt. Nombres generados y saneados: sin rutas externas ni recorridos de directorio.
	 */
	public function zip( int $id ): array|\WP_Error {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new \WP_Error( 'bxc_zip', 'La extensión ZIP de PHP no está disponible.', array( 'status' => 500 ) );
		}
		$e = $this->type->get( $id );
		if ( ! $e ) {
			return new \WP_Error( 'bxc_not_found', 'Emailing no encontrado.', array( 'status' => 404 ) );
		}
		$b = Module::build( $e );
		if ( is_wp_error( $b ) ) {
			return $b;
		}
		$html  = $b['html'];
		$local = $html;
		$files = array();
		$used  = array();
		$media = bxc_core_service( 'media' );
		foreach ( $b['images'] as $img ) {
			if ( ! $img['media_id'] || isset( $files[ $img['src'] ] ) ) {
				continue;
			}
			$path = $media->path( (int) $img['media_id'] );
			if ( ! $path || ! is_readable( $path ) ) {
				continue;
			}
			$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, array( 'png', 'jpg', 'jpeg', 'gif', 'webp' ), true ) ) {
				continue;
			}
			$base = '' !== ( $img['name'] ?? '' ) ? $img['name'] : pathinfo( basename( wp_parse_url( $img['src'], PHP_URL_PATH ) ?: 'imagen' ), PATHINFO_FILENAME );
			$stem = sanitize_title( preg_replace( '/\.(png|jpe?g|gif|webp)$/i', '', $base ) ) ?: 'imagen';
			$stem = substr( $stem, 0, 50 );
			$name = $stem . '.' . $ext;
			for ( $i = 2; isset( $used[ $name ] ); $i++ ) {
				$name = $stem . '-' . $i . '.' . $ext;
			}
			$used[ $name ]        = true;
			$files[ $img['src'] ] = array( 'path' => $path, 'name' => 'images/' . $name );
			$enc                  = htmlspecialchars( $img['src'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$local                = str_replace( 'src="' . $enc . '"', 'src="images/' . $name . '"', $local );
		}
		$slug = self::slug( $e );
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$tmp  = wp_tempnam( 'bxc-emms.zip' );
		$zip  = new \ZipArchive();
		if ( true !== $zip->open( $tmp, \ZipArchive::OVERWRITE ) ) {
			return new \WP_Error( 'bxc_zip', 'No se pudo crear el ZIP.', array( 'status' => 500 ) );
		}
		$zip->addFromString( $slug . '/index.html', $local );
		$zip->addFromString( $slug . '/index-online.html', $html );
		foreach ( $files as $f ) {
			$zip->addFile( $f['path'], $slug . '/' . $f['name'] );
		}
		$readme = array(
			'EMAILING: ' . $e['name'],
			'Asunto: ' . ( $e['subject'] ?: '—' ),
			'Texto de vista previa: ' . ( $e['preheader'] ?: '—' ),
			'URL general: ' . ( $e['final_url'] ?: '—' ),
			'',
			'CONTENIDO',
			'- index.html: emailing con las imágenes de la biblioteca en la carpeta images/ (rutas relativas).',
			'  Úselo para importar el ZIP en plataformas que aceptan HTML + imágenes (p. ej. Mailchimp, Brevo).',
			'- index-online.html: mismo emailing con todas las imágenes como URL absolutas.',
			'  Úselo para pegar el código en su plataforma de envío o en Outlook.',
			'- images/: imágenes locales utilizadas (' . count( $files ) . ').',
			'',
			'INSTRUCCIONES',
			'1. Si usa index.html, suba las imágenes a su plataforma o servidor y conserve la carpeta images/.',
			'2. Envíe siempre una prueba a Outlook, Gmail y un móvil antes del envío masivo.',
			'3. No edite la estructura de tablas: está optimizada para Outlook (condicionales MSO).',
			'',
			sprintf( 'Validación: %s · %d errores · %d advertencias', Module::VSTATES[ $e['validation']['state'] ?? '' ] ?? '—', count( $e['validation']['errors'] ?? array() ), count( $e['validation']['warnings'] ?? array() ) ),
			'Generado con BXC Agency EMMS ' . BXC_EMMS_VERSION . ' · ' . gmdate( 'Y-m-d H:i' ) . ' UTC',
		);
		$zip->addFromString( $slug . '/LEEME.txt', implode( "\r\n", $readme ) . "\r\n" );
		$zip->close();
		$content = (string) file_get_contents( $tmp ); // phpcs:ignore
		wp_delete_file( $tmp );
		bxc_core_service( 'audit' )->log( Module::ID, 'exported', 'Exportación ZIP descargada.', 'bxc_emailing', $id );
		return array( 'content' => $content, 'mime' => 'application/zip', 'filename' => $slug . '.zip' );
	}
}
