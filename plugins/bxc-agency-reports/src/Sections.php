<?php
namespace BXC\Reports;

defined( 'ABSPATH' ) || exit;

/** Validación de la estructura del informe (secciones) y de la marca. */
final class Sections {
	public const TYPES    = array(
		'summary'     => 'Resumen ejecutivo automático',
		'data'        => 'Datos de un módulo',
		'text'        => 'Texto',
		'image'       => 'Imagen',
		'conclusions' => 'Conclusiones',
		'pagebreak'   => 'Salto de página',
	);
	public const DISPLAYS = array( 'all', 'kpis', 'chart', 'table' );
	public const MAX      = 40;

	/** Etiquetas permitidas en textos libres (también válidas para dompdf). */
	public static function allowed_html(): array {
		return array(
			'p'          => array(),
			'br'         => array(),
			'strong'     => array(),
			'b'          => array(),
			'em'         => array(),
			'i'          => array(),
			'u'          => array(),
			'ul'         => array(),
			'ol'         => array(),
			'li'         => array(),
			'h3'         => array(),
			'h4'         => array(),
			'blockquote' => array(),
			'a'          => array( 'href' => true ),
		);
	}

	public static function kses( string $html ): string {
		$html = wp_kses( $html, self::allowed_html(), array( 'http', 'https', 'mailto' ) );
		return trim( $html );
	}

	public static function sanitize( $in ): array {
		$out = array();
		foreach ( array_slice( is_array( $in ) ? array_values( $in ) : array(), 0, self::MAX ) as $s ) {
			if ( ! is_array( $s ) || ! isset( self::TYPES[ $s['type'] ?? '' ] ) ) {
				continue;
			}
			$type = (string) $s['type'];
			$id   = preg_match( '/^[a-z0-9]{4,16}$/', (string) ( $s['id'] ?? '' ) ) ? (string) $s['id'] : strtolower( wp_generate_password( 8, false ) );
			$o    = array(
				'id'     => $id,
				'type'   => $type,
				'title'  => mb_substr( sanitize_text_field( (string) ( $s['title'] ?? '' ) ), 0, 150 ),
				'hidden' => ! empty( $s['hidden'] ),
			);
			switch ( $type ) {
				case 'data':
					$src = (string) ( $s['source'] ?? '' );
					if ( ! preg_match( '/^[a-z0-9_]+\.[a-z0-9_]+$/', $src ) ) {
						continue 2;
					}
					$o['source']     = $src;
					$o['display']    = in_array( $s['display'] ?? '', self::DISPLAYS, true ) ? $s['display'] : 'all';
					$o['indicators'] = array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) ( $s['indicators'] ?? array() ) ) ) ) );
					$o['comment']    = self::kses( (string) ( $s['comment'] ?? '' ) );
					break;
				case 'text':
				case 'conclusions':
					$o['content'] = mb_substr( self::kses( (string) ( $s['content'] ?? '' ) ), 0, 20000 );
					break;
				case 'image':
					$o['media_id'] = absint( $s['media_id'] ?? 0 );
					$o['caption']  = mb_substr( sanitize_text_field( (string) ( $s['caption'] ?? '' ) ), 0, 250 );
					break;
			}
			$out[] = $o;
		}
		return $out;
	}

	public static function color( $v ): string {
		$v = (string) $v;
		return preg_match( '/^#[0-9a-fA-F]{6}$/', $v ) ? strtolower( $v ) : '';
	}

	public static function sanitize_branding( $in ): array {
		$in = is_array( $in ) ? $in : array();
		return array(
			'primary'       => self::color( $in['primary'] ?? '' ),
			'accent'        => self::color( $in['accent'] ?? '' ),
			'logo_media_id' => absint( $in['logo_media_id'] ?? 0 ),
			'agency_name'   => mb_substr( sanitize_text_field( (string) ( $in['agency_name'] ?? '' ) ), 0, 120 ),
			'footer'        => mb_substr( sanitize_text_field( (string) ( $in['footer'] ?? '' ) ), 0, 200 ),
			'show_cover'    => ! array_key_exists( 'show_cover', $in ) || ! empty( $in['show_cover'] ),
			'show_toc'      => ! empty( $in['show_toc'] ),
			'confidential'  => ! empty( $in['confidential'] ),
		);
	}
}
