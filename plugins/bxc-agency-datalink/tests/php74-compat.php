<?php
/**
 * Comprobador estático de compatibilidad con PHP 7.4 (requisito mínimo de STATS) usando el tokenizer de PHP 8.x.
 * Uso (desde la carpeta del plugin, con PHP 8.0+):
 *   php tests/php74-compat.php bxc-agency-stats.php uninstall.php src/*.php src/Lib/*.php tests/integration.php
 * Sale con código 1 si encuentra sintaxis o funciones que no existen en PHP 7.4.
 * Detecta: match, readonly, enum, ?->, atributos #[ ], tipos unión / mixed / never / static (retorno),
 * promoción de propiedades en el constructor, argumentos con nombre, coma final en listas de parámetros
 * y en `use (…)`, `throw` como expresión, `::class` sobre variables, y funciones de PHP 8 sin polyfill de WordPress.
 */
if ( 'cli' !== PHP_SAPI ) {
	exit; // Solo desde la línea de comandos.
}
if ( PHP_VERSION_ID < 80000 ) {
	fwrite( STDERR, "Ejecute este comprobador con PHP 8.0 o superior (usa su tokenizer).\n" );
	exit( 2 );
}
$php8_functions = array( 'get_debug_type', 'fdiv', 'get_resource_id', 'preg_last_error_msg', 'array_is_list', 'enum_exists', 'mb_str_pad', 'json_validate', 'str_increment', 'str_decrement', 'array_find', 'array_any', 'array_all' );
// str_contains, str_starts_with, str_ends_with: polyfill de WordPress 5.9+ (wp-includes/compat.php); array_is_list: WP 6.5+ también, pero se marca.
$bad = 0;
foreach ( array_slice( $argv, 1 ) as $file ) {
	$t = token_get_all( file_get_contents( $file ) );
	$t = array_values( array_filter( $t, static fn( $x ) => ! is_array( $x ) || ! in_array( $x[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) );
	$n = count( $t );
	$line = static fn( $i ) => is_array( $t[ $i ] ) ? $t[ $i ][2] : ( function () use ( $t, $i ) { for ( $k = $i; $k >= 0; $k-- ) { if ( is_array( $t[ $k ] ) ) { return $t[ $k ][2]; } } return 0; } )();
	$txt  = static fn( $i ) => $i < 0 || $i >= count( $t ) ? '' : ( is_array( $t[ $i ] ) ? $t[ $i ][1] : $t[ $i ] );
	$id   = static fn( $i ) => $i >= 0 && $i < count( $t ) && is_array( $t[ $i ] ) ? $t[ $i ][0] : null;
	$report = static function ( $i, $msg ) use ( $file, $line, &$bad ) {
		echo "$file:" . $line( $i ) . ": $msg\n";
		$bad++;
	};
	$tokname = array( 'T_MATCH' => 'match', 'T_READONLY' => 'readonly', 'T_ENUM' => 'enum', 'T_NULLSAFE_OBJECT_OPERATOR' => '?->', 'T_ATTRIBUTE' => 'atributo #[ ]' );
	foreach ( $tokname as $const => $label ) {
		if ( defined( $const ) ) {
			for ( $i = 0; $i < $n; $i++ ) {
				// Ignorar la palabra usada como nombre (const MATCH, self::MATCH, ->match).
				if ( $id( $i ) === constant( $const ) && ! in_array( $id( $i - 1 ), array( T_CONST, T_DOUBLE_COLON, T_OBJECT_OPERATOR, T_FUNCTION ), true ) ) {
					$report( $i, "sintaxis PHP 8: $label" );
				}
			}
		}
	}
	for ( $i = 0; $i < $n; $i++ ) {
		// Declaraciones de función / closure / arrow fn: analizar parámetros y tipo de retorno.
		if ( in_array( $id( $i ), array( T_FUNCTION, T_FN ), true ) ) {
			$j = $i + 1;
			while ( $j < $n && '(' !== $txt( $j ) ) {
				$j++;
			}
			$depth = 0;
			$start = $j;
			for ( ; $j < $n; $j++ ) {
				$c = $txt( $j );
				if ( '(' === $c || '[' === $c ) {
					$depth++;
				} elseif ( ')' === $c || ']' === $c ) {
					$depth--;
					if ( 0 === $depth ) {
						break;
					}
				} elseif ( 1 === $depth ) {
					if ( '|' === $c ) {
						$report( $j, 'tipo unión en parámetro' );
					}
					if ( in_array( $id( $j ), array( T_PUBLIC, T_PRIVATE, T_PROTECTED ), true ) ) {
						$report( $j, 'promoción de propiedad en constructor' );
					}
					if ( 'mixed' === strtolower( $c ) && T_VARIABLE === $id( $j + 1 ) ) {
						$report( $j, 'tipo mixed en parámetro' );
					}
				}
			}
			// Coma final antes de ')'.
			$k = $j - 1;
			if ( ',' === $txt( $k ) ) {
				$report( $k, 'coma final en lista de parámetros' );
			}
			// use ( … , )
			if ( T_USE === $id( $j + 1 ) ) {
				$m = $j + 2;
				while ( $m < $n && ')' !== $txt( $m ) ) {
					$m++;
				}
				if ( ',' === $txt( $m - 1 ) ) {
					$report( $m, 'coma final en use ( )' );
				}
				$j = $m;
			}
			// Tipo de retorno.
			if ( ':' === $txt( $j + 1 ) ) {
				$m = $j + 2;
				while ( $m < $n && ! in_array( $txt( $m ), array( '{', ';', '=>' ), true ) ) {
					$c = strtolower( $txt( $m ) );
					if ( '|' === $c ) {
						$report( $m, 'tipo unión en retorno' );
					}
					if ( in_array( $c, array( 'mixed', 'never', 'static' ), true ) ) {
						$report( $m, "tipo de retorno $c" );
					}
					$m++;
				}
			}
		}
		// Propiedades con tipo unión:  private A|B $x
		if ( in_array( $id( $i ), array( T_PUBLIC, T_PRIVATE, T_PROTECTED, T_VAR ), true ) ) {
			$m = $i + 1;
			while ( $m < $n && in_array( $id( $m ), array( T_STATIC, T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_ARRAY, T_CALLABLE ), true ) || ( $m < $n && in_array( $txt( $m ), array( '|', '?' ), true ) ) ) {
				if ( '|' === $txt( $m ) ) {
					$report( $m, 'tipo unión en propiedad' );
				}
				$m++;
			}
		}
		// Argumentos con nombre: nombre: dentro de una llamada  f( a: 1 )
		if ( T_STRING === $id( $i ) && ':' === $txt( $i + 1 ) && in_array( $txt( $i - 1 ), array( '(', ',' ), true ) && ':' !== $txt( $i + 2 ) ) {
			// Excluir case X: y ternarios ? a : b (precedidos por ( o , es raro en ternarios).
			$report( $i, 'posible argumento con nombre: ' . $txt( $i ) );
		}
		// throw como expresión.
		if ( T_THROW === $id( $i ) && in_array( $txt( $i - 1 ), array( '??', '?:', '=>', '?', ':', '=', '(', ',' ), true ) ) {
			$report( $i, 'throw como expresión' );
		}
		// $var::class
		if ( T_VARIABLE === $id( $i ) && T_DOUBLE_COLON === $id( $i + 1 ) && 'class' === strtolower( $txt( $i + 2 ) ) ) {
			$report( $i, '::class sobre variable' );
		}
		// Funciones de PHP 8 sin polyfill.
		if ( T_STRING === $id( $i ) && '(' === $txt( $i + 1 ) && in_array( strtolower( $txt( $i ) ), $php8_functions, true ) && ! in_array( $id( $i - 1 ), array( T_FUNCTION, T_OBJECT_OPERATOR, T_DOUBLE_COLON ), true ) ) {
			$report( $i, 'función de PHP 8: ' . $txt( $i ) );
		}
	}
}
echo $bad ? "PROBLEMAS: $bad\n" : "COMPATIBLE con la sintaxis de PHP 7.4 (" . ( count( $argv ) - 1 ) . " archivos)\n";
exit( $bad ? 1 : 0 );
