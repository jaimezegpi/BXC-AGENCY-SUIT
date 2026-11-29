<?php
namespace BXC\Reports;

defined( 'ABSPATH' ) || exit;

/** Imágenes de ASSETS como data-URI (PNG/JPEG/GIF), reducidas a 1600 px. Respeta permisos del usuario. */
final class Images {
	private const MIMES = array( 'image/png', 'image/jpeg', 'image/gif' );
	private const MAX   = 3145728;

	public static function from_asset( int $asset_id, int $user_id, int $max_px = 1600 ): string {
		if ( ! $asset_id || ! bxc_core()->modules()->is_active( 'assets' ) || ! user_can( $user_id, 'bxc_assets_view' ) ) {
			return '';
		}
		$a = \BXC\Assets\Module::type()->get( $asset_id );
		if ( ! $a || 'archived' === $a['status'] || ! (int) $a['media_id'] ) {
			return '';
		}
		return self::from_media( (int) $a['media_id'], $max_px );
	}

	public static function from_media( int $media_id, int $max_px = 1600 ): string {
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

	/** Logotipo: el elegido en la marca o el activo «Logotipo» más reciente del cliente. */
	public static function logo( array $branding, int $client_id, int $user_id ): string {
		if ( ! empty( $branding['logo_asset_id'] ) ) {
			return self::from_asset( (int) $branding['logo_asset_id'], $user_id, 600 );
		}
		if ( ! $client_id || ! bxc_core()->modules()->is_active( 'assets' ) || ! user_can( $user_id, 'bxc_assets_view' ) ) {
			return '';
		}
		[ $items ] = \BXC\Assets\Module::type()->query( array( 'client_id' => $client_id, 'meta' => array( array( 'key' => '_bxc_asset_kind', 'value' => 'logo' ) ) ), 1, 0 );
		return $items ? self::from_media( (int) $items[0]['media_id'], 600 ) : '';
	}
}
