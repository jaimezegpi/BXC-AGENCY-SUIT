<?php
namespace BXC\Emms;

defined( 'ABSPATH' ) || exit;

/**
 * Miniatura esquemática del emailing (GD, sin servicios externos): respeta colores, anchos de columna,
 * imágenes locales de la biblioteca (o marcadores), botones y bloques de texto.
 */
final class Thumbnail {
	public const WIDTH  = 320;
	public const HEIGHT = 420;

	private static function col( $im, string $hex, int $alpha = 0 ): int {
		[ $r, $g, $b ] = sscanf( $hex ?: '#ffffff', '#%02x%02x%02x' );
		return imagecolorallocatealpha( $im, (int) $r, (int) $g, (int) $b, $alpha );
	}

	/** Altura estimada (px de diseño) de un bloque. */
	private static function block_height( array $b, int $w, array $s, ?array $img ): int {
		$p = $b['padding'][0] + $b['padding'][2];
		switch ( $b['type'] ) {
			case 'text':
				$size  = $b['size'] ?: $s['font_size'];
				$lh    = $size * ( $b['line_height'] ?: $s['line_height'] );
				$plain = trim( html_entity_decode( wp_strip_all_tags( str_replace( array( '<br>', '<br />', '</p>' ), "\n", $b['html'] ) ) ) );
				$lines = 0;
				foreach ( explode( "\n", $plain ?: ' ' ) as $ln ) {
					$lines += max( 1, (int) ceil( mb_strlen( $ln ) * $size * 0.52 / max( 40, $w - $b['padding'][1] - $b['padding'][3] ) ) );
				}
				return (int) ( $p + $lines * $lh );
			case 'image':
				$iw = $b['width'] ? min( $b['width'], $w ) : $w - $b['padding'][1] - $b['padding'][3];
				if ( $b['width'] && $b['height'] ) {
					return (int) ( $p + $b['height'] * $iw / $b['width'] );
				}
				if ( $img ) {
					return (int) ( $p + $img[1] * $iw / max( 1, $img[0] ) );
				}
				return (int) ( $p + $iw * 0.5 );
			case 'button':
				return $p + (int) round( $b['size'] * 1.25 ) + $b['btn_padding'][0] + $b['btn_padding'][2];
			case 'divider':
				return $p + $b['thickness'];
			case 'spacer':
				return $b['height'];
		}
		return 0;
	}

	private static function local_image( array $b ): ?string {
		if ( $b['type'] !== 'image' || ! $b['asset_id'] || ! bxc_core()->modules()->is_active( 'assets' ) ) {
			return null;
		}
		$path = bxc_core_service( 'assets.service' )->path( (int) $b['asset_id'] );
		return $path && is_readable( $path ) ? $path : null;
	}

