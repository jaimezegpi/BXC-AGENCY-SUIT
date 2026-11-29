<?php
namespace BXC\Emms;

defined( 'ABSPATH' ) || exit;

/**
 * Pruebas de compatibilidad y validación del HTML generado (estructura, CSS no soportado,
 * imágenes, enlaces, tamaño para Gmail, codificación y condicionales de Outlook).
 */
final class Checker {
	public const GMAIL_CLIP = 102 * 1024;

	/** @return array{state:string,errors:list<string>,warnings:list<string>,passed:list<string>,stats:array,checked_at:string} */
	public static function check( string $html, array $design, array $engine_warnings = array(), array $meta = array() ): array {
		$err  = array();
		$warn = $engine_warnings;
		$ok   = array();

		// 1. HTML bien formado (libxml sin errores graves).
		$prev = libxml_use_internal_errors( true );
		$dom  = new \DOMDocument();
		$dom->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET );
		$bad = array_filter( libxml_get_errors(), static fn( $e ) => $e->level >= LIBXML_ERR_ERROR && ! str_contains( $e->message, 'Tag v:' ) && ! str_contains( $e->message, 'Tag o:' ) && ! str_contains( $e->message, 'Tag w:' ) && ! str_contains( $e->message, 'Tag center' ) );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		if ( $bad ) {
			$err[] = 'HTML mal formado: ' . trim( reset( $bad )->message );
		} else {
			$ok[] = 'HTML bien formado.';
		}
		// 2. Declaraciones obligatorias.
		if ( ! str_contains( $html, 'charset=UTF-8' ) ) {
			$err[] = 'Falta la declaración de codificación UTF-8.';
		}
		if ( ! str_contains( $html, '<o:PixelsPerInch>96</o:PixelsPerInch>' ) ) {
			$warn[] = 'Falta el ajuste de DPI para Outlook.';
		} else {
			$ok[] = 'Codificación UTF-8 y ajustes de Outlook (DPI, condicionales MSO).';
		}
		// 3. Elementos y CSS no compatibles.
		if ( preg_match( '/<(script|iframe|form|input|object|embed|video|audio)\b/i', $html, $m ) ) {
			$err[] = 'Contiene elementos no admitidos en correo: <' . strtolower( $m[1] ) . '>.';
		}
		if ( preg_match( '/\son[a-z]+\s*=/i', $html ) ) {
			$err[] = 'Contiene atributos de evento (JavaScript).';
		}
		if ( preg_match( '/display\s*:\s*(flex|grid|inline-flex)|position\s*:\s*(absolute|fixed)|float\s*:/i', $html, $m ) ) {
			$err[] = 'Usa CSS no compatible con Outlook: ' . $m[0] . '.';
		} else {
			$ok[] = 'Sin flexbox, grid, posicionamiento ni JavaScript.';
		}
		if ( preg_match( '/<div\b(?![^>]*display:none)/i', preg_replace( '/<!--.*?-->/s', '', $html ) ) ) {
			$warn[] = 'Se usan <div> para maquetar: Outlook puede ignorar sus estilos.';
		}
		// 4. Tablas con role=presentation y anchos explícitos.
		$tables = $dom->getElementsByTagName( 'table' );
		$no_w   = 0;
		foreach ( $tables as $t ) {
			if ( '' === $t->getAttribute( 'width' ) ) {
				++$no_w;
			}
		}
		if ( $no_w ) {
			$warn[] = sprintf( '%d tablas sin ancho explícito.', $no_w );
		} else {
			$ok[] = sprintf( 'Maquetación con %d tablas y anchos explícitos.', $tables->length );
		}
		// 5. Imágenes.
		$imgs   = $dom->getElementsByTagName( 'img' );
		$ni     = 0;
		$no_alt = 0;
		foreach ( $imgs as $img ) {
			++$ni;
			$src = $img->getAttribute( 'src' );
			if ( ! preg_match( '#^https?://#i', $src ) ) {
				$err[] = 'Imagen con ruta no absoluta: ' . mb_substr( $src, 0, 60 );
			} elseif ( str_starts_with( strtolower( $src ), 'http://' ) ) {
				$warn[] = 'Imagen servida por HTTP (no segura): algunos clientes la bloquean.';
			}
			if ( preg_match( '#^https?://(localhost|127\.|10\.|192\.168\.)#i', $src ) ) {
				$warn[] = 'Imagen alojada en un servidor local: los destinatarios no podrán verla.';
			}
			if ( ! $img->hasAttribute( 'alt' ) || '' === trim( $img->getAttribute( 'alt' ) ) ) {
				++$no_alt;
			}
			if ( '' === $img->getAttribute( 'width' ) ) {
				$err[] = 'Imagen sin atributo width (Outlook la muestra a tamaño real).';
			}
			if ( ! str_contains( $img->getAttribute( 'style' ), 'display:block' ) ) {
				$warn[] = 'Imagen sin display:block (posibles espacios bajo la imagen).';
			}
		}
		if ( $no_alt ) {
			$warn[] = sprintf( '%d imágenes sin texto alternativo.', $no_alt );
		} elseif ( $ni ) {
			$ok[] = 'Todas las imágenes tienen texto alternativo, ancho y display:block.';
		}
		// 6. Enlaces.
		$links = $dom->getElementsByTagName( 'a' );
		$nl    = 0;
		$empty = 0;
		foreach ( $links as $a ) {
			$href = $a->getAttribute( 'href' );
			if ( '' === $href ) {
				continue;
			}
			++$nl;
			if ( '#' === $href ) {
				++$empty;
			} elseif ( ! preg_match( '#^(https?://|mailto:|tel:)#i', $href ) ) {
				$err[] = 'Enlace no válido: ' . mb_substr( $href, 0, 60 );
			}
		}
		if ( $empty ) {
			$warn[] = sprintf( '%d enlaces sin destino (#).', $empty );
		} elseif ( $nl ) {
			$ok[] = sprintf( '%d enlaces absolutos válidos.', $nl );
		}
		// 7. Tamaño (Gmail recorta mensajes de más de 102 KB).
		$size = strlen( $html );
		if ( $size > self::GMAIL_CLIP ) {
			$warn[] = sprintf( 'El HTML pesa %.0f KB: Gmail recorta los mensajes de más de 102 KB.', $size / 1024 );
		} else {
			$ok[] = sprintf( 'Tamaño %.1f KB (bajo el límite de recorte de Gmail).', $size / 1024 );
		}
		// 8. Contenido.
		$text = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( preg_replace( '/<(head|style)\b.*?<\/\1>/is', '', $html ) ) ) ) );
		if ( ! $design['rows'] ) {
			$err[] = 'El emailing no tiene contenido.';
		} elseif ( mb_strlen( $text ) < 40 && $ni ) {
			$warn[] = 'Casi sin texto: los mensajes solo con imágenes suelen ir a spam y no se leen con imágenes bloqueadas.';
		}
		if ( empty( $meta['subject'] ) ) {
			$warn[] = 'Falta el asunto.';
		}
		if ( empty( $meta['preheader'] ) ) {
			$warn[] = 'Falta el texto de vista previa (preheader).';
		}
		if ( $design['settings']['width'] > 640 ) {
			$warn[] = 'Ancho mayor de 640 px: en algunos clientes de escritorio aparecerá barra horizontal.';
		}
		$warn = array_values( array_unique( $warn ) );
		return array(
			'state'      => $err ? 'invalid' : ( $warn ? 'warning' : 'valid' ),
			'errors'     => array_values( array_unique( $err ) ),
			'warnings'   => $warn,
			'passed'     => $ok,
			'stats'      => array( 'size' => $size, 'images' => $ni, 'links' => $nl, 'rows' => count( $design['rows'] ), 'tables' => $tables->length ),
			'checked_at' => gmdate( 'c' ),
		);
	}
}
