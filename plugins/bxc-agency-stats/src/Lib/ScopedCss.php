<?php
namespace BXC\Stats\Lib;

defined( 'ABSPATH' ) || exit;

/**
 * Aísla hojas de estilo dentro de un contenedor (#id) para incrustar el panel en el escritorio de WordPress sin
 * alterar su diseño: cada selector queda bajo el contenedor (y gana en especificidad a los estilos globales de
 * wp-admin para campos, títulos y párrafos); :root, html, body y .bxc-body pasan a ser el propio contenedor.
 * @media / @supports se procesan por dentro; @keyframes y @font-face se copian tal cual.
 */
final class ScopedCss {
	public static function scope( string $css, string $root ): string {
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
		return self::block( $css, $root );
	}

	private static function block( string $css, string $root ): string {
		$out = '';
		$i   = 0;
		$n   = strlen( $css );
		while ( $i < $n ) {
			$open = strpos( $css, '{', $i );
			if ( false === $open ) {
				$out .= trim( substr( $css, $i ) );
				break;
			}
			$prelude = substr( $css, $i, $open - $i );
			// Sentencias sin bloque (@import, @charset…) antes del selector.
			$semi = strrpos( $prelude, ';' );
			if ( false !== $semi ) {
				$out    .= trim( substr( $prelude, 0, $semi + 1 ) );
				$prelude = substr( $prelude, $semi + 1 );
			}
			$prelude = trim( $prelude );
			$j       = $open + 1;
			$depth   = 1;
			while ( $j < $n && $depth > 0 ) {
				$c = $css[ $j ];
				if ( '"' === $c || "'" === $c ) {
					++$j;
					while ( $j < $n && $css[ $j ] !== $c ) {
						$j += ( '\\' === $css[ $j ] ) ? 2 : 1;
					}
				} elseif ( '{' === $c ) {
					++$depth;
				} elseif ( '}' === $c ) {
					--$depth;
				}
				++$j;
			}
			$body = substr( $css, $open + 1, max( 0, $j - $open - 2 ) );
			if ( '' !== $prelude && '@' === $prelude[0] ) {
				$out .= preg_match( '/^@(media|supports|container|layer)\b/i', $prelude )
					? $prelude . '{' . self::block( $body, $root ) . '}'
					: $prelude . '{' . $body . '}';
			} elseif ( '' !== $prelude ) {
				$out .= implode( ',', array_map( static fn( $s ) => self::selector( trim( $s ), $root ), self::split( $prelude ) ) ) . '{' . trim( $body ) . '}';
			}
			$i = $j;
		}
		return $out;
	}

	/** Separa una lista de selectores por comas de primer nivel. @return string[] */
	private static function split( string $prelude ): array {
		$parts = array();
		$depth = 0;
		$cur   = '';
		foreach ( str_split( $prelude ) as $c ) {
			if ( '(' === $c || '[' === $c ) {
				++$depth;
			} elseif ( ')' === $c || ']' === $c ) {
				--$depth;
			}
			if ( ',' === $c && 0 === $depth ) {
				$parts[] = $cur;
				$cur     = '';
				continue;
			}
			$cur .= $c;
		}
		$parts[] = $cur;
		return array_values( array_filter( array_map( 'trim', $parts ), 'strlen' ) );
	}

	public static function selector( string $s, string $root ): string {
		// Tema oscuro del framework: solo si el contenedor lo pide expresamente (en el escritorio se usa el claro).
		if ( str_starts_with( $s, ':root[data-resolved-theme="dark"]' ) ) {
			return $root . '.bxc-dark' . substr( $s, strlen( ':root[data-resolved-theme="dark"]' ) );
		}
		foreach ( array( ':root', 'html', 'body', '.bxc-body' ) as $top ) {
			if ( str_starts_with( $s, $top ) && ! preg_match( '/^[\w-]/', substr( $s, strlen( $top ) ) ) ) {
				return $root . substr( $s, strlen( $top ) );
			}
		}
		return $root . ' ' . $s;
	}
}
