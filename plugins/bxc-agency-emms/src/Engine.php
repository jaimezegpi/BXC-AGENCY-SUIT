<?php
namespace BXC\Emms;

defined( 'ABSPATH' ) || exit;

/**
 * Motor HTML de email: maquetación con tablas, CSS en línea, anchos explícitos, imágenes display:block,
 * condicionales MSO para Outlook (DPI, botones VML, tablas fantasma) y apilado responsive por media query.
 * Sin flexbox, grid ni JavaScript.
 */
final class Engine {
	/** @var array{general:string,utm:array,custom:array,campaign_id:int,inherit:bool,title:string,preheader:string,preview:bool} */
	private array $ctx;
	/** @var list<string> */
	private array $warnings = array();
	/** @var array<string,string> caché de URLs compuestas */
	private array $links = array();
	/** @var list<array{src:string,asset_id:int,media_id:int}> */
	private array $images = array();

	public function __construct( array $ctx = array() ) {
		$this->ctx = array_merge(
			array( 'general' => '', 'utm' => array(), 'custom' => array(), 'campaign_id' => 0, 'inherit' => true, 'title' => '', 'preheader' => '', 'preview' => false ),
			$ctx
		);
	}

	public function warnings(): array {
		return array_values( array_unique( $this->warnings ) );
	}

	/** Imágenes utilizadas (para exportación y miniatura). */
	public function images(): array {
		return $this->images;
	}

