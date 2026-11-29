<?php
namespace BXC\Core\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Autoloader PSR-4 mínimo. Los módulos pueden reutilizarlo con su propio prefijo.
 */
final class Autoloader {
	/** @var array<string,string> */
	private static array $prefixes = array();

	public static function register( string $prefix, string $base_dir ): void {
		if ( empty( self::$prefixes ) ) {
			spl_autoload_register( array( self::class, 'load' ) );
		}
		self::$prefixes[ $prefix ] = rtrim( $base_dir, '/\\' ) . '/';
	}

	public static function load( string $class ): void {
		foreach ( self::$prefixes as $prefix => $dir ) {
			if ( 0 !== strpos( $class, $prefix ) ) {
				continue;
			}
			$file = $dir . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
			return;
		}
	}
}
