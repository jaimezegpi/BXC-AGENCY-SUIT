<?php
namespace BXC\Reports;

defined( 'ABSPATH' ) || exit;

/** Imágenes subidas al informe (gestión multimedia del Core) como data-URI (PNG/JPEG/GIF), reducidas a 1600 px. */
final class Images {
	private const MIMES = array( 'image/png', 'image/jpeg', 'image/gif' );
	private const MAX   = 3145728;

	/** Solo archivos de REPORTS (o de la antigua biblioteca ASSETS, en informes anteriores a 1.1.0). */
	public static function from_media( int $media_id, int $max_px = 1600 ): string {
		$m = $media_id ? bxc_core_service( 'media' )->get( $media_id ) : null;
		if ( ! $m || ! in_array( $m['module'], array( Module::ID, 'assets' ), true ) ) {
			return '';
		}
		$path = bxc_core_service( 'media' )->path( $media_id );
		if ( ! $path || ! is_readable( $path ) ) {
			return '';
		}
		$info = @getimagesize( $path ); // phpcs:ignore
		if ( ! $info || ! in_array( $info['mime'], self::MIMES, true ) ) {
			return '';
		}
		$mime  = $info['mime'];
		$bytes = '';
		if ( $info[0] > $max_px || $info[1] > $max_px || filesize( $path ) > self::MAX ) {
			$ed = wp_get_image_editor( $path );
			if ( ! is_wp_error( $ed ) ) {
				$ed->resize( $max_px, $max_px, false );
				$tmp = wp_tempnam( 'bxc-rep-img' );
				$out = $ed->save( $tmp, 'image/gif' === $mime ? 'image/png' : $mime );
				if ( ! is_wp_error( $out ) && is_readable( $out['path'] ) ) {
					$bytes = (string) file_get_contents( $out['path'] ); // phpcs:ignore
					$mime  = $out['mime-type'];
					wp_delete_file( $out['path'] );
				}
				if ( file_exists( $tmp ) ) {
					wp_delete_file( $tmp );
				}
			}
		}
		if ( '' === $bytes ) {
			$bytes = (string) file_get_contents( $path ); // phpcs:ignore
		}
		if ( '' === $bytes || strlen( $bytes ) > self::MAX ) {
			return '';
		}
		return 'data:' . $mime . ';base64,' . base64_encode( $bytes ); // phpcs:ignore
	}

	/** Logotipo elegido en la marca del informe. */
	public static function logo( array $branding ): string {
		return empty( $branding['logo_media_id'] ) ? '' : self::from_media( (int) $branding['logo_media_id'], 600 );
	}
}