	/** PNG binario. */
	public static function render( array $design ): string {
		$s     = $design['settings'];
		$W     = (int) $s['width'];
		$scale = ( self::WIDTH - 20 ) / $W;
		$im    = imagecreatetruecolor( self::WIDTH, self::HEIGHT );
		imagefilledrectangle( $im, 0, 0, self::WIDTH, self::HEIGHT, self::col( $im, $s['bg_color'] ) );
		$x0 = 10;
		$y  = 10.0;
		imagefilledrectangle( $im, $x0, 10, $x0 + (int) ( $W * $scale ) - 1, self::HEIGHT, self::col( $im, $s['content_bg'] ) );
		$cache = array();
		foreach ( $design['rows'] as $r ) {
			if ( $y > self::HEIGHT ) {
				break;
			}
			$inner = $W - $r['padding'][1] - $r['padding'][3];
			// Altura de la fila = columna más alta.
			$heights = array();
			$cx      = $r['padding'][3];
			$layout  = array();
			foreach ( $r['columns'] as $c ) {
				$cw    = (int) floor( $inner * $c['width'] / 100 );
				$cin   = $cw - $c['padding'][1] - $c['padding'][3];
				$h     = $c['padding'][0] + $c['padding'][2];
				$items = array();
				foreach ( $c['blocks'] as $b ) {
					$path = self::local_image( $b );
					$info = $path ? ( $cache[ $path ] ??= @getimagesize( $path ) ) : null; // phpcs:ignore
					$bh   = self::block_height( $b, $cin, $s, $info ?: null );
					$items[] = array( $b, $h, $bh, $path );
					$h      += $bh;
				}
				$heights[] = max( $h, $c['height'] );
				$layout[]  = array( $c, $cx, $cw, $cin, $items );
				$cx       += $cw;
			}
			$rh = max( $r['height'], $r['padding'][0] + $r['padding'][2] + ( $heights ? max( $heights ) : 0 ), 8 );
			if ( $r['bg_color'] ) {
				imagefilledrectangle( $im, $x0, (int) $y, $x0 + (int) ( $W * $scale ) - 1, (int) ( $y + $rh * $scale ), self::col( $im, $r['bg_color'] ) );
			}
			foreach ( $layout as [ $c, $cx, $cw, $cin, $items ] ) {
				$top = $y + $r['padding'][0] * $scale;
				$lft = $x0 + $cx * $scale;
				if ( $c['bg_color'] ) {
					imagefilledrectangle( $im, (int) $lft, (int) $top, (int) ( $lft + $cw * $scale ) - 1, (int) ( $top + max( $heights ) * $scale ), self::col( $im, $c['bg_color'] ) );
				}
				foreach ( $items as [ $b, $off, $bh, $path ] ) {
					$bx = $lft + ( $c['padding'][3] + $b['padding'][3] ) * $scale;
					$by = $top + ( $off + $b['padding'][0] ) * $scale;
					$bw = ( $cin - $b['padding'][1] - $b['padding'][3] ) * $scale;
					$ih = ( $bh - $b['padding'][0] - $b['padding'][2] ) * $scale;
					if ( $b['bg_color'] ) {
						imagefilledrectangle( $im, (int) ( $lft + $c['padding'][3] * $scale ), (int) ( $top + $off * $scale ), (int) ( $lft + ( $c['padding'][3] + $cin ) * $scale ), (int) ( $top + ( $off + $bh ) * $scale ), self::col( $im, $b['bg_color'] ) );
					}
					switch ( $b['type'] ) {
						case 'text':
							$size = ( $b['size'] ?: $s['font_size'] ) * $scale;
							$lh   = ( $b['size'] ?: $s['font_size'] ) * ( $b['line_height'] ?: $s['line_height'] ) * $scale;
							$tc   = self::col( $im, $b['color'] ?: $s['text_color'], 70 );
							$n    = max( 1, (int) round( $ih / max( 1, $lh ) ) );
							for ( $i = 0; $i < $n; $i++ ) {
								$lw = $i === $n - 1 && $n > 1 ? $bw * 0.6 : $bw * ( 0.92 - ( $i % 3 ) * 0.06 );
								$lx = 'center' === $b['align'] ? $bx + ( $bw - $lw ) / 2 : ( 'right' === $b['align'] ? $bx + $bw - $lw : $bx );
								$ty = $by + $i * $lh + ( $lh - $size * 0.6 ) / 2;
								imagefilledrectangle( $im, (int) $lx, (int) $ty, (int) ( $lx + $lw ), (int) ( $ty + max( 1, $size * 0.55 ) ), $tc );
							}
							break;
						case 'image':
							$iw = ( $b['width'] ? min( $b['width'], $cin - $b['padding'][1] - $b['padding'][3] ) : $cin - $b['padding'][1] - $b['padding'][3] ) * $scale;
							$ix = 'center' === $b['align'] ? $bx + ( $bw - $iw ) / 2 : ( 'right' === $b['align'] ? $bx + $bw - $iw : $bx );
							$src = $path ? @imagecreatefromstring( (string) file_get_contents( $path ) ) : false; // phpcs:ignore
							if ( $src ) {
								imagecopyresampled( $im, $src, (int) $ix, (int) $by, 0, 0, max( 1, (int) $iw ), max( 1, (int) $ih ), imagesx( $src ), imagesy( $src ) );
								imagedestroy( $src );
							} else {
								imagefilledrectangle( $im, (int) $ix, (int) $by, (int) ( $ix + $iw ), (int) ( $by + $ih ), self::col( $im, '#cbd5e1' ) );
								$cxm = $ix + $iw / 2;
								$cym = $by + $ih / 2;
								imagefilledpolygon( $im, array( (int) ( $cxm - 10 ), (int) ( $cym + 6 ), (int) $cxm, (int) ( $cym - 6 ), (int) ( $cxm + 10 ), (int) ( $cym + 6 ) ), self::col( $im, '#94a3b8' ) );
							}
							break;
						case 'button':
							$btw = $b['full'] ? $bw : min( $bw, ( mb_strlen( $b['text'] ) * $b['size'] * 0.62 + $b['btn_padding'][1] + $b['btn_padding'][3] ) * $scale );
							$btx = 'center' === $b['align'] ? $bx + ( $bw - $btw ) / 2 : ( 'right' === $b['align'] ? $bx + $bw - $btw : $bx );
							imagefilledrectangle( $im, (int) $btx, (int) $by, (int) ( $btx + $btw ), (int) ( $by + $ih ), self::col( $im, $b['bg'] ) );
							$tw = $btw * 0.5;
							imagefilledrectangle( $im, (int) ( $btx + ( $btw - $tw ) / 2 ), (int) ( $by + $ih / 2 - 1 ), (int) ( $btx + ( $btw + $tw ) / 2 ), (int) ( $by + $ih / 2 + 1 ), self::col( $im, $b['color'], 30 ) );
							break;
						case 'divider':
							$dw = $bw * $b['width'] / 100;
							$dx = 'center' === $b['align'] ? $bx + ( $bw - $dw ) / 2 : ( 'right' === $b['align'] ? $bx + $bw - $dw : $bx );
							imagefilledrectangle( $im, (int) $dx, (int) $by, (int) ( $dx + $dw ), (int) ( $by + max( 1, $b['thickness'] * $scale ) ), self::col( $im, $b['color'] ) );
							break;
					}
				}
			}
			$y += $rh * $scale;
		}
		// Recorta al alto real del contenido (mín. 160 px).
		$h = (int) max( 160, min( self::HEIGHT, ceil( $y ) + 10 ) );
		if ( $h < self::HEIGHT ) {
			$crop = imagecrop( $im, array( 'x' => 0, 'y' => 0, 'width' => self::WIDTH, 'height' => $h ) );
			if ( $crop ) {
				imagedestroy( $im );
				$im = $crop;
				imagefilledrectangle( $im, 0, $h - 10, self::WIDTH, $h, self::col( $im, $s['bg_color'] ) );
			}
		}
		ob_start();
		imagepng( $im, null, 7 );
		imagedestroy( $im );
		return (string) ob_get_clean();
	}
}