	private static function e( string $v ): string {
		return htmlspecialchars( $v, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	private static function padcss( array $p ): string {
		return sprintf( 'padding:%dpx %dpx %dpx %dpx;', $p[0], $p[1], $p[2], $p[3] );
	}

	/**
	 * Destino final de un elemento: vacío → URL general; http(s) → se marcan las UTM del emailing
	 * (con herencia de campaña); mailto/tel sin cambios; 'none' → sin enlace.
	 */
	public function resolve_link( string $link, string $utm_content = '' ): string {
		if ( 'none' === $link ) {
			return '';
		}
		if ( '' === $link || '#' === $link ) {
			$link = (string) $this->ctx['general'];
			if ( '' === $link ) {
				return '';
			}
			if ( '' === $utm_content ) {
				return $link;
			}
		}
		if ( preg_match( '/^(mailto|tel):/i', $link ) ) {
			return $link;
		}
		$key = $link . '|' . $utm_content;
		if ( isset( $this->links[ $key ] ) ) {
			return $this->links[ $key ];
		}
		$utm = (array) $this->ctx['utm'];
		if ( '' !== $utm_content ) {
			$utm['utm_content'] = $utm_content;
		}
		$res = bxc_core_service( 'utm' )->compose( $link, $utm, (array) $this->ctx['custom'], (int) $this->ctx['campaign_id'], (bool) $this->ctx['inherit'] );
		if ( is_wp_error( $res ) ) {
			$this->warnings[] = 'Enlace no válido omitido: ' . mb_substr( $link, 0, 80 );
			return $this->links[ $key ] = '';
		}
		return $this->links[ $key ] = $res['url'];
	}

	/** URL de una imagen: recurso de ASSETS (debe ser público) o URL externa. */
	private function image_src( array $b ): string {
		if ( $b['asset_id'] && bxc_core()->modules()->is_active( 'assets' ) ) {
			$a = bxc_core_service( 'assets.service' )->get( (int) $b['asset_id'] );
			if ( $a ) {
				if ( ! $a['public'] ) {
					$this->warnings[] = 'La imagen «' . $a['name'] . '» no está compartida públicamente: no se verá en los clientes de correo.';
				}
				$this->images[] = array( 'src' => (string) $a['url'], 'asset_id' => (int) $b['asset_id'], 'media_id' => (int) $a['media_id'], 'name' => (string) $a['name'] );
				return (string) $a['url'];
			}
			$this->warnings[] = 'Una imagen de la biblioteca ya no existe.';
		}
		if ( '' !== $b['src'] ) {
			$this->images[] = array( 'src' => $b['src'], 'asset_id' => 0, 'media_id' => 0 );
		}
		return $b['src'];
	}

	private function attr_id( string $id ): string {
		return $this->ctx['preview'] ? ' data-bx-id="' . self::e( $id ) . '"' : '';
	}

	/** Procesa enlaces dentro del texto: destino, UTM, estilo en línea y target. */
	private function text_links( string $html, string $color, string $utm_content ): string {
		return (string) preg_replace_callback(
			'/<a\s([^>]*)>/i',
			function ( $m ) use ( $color, $utm_content ) {
				$href = '';
				if ( preg_match( '/href\s*=\s*"([^"]*)"/i', $m[1], $h ) || preg_match( "/href\s*=\s*'([^']*)'/i", $m[1], $h ) ) {
					$href = html_entity_decode( $h[1], ENT_QUOTES, 'UTF-8' );
				}
				$link = Design::link( $href );
				// Un destino no admitido (p. ej. javascript:) se anula; solo un enlace vacío o «#» usa la URL general.
				if ( '' === $link && '' !== trim( $href ) && '#' !== trim( $href ) ) {
					$link = 'none';
				}
				$url = $this->resolve_link( $link, $utm_content );
				return '' === $url
					? '<a style="color:' . $color . ';text-decoration:underline;">'
					: '<a href="' . self::e( $url ) . '" target="_blank" rel="noopener" style="color:' . $color . ';text-decoration:underline;">';
			},
			$html
		);
	}

	private function block( array $b, int $inner, array $s ): string {
		$font = Design::FONTS[ $s['font'] ];
		$cls  = $b['hide_mobile'] ? ' class="bx-hide-m"' : '';
		$bg   = $b['bg_color'] ? 'background-color:' . $b['bg_color'] . ';' : '';
		$w    = max( 20, $inner - $b['padding'][1] - $b['padding'][3] );
		$open = '<tr' . $cls . '><td' . $this->attr_id( $b['id'] ) . ' style="' . self::padcss( $b['padding'] ) . $bg;
		switch ( $b['type'] ) {
			case 'text':
				$size  = $b['size'] ?: $s['font_size'];
				$lh    = $b['line_height'] ?: $s['line_height'];
				$color = $b['color'] ?: $s['text_color'];
				$ff    = $b['font'] ? Design::FONTS[ $b['font'] ] : $font;
				$html  = '' !== trim( $b['html'] ) ? $b['html'] : ( $this->ctx['preview'] ? '<span style="opacity:.5">Texto…</span>' : '' );
				$html  = preg_replace( '#<p>\s*</p>#i', '', $html );
				$html  = preg_replace( '#<p>#i', '<p style="margin:0 0 ' . (int) round( $size * 0.75 ) . 'px 0;">', $html );
				$html  = preg_replace( '#(<p[^>]*>)((?:(?!</p>).)*)</p>\s*$#is', '<p style="margin:0;">$2</p>', $html );
				$html  = $this->text_links( $html, $s['link_color'], $b['utm_content'] );
				$inner_html = $html;
				if ( '' !== $b['link'] && 'none' !== $b['link'] ) {
					$url = $this->resolve_link( $b['link'], $b['utm_content'] );
					if ( $url ) {
						$inner_html = '<a href="' . self::e( $url ) . '" target="_blank" rel="noopener" style="color:' . $color . ';text-decoration:none;">' . $html . '</a>';
					}
				}
				return $open . 'font-family:' . self::e( $ff ) . ';font-size:' . $size . 'px;line-height:' . (int) round( $size * $lh ) . 'px;mso-line-height-rule:exactly;color:' . $color . ';text-align:' . $b['align'] . ';" align="' . $b['align'] . '">' . $inner_html . '</td></tr>';

			case 'image':
				$src = $this->image_src( $b );
				$iw  = $b['width'] ? min( $b['width'], $w ) : $w;
				$ih  = $b['width'] && $b['height'] ? (int) round( $b['height'] * $iw / $b['width'] ) : 0;
				if ( '' === $src ) {
					if ( $this->ctx['preview'] ) {
						return $open . '" align="' . $b['align'] . '"><table role="presentation" cellpadding="0" cellspacing="0" border="0" width="' . $iw . '" class="bx-fluid" style="width:' . $iw . 'px;max-width:100%;"><tr><td height="120" style="height:120px;background-color:#e5e7eb;color:#6b7280;font-family:Arial,sans-serif;font-size:13px;text-align:center;">Imagen</td></tr></table></td></tr>';
					}
					$this->warnings[] = 'Bloque de imagen sin archivo: se omite.';
					return '';
				}
				if ( '' === $b['alt'] ) {
					$this->warnings[] = 'Imagen sin texto alternativo.';
				}
				$margin = 'center' === $b['align'] ? 'margin:0 auto;' : ( 'right' === $b['align'] ? 'margin:0 0 0 auto;' : '' );
				$img    = '<img src="' . self::e( $src ) . '" width="' . $iw . '"' . ( $ih ? ' height="' . $ih . '"' : '' ) . ' alt="' . self::e( $b['alt'] ) . '"' . ( $b['fluid'] ? ' class="bx-fluid"' : '' )
					. ' style="display:block;border:0;outline:none;text-decoration:none;-ms-interpolation-mode:bicubic;width:' . $iw . 'px;max-width:100%;height:auto;' . $margin . 'color:' . $s['text_color'] . ';font-family:' . self::e( $font ) . ';font-size:13px;">';
				$url = $this->resolve_link( $b['link'], $b['utm_content'] );
				if ( $url ) {
					$img = '<a href="' . self::e( $url ) . '" target="_blank" rel="noopener" style="text-decoration:none;">' . $img . '</a>';
				}
				return $open . 'font-size:0;line-height:0;" align="' . $b['align'] . '">' . $img . '</td></tr>';

			case 'button':
				$url  = $this->resolve_link( $b['link'], $b['utm_content'] );
				$href = $url ?: '#';
				if ( ! $url ) {
					$this->warnings[] = 'Botón «' . $b['text'] . '» sin destino (indique la URL general o un enlace propio).';
				}
				$bp     = $b['btn_padding'];
				$lh     = (int) round( $b['size'] * 1.25 );
				$bw     = $b['full'] ? $w : (int) min( $w, max( 80, round( mb_strlen( $b['text'] ) * $b['size'] * 0.62 ) + $bp[1] + $bp[3] ) );
				$bh     = $lh + $bp[0] + $bp[2];
				$arc    = $bh ? min( 50, (int) round( $b['radius'] * 100 / $bh ) ) : 0;
				$vml    = '<!--[if mso]><v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" xmlns:w="urn:schemas-microsoft-com:office:word" href="' . self::e( $href ) . '" style="height:' . $bh . 'px;v-text-anchor:middle;width:' . $bw . 'px;" arcsize="' . $arc . '%" stroke="f" fillcolor="' . $b['bg'] . '"><w:anchorlock/><center style="color:' . $b['color'] . ';font-family:' . self::e( $font ) . ';font-size:' . $b['size'] . 'px;font-weight:bold;">' . self::e( $b['text'] ) . '</center></v:roundrect><![endif]-->';
				$a      = '<!--[if !mso]><!-- --><a href="' . self::e( $href ) . '" target="_blank" rel="noopener" style="background-color:' . $b['bg'] . ';border-radius:' . $b['radius'] . 'px;color:' . $b['color'] . ';display:' . ( $b['full'] ? 'block' : 'inline-block' ) . ';font-family:' . self::e( $font ) . ';font-size:' . $b['size'] . 'px;font-weight:bold;line-height:' . $lh . 'px;' . self::padcss( $bp ) . 'text-align:center;text-decoration:none;-webkit-text-size-adjust:none;mso-hide:all;">' . self::e( $b['text'] ) . '</a><!--<![endif]-->';
				return $open . '" align="' . $b['align'] . '">' . $vml . $a . '</td></tr>';

			case 'divider':
				$dw = (int) round( $w * $b['width'] / 100 );
				return $open . '" align="' . $b['align'] . '"><table role="presentation" cellpadding="0" cellspacing="0" border="0" width="' . $dw . '" style="width:' . $dw . 'px;max-width:100%;"><tr><td height="' . $b['thickness'] . '" style="height:' . $b['thickness'] . 'px;line-height:' . $b['thickness'] . 'px;font-size:' . $b['thickness'] . 'px;background-color:' . $b['color'] . ';">&nbsp;</td></tr></table></td></tr>';

			case 'spacer':
				return $open . 'height:' . $b['height'] . 'px;line-height:' . $b['height'] . 'px;font-size:' . $b['height'] . 'px;" height="' . $b['height'] . '">&nbsp;</td></tr>';
		}
		return '';
	}

	private function row( array $r, array $s ): string {
		$W     = (int) $s['width'];
		$inner = $W - $r['padding'][1] - $r['padding'][3];
		$cols  = '';
		$n     = count( $r['columns'] );
		$used  = 0;
		foreach ( $r['columns'] as $i => $c ) {
			// Anchos en píxeles enteros que suman exactamente el ancho interior.
			$cw    = $i === $n - 1 ? $inner - $used : (int) floor( $inner * $c['width'] / 100 );
			$used += $cw;
			$cin   = $cw - $c['padding'][1] - $c['padding'][3];
			$body  = '';
			foreach ( $c['blocks'] as $b ) {
				$body .= $this->block( $b, $cin, $s );
			}
			if ( '' === $body ) {
				$body = '<tr><td style="font-size:0;line-height:0;">' . ( $this->ctx['preview'] ? '<div style="height:48px;line-height:48px;font-size:12px;color:#9ca3af;text-align:center;font-family:Arial,sans-serif;border:1px dashed #cbd5e1;">Columna vacía</div>' : '&nbsp;' ) . '</td></tr>';
			}
			$cls   = $r['stack_mobile'] && $n > 1 ? ' class="bx-col"' : '';
			$cols .= '<td' . $cls . $this->attr_id( $c['id'] ) . ' width="' . $cw . '" valign="' . $c['valign'] . '"' . ( $c['height'] ? ' height="' . $c['height'] . '"' : '' )
				. ' style="width:' . $cw . 'px;' . ( $c['height'] ? 'height:' . $c['height'] . 'px;' : '' ) . 'vertical-align:' . $c['valign'] . ';' . self::padcss( $c['padding'] ) . ( $c['bg_color'] ? 'background-color:' . $c['bg_color'] . ';' : '' ) . '">'
				. '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;">' . $body . '</table></td>';
		}
		$bg = $r['bg_color'] ?: '';
		return '<tr><td' . $this->attr_id( $r['id'] ) . ( $r['height'] ? ' height="' . $r['height'] . '"' : '' ) . ' style="' . self::padcss( $r['padding'] ) . ( $bg ? 'background-color:' . $bg . ';' : '' ) . ( $r['height'] ? 'height:' . $r['height'] . 'px;' : '' ) . '"' . ( $bg ? ' bgcolor="' . $bg . '"' : '' ) . '>'
			. '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="' . $inner . '" class="bx-full" style="width:' . $inner . 'px;"><tr>' . $cols . '</tr></table></td></tr>';
	}

	/** HTML final completo. */
	public function render( array $design ): string {
		$this->warnings = array();
		$this->images   = array();
		$s     = $design['settings'];
		$W     = (int) $s['width'];
		$font  = Design::FONTS[ $s['font'] ];
		$title = self::e( (string) $this->ctx['title'] );
		$rows  = '';
		foreach ( $design['rows'] as $r ) {
			$rows .= $this->row( $r, $s );
		}
		if ( '' === $rows ) {
			$rows = '<tr><td style="padding:40px;font-family:' . self::e( $font ) . ';font-size:14px;color:#9ca3af;text-align:center;">' . ( $this->ctx['preview'] ? 'Agregue una fila para comenzar.' : '&nbsp;' ) . '</td></tr>';
		}
		$pre = '';
		if ( '' !== (string) $this->ctx['preheader'] ) {
			// Texto de vista previa oculto + relleno para que el cliente no muestre el contenido siguiente.
			$pre = '<div style="display:none;font-size:1px;color:' . $s['bg_color'] . ';line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;">' . self::e( (string) $this->ctx['preheader'] ) . str_repeat( '&#847;&zwnj;&nbsp;', 40 ) . '</div>';
		}
		$css = '@media only screen and (max-width:' . ( $W + 20 ) . 'px){'
			. '.bx-wrap{width:100%!important;max-width:100%!important;}'
			. '.bx-full{width:100%!important;}'
			. '.bx-col{display:block!important;width:100%!important;max-width:100%!important;box-sizing:border-box;}'
			. '.bx-fluid{width:100%!important;max-width:100%!important;height:auto!important;}'
			. '.bx-hide-m{display:none!important;max-height:0!important;overflow:hidden!important;mso-hide:all!important;}'
			. '}'
			. 'body,table,td,a{-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%;}table,td{mso-table-lspace:0pt;mso-table-rspace:0pt;}img{-ms-interpolation-mode:bicubic;}'
			. 'a[x-apple-data-detectors]{color:inherit!important;text-decoration:none!important;font-size:inherit!important;font-family:inherit!important;font-weight:inherit!important;line-height:inherit!important;}'
			. ( $this->ctx['preview'] ? '[data-bx-id]{cursor:pointer;}[data-bx-sel]{outline:2px solid #2563eb!important;outline-offset:-2px;}[data-bx-hover]{outline:1px dashed #60a5fa;outline-offset:-1px;}' : '' );

		return '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">'
			. "\n" . '<html xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office" lang="es">'
			. '<head><meta http-equiv="Content-Type" content="text/html; charset=UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta http-equiv="X-UA-Compatible" content="IE=edge"><meta name="x-apple-disable-message-reformatting"><meta name="format-detection" content="telephone=no,address=no,email=no,date=no,url=no">'
			. '<title>' . $title . '</title>'
			. '<!--[if mso]><noscript><xml><o:OfficeDocumentSettings><o:AllowPNG/><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript><![endif]-->'
			. '<style type="text/css">' . $css . '</style></head>'
			. '<body style="margin:0;padding:0;width:100%;background-color:' . $s['bg_color'] . ';">'
			. $pre
			. '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" bgcolor="' . $s['bg_color'] . '" style="width:100%;background-color:' . $s['bg_color'] . ';"><tr><td align="center" valign="top" style="padding:0;">'
			. '<!--[if mso]><table role="presentation" cellpadding="0" cellspacing="0" border="0" width="' . $W . '" align="center"><tr><td><![endif]-->'
			. '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="' . $W . '" align="center" class="bx-wrap" bgcolor="' . $s['content_bg'] . '" style="width:' . $W . 'px;max-width:' . $W . 'px;margin:0 auto;background-color:' . $s['content_bg'] . ';font-family:' . self::e( $font ) . ';">'
			. $rows
			. '</table>'
			. '<!--[if mso]></td></tr></table><![endif]-->'
			. '</td></tr></table></body></html>';
	}
}
