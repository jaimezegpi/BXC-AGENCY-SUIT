<?php
namespace BXC\Reports;

defined( 'ABSPATH' ) || exit;

/**
 * Envoltorio de dompdf 3.1 (incluido en vendor/ con espacio de nombres BXC\Vendor\ para evitar conflictos).
 * Sin acceso remoto (isRemoteEnabled=false), sin PHP embebido, chroot limitado a las fuentes.
 */
final class Pdf {
	private static bool $loaded = false;

	public static function available(): bool {
		return is_readable( BXC_REPORTS_DIR . 'vendor/autoload.php' ) && extension_loaded( 'mbstring' ) && ( extension_loaded( 'dom' ) || class_exists( 'DOMDocument' ) );
	}

	private static function load(): void {
		if ( ! self::$loaded ) {
			require_once BXC_REPORTS_DIR . 'vendor/autoload.php';
			self::$loaded = true;
		}
	}

	/** Carpeta privada para la caché de métricas de fuentes. */
	public static function font_cache(): string {
		$up  = wp_upload_dir( null, false );
		$dir = trailingslashit( $up['basedir'] ) . 'bxc-reports-fonts';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			@file_put_contents( $dir . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore
			@file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
		}
		return $dir;
	}

	/**
	 * @return array{bytes:string,pages:int}|\WP_Error
	 */
	public static function render( string $html, array $meta = array() ): array|\WP_Error {
		if ( ! self::available() ) {
			return new \WP_Error( 'bxc_pdf_unavailable', 'El motor PDF no está disponible en este servidor (requiere mbstring y DOM).' );
		}
		self::load();
		wp_raise_memory_limit( 'bxc_reports' );
		try {
			$cache = self::font_cache();
			$root  = BXC_REPORTS_DIR . 'vendor/dompdf/dompdf';
			$o     = new \BXC\Vendor\Dompdf\Options();
			$o->set( 'fontDir', $cache );
			$o->set( 'fontCache', $cache );
			$o->set( 'tempDir', get_temp_dir() );
			$o->set( 'chroot', array( $root, $cache ) );
			$o->set( 'isRemoteEnabled', false );
			$o->set( 'isPhpEnabled', false );
			$o->set( 'isJavascriptEnabled', false );
			$o->set( 'isHtml5ParserEnabled', true );
			$o->set( 'defaultFont', 'DejaVu Sans' );
			$o->set( 'defaultPaperSize', 'a4' );
			$o->set( 'dpi', 96 );
			$d = new \BXC\Vendor\Dompdf\Dompdf( $o );
			$d->loadHtml( $html, 'UTF-8' );
			$d->setPaper( 'A4', 'portrait' );
			$d->addInfo( 'Title', (string) ( $meta['title'] ?? '' ) );
			$d->addInfo( 'Author', (string) ( $meta['author'] ?? '' ) );
			$d->addInfo( 'Creator', 'BXC Agency Suite — Informes' );
			$d->render();
			$canvas = $d->getCanvas();
			$font   = $d->getFontMetrics()->getFont( 'DejaVu Sans' );
			$w      = $canvas->get_width();
			$h      = $canvas->get_height();
			$canvas->page_text( $w - 118, $h - 34, 'Página {PAGE_NUM} de {PAGE_COUNT}', $font, 7.5, array( 0.48, 0.53, 0.58 ) );
			$bytes = (string) $d->output( array( 'compress' => 1 ) );
			return array( 'bytes' => $bytes, 'pages' => (int) $canvas->get_page_count() );
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'bxc_pdf_failed', 'No se pudo generar el PDF: ' . $e->getMessage() );
		}
	}
}
