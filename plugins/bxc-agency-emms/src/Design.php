<?php
namespace BXC\Emms;

defined( 'ABSPATH' ) || exit;

/**
 * Modelo del emailing: ajustes generales, filas, columnas y bloques (texto, imagen, botón, separador, espacio).
 * Todo lo que llega del editor pasa por sanitize(): tipos, rangos, colores y textos.
 */
final class Design {
	public const FONTS = array(
		'arial'     => 'Arial, Helvetica, sans-serif',
		'helvetica' => "'Helvetica Neue', Helvetica, Arial, sans-serif",
		'verdana'   => 'Verdana, Geneva, sans-serif',
		'tahoma'    => 'Tahoma, Geneva, sans-serif',
		'trebuchet' => "'Trebuchet MS', Helvetica, sans-serif",
		'georgia'   => "Georgia, 'Times New Roman', serif",
		'times'     => "'Times New Roman', Times, serif",
		'courier'   => "'Courier New', Courier, monospace",
	);
	public const BLOCKS     = array( 'text', 'image', 'button', 'divider', 'spacer' );
	public const MAX_ROWS   = 40;
	public const MAX_COLS   = 4;
	public const MAX_BLOCKS = 30;
	public const TEXT_TAGS  = array(
		'a'      => array( 'href' => true, 'title' => true ),
		'b'      => array(),
		'strong' => array(),
		'i'      => array(),
		'em'     => array(),
		'u'      => array(),
		'br'     => array(),
		'p'      => array(),
	);

	public static function defaults(): array {
		return array(
			'settings' => array(
				'width'       => 600,
				'bg_color'    => '#f1f4f8',
				'content_bg'  => '#ffffff',
				'font'        => 'arial',
				'text_color'  => '#1f2937',
				'link_color'  => '#2563eb',
				'font_size'   => 16,
				'line_height' => 1.5,
			),
			'rows'     => array(),
		);
	}

	public static function color( mixed $c, string $fallback = '' ): string {
		$c = strtolower( trim( (string) $c ) );
		if ( preg_match( '/^#([0-9a-f]{3})$/', $c, $m ) ) {
			$c = '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
		}
		return preg_match( '/^#[0-9a-f]{6}$/', $c ) ? $c : $fallback;
	}

	private static function int( mixed $v, int $min, int $max, int $def ): int {
		return is_numeric( $v ) ? max( $min, min( $max, (int) $v ) ) : $def;
	}

	private static function pad( mixed $v, array $def ): array {
		$v = is_array( $v ) ? array_values( $v ) : $def;
		$o = array();
		for ( $i = 0; $i < 4; $i++ ) {
			$o[] = self::int( $v[ $i ] ?? $def[ $i ], 0, 120, $def[ $i ] );
		}
		return $o;
	}

