<?php
/** Autocarga de las librerías de terceros con espacio de nombres prefijado (BXC\Vendor\…). */
defined( 'ABSPATH' ) || exit;
spl_autoload_register(
	static function ( string $class ): void {
		static $map = null;
		if ( null === $map ) {
			$v   = __DIR__;
			$map = array(
				'BXC\\Vendor\\Dompdf\\Cpdf'         => $v . '/dompdf/dompdf/lib/Cpdf.php',
				'BXC\\Vendor\\Dompdf\\'             => $v . '/dompdf/dompdf/src/',
				'BXC\\Vendor\\FontLib\\'            => $v . '/dompdf/php-font-lib/src/FontLib/',
				'BXC\\Vendor\\Svg\\'                => $v . '/dompdf/php-svg-lib/src/Svg/',
				'BXC\\Vendor\\Masterminds\\'        => $v . '/masterminds/html5/src/',
				'BXC\\Vendor\\Sabberworm\\CSS\\'    => $v . '/sabberworm/php-css-parser/src/',
			);
		}
		if ( 0 !== strpos( $class, 'BXC\\Vendor\\' ) ) {
			return;
		}
		if ( isset( $map[ $class ] ) ) {
			require_once $map[ $class ];
			return;
		}
		foreach ( $map as $prefix => $dir ) {
			if ( '\\' === substr( $prefix, -1 ) && 0 === strpos( $class, $prefix ) ) {
				$file = $dir . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
				if ( is_readable( $file ) ) {
					require_once $file;
				}
				return;
			}
		}
	}
);