	private static function id( mixed $v ): string {
		$v = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $v ) );
		return '' !== $v && strlen( $v ) <= 16 ? $v : substr( md5( uniqid( '', true ) ), 0, 10 );
	}

	private static function align( mixed $v, string $def = 'left' ): string {
		return in_array( $v, array( 'left', 'center', 'right' ), true ) ? $v : $def;
	}

	/** Enlace de un elemento: '' (usa la URL general), 'none', http(s), mailto: o tel:. */
	public static function link( mixed $v ): string {
		$v = trim( (string) $v );
		if ( '' === $v || 'none' === $v ) {
			return $v;
		}
		if ( preg_match( '/^mailto:/i', $v ) ) {
			$addr = sanitize_email( substr( strtok( $v, '?' ), 7 ) );
			return $addr ? 'mailto:' . $addr : '';
		}
		if ( preg_match( '/^tel:/i', $v ) ) {
			$n = preg_replace( '/[^\d+]/', '', substr( $v, 4 ) );
			return strlen( $n ) >= 6 ? 'tel:' . $n : '';
		}
		if ( ! preg_match( '#^https?://#i', $v ) ) {
			return '';
		}
		$u = esc_url_raw( $v, array( 'http', 'https' ) );
		return mb_substr( $u, 0, 2000 );
	}

	/** Texto enriquecido limitado (negrita, cursiva, subrayado, párrafos, saltos y enlaces). */
	public static function text_html( mixed $v ): string {
		$html = wp_kses( mb_substr( (string) $v, 0, 20000 ), self::TEXT_TAGS, array( 'http', 'https', 'mailto', 'tel' ) );
		// Normaliza saltos del editor (div → p) ya eliminados por kses: conserva solo etiquetas permitidas.
		return trim( preg_replace( '/\s+\n/', "\n", $html ) );
	}

	public static function sanitize_block( mixed $b ): ?array {
		if ( ! is_array( $b ) || ! in_array( $b['type'] ?? '', self::BLOCKS, true ) ) {
			return null;
		}
		$t   = $b['type'];
		$out = array(
			'id'          => self::id( $b['id'] ?? '' ),
			'type'        => $t,
			'padding'     => self::pad( $b['padding'] ?? null, 'spacer' === $t ? array( 0, 0, 0, 0 ) : array( 10, 20, 10, 20 ) ),
			'bg_color'    => self::color( $b['bg_color'] ?? '' ),
			'hide_mobile' => ! empty( $b['hide_mobile'] ),
		);
		switch ( $t ) {
			case 'text':
				return $out + array(
					'html'        => self::text_html( $b['html'] ?? '' ),
					'font'        => isset( self::FONTS[ $b['font'] ?? '' ] ) ? $b['font'] : '',
					'size'        => self::int( $b['size'] ?? 0, 0, 72, 0 ),
					'color'       => self::color( $b['color'] ?? '' ),
					'align'       => self::align( $b['align'] ?? 'left' ),
					'line_height' => is_numeric( $b['line_height'] ?? null ) ? round( max( 1.0, min( 3.0, (float) $b['line_height'] ) ), 2 ) : 0,
					'link'        => self::link( $b['link'] ?? '' ),
					'utm_content' => sanitize_title( (string) ( $b['utm_content'] ?? '' ) ),
				);
			case 'image':
				return $out + array(
					'src'         => esc_url_raw( trim( (string) ( $b['src'] ?? '' ) ), array( 'http', 'https' ) ),
					'asset_id'    => absint( $b['asset_id'] ?? 0 ),
					'width'       => self::int( $b['width'] ?? 0, 0, 800, 0 ),
					'height'      => self::int( $b['height'] ?? 0, 0, 2000, 0 ),
					'alt'         => mb_substr( sanitize_text_field( (string) ( $b['alt'] ?? '' ) ), 0, 250 ),
					'link'        => self::link( $b['link'] ?? '' ),
					'align'       => self::align( $b['align'] ?? 'center', 'center' ),
					'fluid'       => ! isset( $b['fluid'] ) || ! empty( $b['fluid'] ),
					'utm_content' => sanitize_title( (string) ( $b['utm_content'] ?? '' ) ),
				);
			case 'button':
				return $out + array(
					'text'        => mb_substr( sanitize_text_field( (string) ( $b['text'] ?? 'Ver más' ) ), 0, 80 ) ?: 'Ver más',
					'link'        => self::link( $b['link'] ?? '' ),
					'bg'          => self::color( $b['bg'] ?? '', '#2563eb' ),
					'color'       => self::color( $b['color'] ?? '', '#ffffff' ),
					'radius'      => self::int( $b['radius'] ?? 6, 0, 40, 6 ),
					'size'        => self::int( $b['size'] ?? 16, 10, 32, 16 ),
					'align'       => self::align( $b['align'] ?? 'center', 'center' ),
					'full'        => ! empty( $b['full'] ),
					'btn_padding' => self::pad( $b['btn_padding'] ?? null, array( 12, 28, 12, 28 ) ),
					'utm_content' => sanitize_title( (string) ( $b['utm_content'] ?? '' ) ),
				);
			case 'divider':
				return $out + array(
					'color'     => self::color( $b['color'] ?? '', '#e5e7eb' ),
					'thickness' => self::int( $b['thickness'] ?? 1, 1, 10, 1 ),
					'width'     => self::int( $b['width'] ?? 100, 10, 100, 100 ),
					'align'     => self::align( $b['align'] ?? 'center', 'center' ),
				);
			case 'spacer':
				return $out + array( 'height' => self::int( $b['height'] ?? 24, 4, 300, 24 ) );
		}
		return null;
	}

	public static function sanitize( mixed $d ): array {
		$d   = is_array( $d ) ? $d : array();
		$def = self::defaults();
		$s   = is_array( $d['settings'] ?? null ) ? $d['settings'] : array();
		$set = array(
			'width'       => self::int( $s['width'] ?? 600, 480, 800, 600 ),
			'bg_color'    => self::color( $s['bg_color'] ?? '', $def['settings']['bg_color'] ),
			'content_bg'  => self::color( $s['content_bg'] ?? '', $def['settings']['content_bg'] ),
			'font'        => isset( self::FONTS[ $s['font'] ?? '' ] ) ? $s['font'] : 'arial',
			'text_color'  => self::color( $s['text_color'] ?? '', $def['settings']['text_color'] ),
			'link_color'  => self::color( $s['link_color'] ?? '', $def['settings']['link_color'] ),
			'font_size'   => self::int( $s['font_size'] ?? 16, 10, 32, 16 ),
			'line_height' => is_numeric( $s['line_height'] ?? null ) ? round( max( 1.0, min( 3.0, (float) $s['line_height'] ) ), 2 ) : 1.5,
		);
		$rows = array();
		foreach ( array_slice( is_array( $d['rows'] ?? null ) ? $d['rows'] : array(), 0, self::MAX_ROWS ) as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$cols = array();
			foreach ( array_slice( is_array( $r['columns'] ?? null ) ? $r['columns'] : array(), 0, self::MAX_COLS ) as $c ) {
				if ( ! is_array( $c ) ) {
					continue;
				}
				$blocks = array();
				foreach ( array_slice( is_array( $c['blocks'] ?? null ) ? $c['blocks'] : array(), 0, self::MAX_BLOCKS ) as $b ) {
					$sb = self::sanitize_block( $b );
					if ( $sb ) {
						$blocks[] = $sb;
					}
				}
				$cols[] = array(
					'id'       => self::id( $c['id'] ?? '' ),
					'width'    => is_numeric( $c['width'] ?? null ) ? max( 5, min( 100, (float) $c['width'] ) ) : 0,
					'bg_color' => self::color( $c['bg_color'] ?? '' ),
					'padding'  => self::pad( $c['padding'] ?? null, array( 0, 0, 0, 0 ) ),
					'valign'   => in_array( $c['valign'] ?? '', array( 'top', 'middle', 'bottom' ), true ) ? $c['valign'] : 'top',
					'height'   => self::int( $c['height'] ?? 0, 0, 1500, 0 ),
					'blocks'   => $blocks,
				);
			}
			if ( ! $cols ) {
				$cols[] = array( 'id' => self::id( '' ), 'width' => 100, 'bg_color' => '', 'padding' => array( 0, 0, 0, 0 ), 'valign' => 'top', 'height' => 0, 'blocks' => array() );
			}
			// Anchos: completa los no indicados y normaliza a 100 %.
			$given = array_sum( array_column( $cols, 'width' ) );
			$empty = count( array_filter( $cols, static fn( $c ) => ! $c['width'] ) );
			foreach ( $cols as &$c ) {
				if ( ! $c['width'] ) {
					$c['width'] = $empty ? max( 5, ( 100 - min( 95, $given ) ) / $empty ) : 0;
				}
			}
			unset( $c );
			$sum = array_sum( array_column( $cols, 'width' ) ) ?: 100;
			foreach ( $cols as &$c ) {
				$c['width'] = round( $c['width'] * 100 / $sum, 2 );
			}
			unset( $c );
			$rows[] = array(
				'id'           => self::id( $r['id'] ?? '' ),
				'bg_color'     => self::color( $r['bg_color'] ?? '' ),
				'padding'      => self::pad( $r['padding'] ?? null, array( 0, 0, 0, 0 ) ),
				'height'       => self::int( $r['height'] ?? 0, 0, 1500, 0 ),
				'stack_mobile' => ! isset( $r['stack_mobile'] ) || ! empty( $r['stack_mobile'] ),
				'columns'      => $cols,
			);
		}
		return array( 'settings' => $set, 'rows' => $rows );
	}

	/** Recorre todos los bloques. @return \Generator<array> */
	public static function blocks( array $design ): \Generator {
		foreach ( $design['rows'] as $r ) {
			foreach ( $r['columns'] as $c ) {
				foreach ( $c['blocks'] as $b ) {
					yield $b;
				}
			}
		}
	}
}
