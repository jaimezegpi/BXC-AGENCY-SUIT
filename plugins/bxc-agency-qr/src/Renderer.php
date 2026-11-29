<?php
namespace BXC\Qr;

use BXC\Vendor\chillerlan\QRCode\Common\EccLevel;
use BXC\Vendor\chillerlan\QRCode\Data\QRMatrix;
use BXC\Vendor\chillerlan\QRCode\QRCode;
use BXC\Vendor\chillerlan\QRCode\QROptions;

defined( 'ABSPATH' ) || exit;

/**
 * Motor de códigos QR: matriz (chillerlan/php-qrcode, incluida localmente), render SVG y PNG (GD) con estilos,
 * y validación automática (contraste, zona de silencio, logotipo y decodificación real de la imagen generada).
 * Servicio: bxc_core_service( 'qr.renderer' ). Lo utilizan QR y QR-CARD.
 */
final class Renderer {
	public const ECC      = array( 'L', 'M', 'Q', 'H' );
	public const MODULES  = array( 'square', 'rounded', 'dots', 'classy' );
	public const EYES     = array( 'square', 'rounded', 'circle' );
	public const GRADIENT = array( 'none', 'linear', 'radial' );
	public const LOGO_MIMES = array( 'image/png', 'image/jpeg', 'image/webp', 'image/gif' );
	public const MIN_SIZE = 128;
	public const MAX_SIZE = 2048;

	public static function default_style(): array {
		return array(
			'fg'             => '#111827',
			'bg'             => '#ffffff',
			'transparent'    => false,
			'gradient'       => 'none',
			'gradient_to'    => '#2563eb',
			'gradient_angle' => 45,
			'module'         => 'square',
			'eye_frame'      => 'square',
			'eye_ball'       => 'square',
			'eye_color'      => '',
			'logo_asset_id'  => 0,
			'logo_media_id'  => 0,
			'logo_size'      => 0.2,
			'margin'         => 4,
		);
	}

	/** Normaliza un estilo recibido (valores fuera de rango vuelven al predeterminado). */
	public static function normalize_style( mixed $s ): array {
		$d = self::default_style();
		$s = is_array( $s ) ? $s : array();
		$o = $d;
		foreach ( array( 'fg', 'bg', 'gradient_to' ) as $k ) {
			$o[ $k ] = self::color( $s[ $k ] ?? '' ) ?: $d[ $k ];
		}
		$o['eye_color']      = self::color( $s['eye_color'] ?? '' );
		$o['transparent']    = ! empty( $s['transparent'] ) && 'false' !== $s['transparent'];
		$o['gradient']       = in_array( $s['gradient'] ?? '', self::GRADIENT, true ) ? $s['gradient'] : 'none';
		$o['gradient_angle'] = max( 0, min( 360, (int) ( $s['gradient_angle'] ?? 45 ) ) );
		$o['module']         = in_array( $s['module'] ?? '', self::MODULES, true ) ? $s['module'] : 'square';
		$o['eye_frame']      = in_array( $s['eye_frame'] ?? '', self::EYES, true ) ? $s['eye_frame'] : 'square';
		$o['eye_ball']       = in_array( $s['eye_ball'] ?? '', self::EYES, true ) ? $s['eye_ball'] : 'square';
		$o['logo_asset_id']  = absint( $s['logo_asset_id'] ?? 0 );
		$o['logo_media_id']  = absint( $s['logo_media_id'] ?? 0 );
		$o['logo_size']      = round( max( 0.1, min( 0.25, (float) ( $s['logo_size'] ?? 0.2 ) ) ), 2 );
		$o['margin']         = max( 4, min( 10, (int) ( $s['margin'] ?? 4 ) ) );
		return $o;
	}

	public static function color( mixed $c ): string {
		$c = strtolower( trim( (string) $c ) );
		if ( preg_match( '/^#([0-9a-f]{3})$/', $c, $m ) ) {
			$c = '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
		}
		return preg_match( '/^#[0-9a-f]{6}$/', $c ) ? $c : '';
	}

	/**
	 * Matriz del código. Con logotipo exige corrección H y reserva el área central.
	 * @return array{size:int,version:int,ecc:string,dark:array<int,array<int,bool>>,logo:?array{x:int,y:int,w:int,h:int}}|\WP_Error
	 */
	public function matrix( string $data, string $ecc = 'M', float $logo_ratio = 0.0 ): array|\WP_Error {
		if ( '' === $data ) {
			return new \WP_Error( 'bxc_qr_empty', 'El contenido del QR está vacío.', array( 'status' => 400 ) );
		}
		$ecc  = in_array( $ecc, self::ECC, true ) ? $ecc : 'M';
		$opts = array(
			'eccLevel'     => constant( EccLevel::class . '::' . $ecc ),
			'addQuietzone' => false,
		);
		try {
			$qr = new QRCode( new QROptions( $opts ) );
			$qr->addByteSegment( $data );
			$m = $qr->getQRMatrix();
			if ( $logo_ratio > 0 ) {
				if ( 'H' !== $ecc ) {
					return new \WP_Error( 'bxc_qr_logo_ecc', 'El logotipo requiere corrección de errores H.', array( 'status' => 400 ) );
				}
				$n = $m->getSize();
				$w = max( 3, (int) round( $n * $logo_ratio ) );
				if ( $w % 2 !== $n % 2 ) {
					++$w;
				}
				$m->setLogoSpace( $w, $w );
			}
		} catch ( \Throwable $e ) {
			$msg = str_contains( strtolower( $e->getMessage() ), 'too much data' ) || str_contains( strtolower( $e->getMessage() ), 'data exceeds' )
				? sprintf( 'El contenido es demasiado largo para un QR con corrección %s. Acórtelo o use un nivel de corrección menor.', $ecc )
				: 'No se pudo generar el QR: ' . $e->getMessage();
			return new \WP_Error( 'bxc_qr_encode', $msg, array( 'status' => 400 ) );
		}
		$n    = $m->getSize();
		$dark = array();
		$lx   = $n;
		$ly   = $n;
		$lx2  = -1;
		$ly2  = -1;
		for ( $y = 0; $y < $n; $y++ ) {
			for ( $x = 0; $x < $n; $x++ ) {
				$dark[ $y ][ $x ] = $m->check( $x, $y );
				if ( $m->checkType( $x, $y, QRMatrix::M_LOGO ) ) {
					$lx  = min( $lx, $x );
					$ly  = min( $ly, $y );
					$lx2 = max( $lx2, $x );
					$ly2 = max( $ly2, $y );
				}
			}
		}
		return array(
			'size'    => $n,
			'version' => $m->getVersion()->getVersionNumber(),
			'ecc'     => $ecc,
			'dark'    => $dark,
			'logo'    => $lx2 >= 0 ? array( 'x' => $lx, 'y' => $ly, 'w' => $lx2 - $lx + 1, 'h' => $ly2 - $ly + 1 ) : null,
		);
	}

	/** ¿(x,y) pertenece a uno de los tres patrones de posición (7×7)? */
	private static function in_eye( int $x, int $y, int $n ): bool {
		return ( $x < 7 && $y < 7 ) || ( $x >= $n - 7 && $y < 7 ) || ( $x < 7 && $y >= $n - 7 );
	}

	private static function eyes( int $n ): array {
		return array( array( 0, 0 ), array( $n - 7, 0 ), array( 0, $n - 7 ) );
	}

	/** Ruta local y MIME del logotipo, si es válido. @return array{path:string,mime:string}|null */
	public static function logo_file( array $style ): ?array {
		$media_id = (int) $style['logo_media_id'];
		if ( ! $media_id ) {
			return null;
		}
		$media = bxc_core_service( 'media' );
		$item  = $media->get( $media_id );
		$path  = $item ? $media->path( $media_id ) : null;
		if ( ! $item || ! $path || ! is_readable( $path ) || ! in_array( $item['mime'], self::LOGO_MIMES, true ) ) {
			return null;
		}
		return array( 'path' => $path, 'mime' => $item['mime'] );
	}

	private static function num( float $v ): string {
		return rtrim( rtrim( number_format( $v, 3, '.', '' ), '0' ), '.' );
	}

	/** Contorno de un rectángulo redondeado (unidades de módulo). */
	private static function rrect( float $x, float $y, float $w, float $h, float $r ): string {
		$f = array( self::class, 'num' );
		if ( $r <= 0 ) {
			return 'M' . $f( $x ) . ' ' . $f( $y ) . 'h' . $f( $w ) . 'v' . $f( $h ) . 'h' . $f( -$w ) . 'z';
		}
		return 'M' . $f( $x + $r ) . ' ' . $f( $y ) . 'H' . $f( $x + $w - $r ) . 'A' . $f( $r ) . ' ' . $f( $r ) . ' 0 0 1 ' . $f( $x + $w ) . ' ' . $f( $y + $r )
			. 'V' . $f( $y + $h - $r ) . 'A' . $f( $r ) . ' ' . $f( $r ) . ' 0 0 1 ' . $f( $x + $w - $r ) . ' ' . $f( $y + $h )
			. 'H' . $f( $x + $r ) . 'A' . $f( $r ) . ' ' . $f( $r ) . ' 0 0 1 ' . $f( $x ) . ' ' . $f( $y + $h - $r )
			. 'V' . $f( $y + $r ) . 'A' . $f( $r ) . ' ' . $f( $r ) . ' 0 0 1 ' . $f( $x + $r ) . ' ' . $f( $y ) . 'z';
	}

	/** Esquinas redondeadas de un módulo según sus vecinos: [tl, tr, br, bl]. */
	private static function corners( array $dark, int $x, int $y, int $n, string $shape ): array {
		$is = static fn( $xx, $yy ) => $xx >= 0 && $yy >= 0 && $xx < $n && $yy < $n && ! self::in_eye( $xx, $yy, $n ) && $dark[ $yy ][ $xx ];
		$u  = $is( $x, $y - 1 );
		$d  = $is( $x, $y + 1 );
		$l  = $is( $x - 1, $y );
		$r  = $is( $x + 1, $y );
		$c  = array( ! $u && ! $l, ! $u && ! $r, ! $d && ! $r, ! $d && ! $l );
		if ( 'classy' === $shape ) {
			$c[1] = false;
			$c[3] = false;
		}
		return $c;
	}

	private static function module_path( string $shape, float $x, float $y, array $c ): string {
		$f = array( self::class, 'num' );
		if ( 'dots' === $shape ) {
			$r = 0.42;
			return 'M' . $f( $x + 0.5 - $r ) . ' ' . $f( $y + 0.5 ) . 'a' . $r . ' ' . $r . ' 0 1 0 ' . $f( 2 * $r ) . ' 0a' . $r . ' ' . $r . ' 0 1 0 ' . $f( -2 * $r ) . ' 0z';
		}
		if ( 'square' === $shape || ! in_array( true, $c, true ) ) {
			return 'M' . $f( $x ) . ' ' . $f( $y ) . 'h1v1h-1z';
		}
		$r = 0.5;
		[ $tl, $tr, $br, $bl ] = $c;
		$p  = 'M' . $f( $x + ( $tl ? $r : 0 ) ) . ' ' . $f( $y );
		$p .= 'H' . $f( $x + 1 - ( $tr ? $r : 0 ) );
		$p .= $tr ? 'A.5 .5 0 0 1 ' . $f( $x + 1 ) . ' ' . $f( $y + $r ) : '';
		$p .= 'V' . $f( $y + 1 - ( $br ? $r : 0 ) );
		$p .= $br ? 'A.5 .5 0 0 1 ' . $f( $x + 1 - $r ) . ' ' . $f( $y + 1 ) : '';
		$p .= 'H' . $f( $x + ( $bl ? $r : 0 ) );
		$p .= $bl ? 'A.5 .5 0 0 1 ' . $f( $x ) . ' ' . $f( $y + 1 - $r ) : '';
		$p .= 'V' . $f( $y + ( $tl ? $r : 0 ) );
		$p .= $tl ? 'A.5 .5 0 0 1 ' . $f( $x + $r ) . ' ' . $f( $y ) : '';
		return $p . 'z';
	}

	private static function eye_shape( string $shape, float $x, float $y, float $s ): string {
		if ( 'circle' === $shape ) {
			return self::rrect( $x, $y, $s, $s, $s / 2 );
		}
		if ( 'rounded' === $shape ) {
			return self::rrect( $x, $y, $s, $s, $s >= 5 ? $s * 0.3 : $s * 0.32 );
		}
		return self::rrect( $x, $y, $s, $s, 0 );
	}

	/** Color interpolado del degradado en el punto (u,v) normalizado 0..1 sobre el área del código. */
	private static function gradient_at( array $st, float $u, float $v ): string {
		if ( 'none' === $st['gradient'] ) {
			return $st['fg'];
		}
		if ( 'radial' === $st['gradient'] ) {
			$t = min( 1, sqrt( ( $u - 0.5 ) ** 2 + ( $v - 0.5 ) ** 2 ) / 0.7071 );
		} else {
			$a  = deg2rad( $st['gradient_angle'] );
			$dx = cos( $a );
			$dy = sin( $a );
			$mn = min( 0, $dx ) + min( 0, $dy );
			$mx = max( 0, $dx ) + max( 0, $dy );
			$t  = $mx - $mn > 0 ? ( $u * $dx + $v * $dy - $mn ) / ( $mx - $mn ) : 0;
		}
		$a = sscanf( $st['fg'], '#%02x%02x%02x' );
		$b = sscanf( $st['gradient_to'], '#%02x%02x%02x' );
		return sprintf( '#%02x%02x%02x', ...array_map( static fn( $i ) => (int) round( $a[ $i ] + ( $b[ $i ] - $a[ $i ] ) * $t ), array( 0, 1, 2 ) ) );
	}

	/** SVG del código (unidades de módulo en viewBox; $px define el tamaño nominal). */
	public function svg( string $data, string $ecc, array $style, int $px = 512 ): string|\WP_Error {
		$st   = self::normalize_style( $style );
		$logo = self::logo_file( $st );
		$mx   = $this->matrix( $data, $logo ? 'H' : $ecc, $logo ? $st['logo_size'] : 0.0 );
		if ( is_wp_error( $mx ) ) {
			return $mx;
		}
		$n   = $mx['size'];
		$q   = $st['margin'];
		$t   = $n + 2 * $q;
		$f   = array( self::class, 'num' );
		$out = '<svg xmlns="http://www.w3.org/2000/svg" version="1.1" viewBox="0 0 ' . $t . ' ' . $t . '" width="' . $px . '" height="' . $px . '" role="img" aria-label="Código QR">';
		$paint = $st['fg'];
		if ( 'none' !== $st['gradient'] ) {
			$out .= '<defs>';
			if ( 'radial' === $st['gradient'] ) {
				$out .= sprintf( '<radialGradient id="g" gradientUnits="userSpaceOnUse" cx="%1$s" cy="%1$s" r="%2$s">', $f( $t / 2 ), $f( $n * 0.7071 ) );
			} else {
				$a    = deg2rad( $st['gradient_angle'] );
				$dx   = cos( $a );
				$dy   = sin( $a );
				$mn   = min( 0, $dx ) + min( 0, $dy );
				$mxv  = max( 0, $dx ) + max( 0, $dy );
				$len  = $mxv - $mn ?: 1;
				// Extremos del degradado proyectados sobre el área del código.
				$p0   = $mn / $len;
				$out .= sprintf(
					'<linearGradient id="g" gradientUnits="userSpaceOnUse" x1="%s" y1="%s" x2="%s" y2="%s">',
					$f( $q + $n * ( $dx * $mn / ( $dx * $dx + $dy * $dy ) ) ),
					$f( $q + $n * ( $dy * $mn / ( $dx * $dx + $dy * $dy ) ) ),
					$f( $q + $n * ( $dx * $mxv / ( $dx * $dx + $dy * $dy ) ) ),
					$f( $q + $n * ( $dy * $mxv / ( $dx * $dx + $dy * $dy ) ) )
				);
				unset( $p0 );
			}
			$out  .= '<stop offset="0" stop-color="' . $st['fg'] . '"/><stop offset="1" stop-color="' . $st['gradient_to'] . '"/>';
			$out  .= 'radial' === $st['gradient'] ? '</radialGradient>' : '</linearGradient>';
			$out  .= '</defs>';
			$paint = 'url(#g)';
		}
		if ( ! $st['transparent'] ) {
			$out .= '<rect width="' . $t . '" height="' . $t . '" fill="' . $st['bg'] . '"/>';
		}
		$d = '';
		for ( $y = 0; $y < $n; $y++ ) {
			for ( $x = 0; $x < $n; $x++ ) {
				if ( $mx['dark'][ $y ][ $x ] && ! self::in_eye( $x, $y, $n ) ) {
					$c  = 'square' === $st['module'] || 'dots' === $st['module'] ? array() : self::corners( $mx['dark'], $x, $y, $n, $st['module'] );
					$d .= self::module_path( $st['module'], $x + $q, $y + $q, $c );
				}
			}
		}
		$out .= '<path fill="' . $paint . '"' . ( 'square' === $st['module'] ? ' shape-rendering="crispEdges"' : '' ) . ' d="' . $d . '"/>';
		$eye_paint = $st['eye_color'] ?: $paint;
		$e         = '';
		foreach ( self::eyes( $n ) as [ $ex, $ey ] ) {
			$e .= self::eye_shape( $st['eye_frame'], $ex + $q, $ey + $q, 7 ) . self::eye_shape( $st['eye_frame'], $ex + $q + 1, $ey + $q + 1, 5 );
			$e .= self::eye_shape( $st['eye_ball'], $ex + $q + 2, $ey + $q + 2, 3 );
		}
		$out .= '<path fill="' . $eye_paint . '" fill-rule="evenodd" d="' . $e . '"/>';
		if ( $logo && $mx['logo'] ) {
			$lg   = $mx['logo'];
			$pad  = 0.6;
			$blob = (string) file_get_contents( $logo['path'] ); // phpcs:ignore
			$out .= sprintf(
				'<image x="%s" y="%s" width="%s" height="%s" preserveAspectRatio="xMidYMid meet" href="data:%s;base64,%s"/>',
				$f( $lg['x'] + $q + $pad ),
				$f( $lg['y'] + $q + $pad ),
				$f( $lg['w'] - 2 * $pad ),
				$f( $lg['h'] - 2 * $pad ),
				$logo['mime'],
				base64_encode( $blob ) // phpcs:ignore
			);
		}
		return $out . '</svg>';
	}

	/** PNG (binario) renderizado con GD; supermuestreo 2× hasta 1024 px para bordes suaves. */
	public function png( string $data, string $ecc, array $style, int $px = 1024 ): string|\WP_Error {
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			return new \WP_Error( 'bxc_qr_gd', 'La extensión GD de PHP no está disponible para generar PNG.', array( 'status' => 500 ) );
		}
		$st   = self::normalize_style( $style );
		$logo = self::logo_file( $st );
		$mx   = $this->matrix( $data, $logo ? 'H' : $ecc, $logo ? $st['logo_size'] : 0.0 );
		if ( is_wp_error( $mx ) ) {
			return $mx;
		}
		$px = max( self::MIN_SIZE, min( self::MAX_SIZE, $px ) );
		$n  = $mx['size'];
		$q  = $st['margin'];
		$t  = $n + 2 * $q;
		$k  = $px <= 1024 ? 2 : 1;
		$W  = $px * $k;
		$s  = $W / $t;
		$im = imagecreatetruecolor( $W, $W );
		imagesavealpha( $im, true );
		imagealphablending( $im, false );
		$bg = $st['transparent'] ? imagecolorallocatealpha( $im, 255, 255, 255, 127 ) : self::gd_color( $im, $st['bg'] );
		imagefilledrectangle( $im, 0, 0, $W - 1, $W - 1, $bg );

		$cache = array();
		$col   = static function ( string $hex ) use ( $im, &$cache ) {
			return $cache[ $hex ] ??= self::gd_color( $im, $hex );
		};
		$box = static function ( float $x0, float $y0, float $x1, float $y1, int $c ) use ( $im ) {
			$a = (int) round( $x0 );
			$b = (int) round( $y0 );
			$e = (int) round( $x1 ) - 1;
			$g = (int) round( $y1 ) - 1;
			if ( $e >= $a && $g >= $b ) {
				imagefilledrectangle( $im, $a, $b, $e, $g, $c );
			}
		};
		$ell = static function ( float $cx, float $cy, float $d, int $c ) use ( $im ) {
			imagefilledellipse( $im, (int) round( $cx ), (int) round( $cy ), max( 1, (int) round( $d ) ), max( 1, (int) round( $d ) ), $c );
		};
		// Rectángulo redondeado en píxeles.
		$rr = static function ( float $x, float $y, float $w, float $h, float $r, int $c ) use ( $box, $ell ) {
			if ( $r <= 0.5 ) {
				$box( $x, $y, $x + $w, $y + $h, $c );
				return;
			}
			$box( $x + $r, $y, $x + $w - $r, $y + $h, $c );
			$box( $x, $y + $r, $x + $w, $y + $h - $r, $c );
			foreach ( array( array( $x + $r, $y + $r ), array( $x + $w - $r, $y + $r ), array( $x + $w - $r, $y + $h - $r ), array( $x + $r, $y + $h - $r ) ) as [ $cx, $cy ] ) {
				$ell( $cx, $cy, 2 * $r, $c );
			}
		};
		$eye = static function ( string $shape, float $x, float $y, float $size, int $c ) use ( $rr, $ell ) {
			if ( 'circle' === $shape ) {
				$ell( $x + $size / 2, $y + $size / 2, $size, $c );
			} else {
				$rr( $x, $y, $size, $size, 'rounded' === $shape ? $size * ( $size >= 5 * 1 ? 0.3 : 0.32 ) : 0, $c );
			}
		};

		imagealphablending( $im, true );
		for ( $y = 0; $y < $n; $y++ ) {
			for ( $x = 0; $x < $n; $x++ ) {
				if ( ! $mx['dark'][ $y ][ $x ] || self::in_eye( $x, $y, $n ) ) {
					continue;
				}
				$c  = $col( self::gradient_at( $st, ( $x + 0.5 ) / $n, ( $y + 0.5 ) / $n ) );
				$x0 = ( $x + $q ) * $s;
				$y0 = ( $y + $q ) * $s;
				if ( 'dots' === $st['module'] ) {
					$ell( $x0 + $s / 2, $y0 + $s / 2, $s * 0.84, $c );
					continue;
				}
				if ( 'square' === $st['module'] ) {
					$box( $x0, $y0, $x0 + $s, $y0 + $s, $c );
					continue;
				}
				$cn = self::corners( $mx['dark'], $x, $y, $n, $st['module'] );
				$h  = $s / 2;
				foreach ( array( array( 0, 0 ), array( 1, 0 ), array( 1, 1 ), array( 0, 1 ) ) as $i => [ $qx, $qy ] ) {
					if ( $cn[ $i ] ) {
						// Cuarto redondeado: círculo centrado en el módulo, recortado al cuadrante por las otras piezas.
						$ell( $x0 + $h, $y0 + $h, $s, $c );
					} else {
						$box( $x0 + $qx * $h, $y0 + $qy * $h, $x0 + ( $qx + 1 ) * $h, $y0 + ( $qy + 1 ) * $h, $c );
					}
				}
			}
		}
		foreach ( self::eyes( $n ) as [ $ex, $ey ] ) {
			$hex = $st['eye_color'] ?: self::gradient_at( $st, ( $ex + 3.5 ) / $n, ( $ey + 3.5 ) / $n );
			$c   = $col( $hex );
			$x0  = ( $ex + $q ) * $s;
			$y0  = ( $ey + $q ) * $s;
			$eye( $st['eye_frame'], $x0, $y0, 7 * $s, $c );
			imagealphablending( $im, false );
			$eye( $st['eye_frame'], $x0 + $s, $y0 + $s, 5 * $s, $bg );
			imagealphablending( $im, true );
			$eye( $st['eye_ball'], $x0 + 2 * $s, $y0 + 2 * $s, 3 * $s, $c );
		}
		if ( $logo && $mx['logo'] ) {
			$src = @imagecreatefromstring( (string) file_get_contents( $logo['path'] ) ); // phpcs:ignore
			if ( $src ) {
				$lg  = $mx['logo'];
				$pad = 0.6 * $s;
				$bw  = $lg['w'] * $s - 2 * $pad;
				$bh  = $lg['h'] * $s - 2 * $pad;
				$sw  = imagesx( $src );
				$sh  = imagesy( $src );
				$r   = min( $bw / $sw, $bh / $sh );
				$dw  = (int) round( $sw * $r );
				$dh  = (int) round( $sh * $r );
				$dx  = (int) round( ( $lg['x'] + $q ) * $s + $pad + ( $bw - $dw ) / 2 );
				$dy  = (int) round( ( $lg['y'] + $q ) * $s + $pad + ( $bh - $dh ) / 2 );
				imagecopyresampled( $im, $src, $dx, $dy, 0, 0, $dw, $dh, $sw, $sh );
				imagedestroy( $src );
			}
		}
		if ( $k > 1 ) {
			$out = imagecreatetruecolor( $px, $px );
			imagealphablending( $out, false );
			imagesavealpha( $out, true );
			imagefilledrectangle( $out, 0, 0, $px - 1, $px - 1, imagecolorallocatealpha( $out, 255, 255, 255, 127 ) );
			imagecopyresampled( $out, $im, 0, 0, 0, 0, $px, $px, $W, $W );
			imagedestroy( $im );
			$im = $out;
		}
		ob_start();
		imagepng( $im, null, 6 );
		imagedestroy( $im );
		return (string) ob_get_clean();
	}

	private static function gd_color( $im, string $hex ): int {
		[ $r, $g, $b ] = sscanf( $hex, '#%02x%02x%02x' );
		return imagecolorallocate( $im, $r, $g, $b );
	}

	/** Luminancia relativa WCAG. */
	public static function luminance( string $hex ): float {
		$c = array_map(
			static function ( $v ) {
				$v /= 255;
				return $v <= 0.03928 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4;
			},
			sscanf( $hex, '#%02x%02x%02x' )
		);
		return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
	}

	public static function contrast( string $a, string $b ): float {
		$l1 = self::luminance( $a );
		$l2 = self::luminance( $b );
		return round( ( max( $l1, $l2 ) + 0.05 ) / ( min( $l1, $l2 ) + 0.05 ), 2 );
	}

	/**
	 * Validación automática: contraste, polaridad, logotipo y decodificación real del PNG generado.
	 * @return array{state:string,decoded:bool,contrast:float,version:int,modules:int,messages:list<string>,checked_at:string}
	 */
	public function validate( string $data, string $ecc, array $style, bool $decode = true ): array {
		$st   = self::normalize_style( $style );
		$msgs = array();
		$err  = false;
		$warn = false;
		$bg   = $st['transparent'] ? '#ffffff' : $st['bg'];
		$fgs  = array_filter( array( $st['fg'], 'none' !== $st['gradient'] ? $st['gradient_to'] : '', $st['eye_color'] ) );
		$min  = min( array_map( static fn( $c ) => self::contrast( $c, $bg ), $fgs ) );
		if ( $min < 3 ) {
			$err    = true;
			$msgs[] = sprintf( 'Contraste insuficiente entre módulos y fondo (%.1f:1). Se recomienda al menos 4:1.', $min );
		} elseif ( $min < 4 ) {
			$warn   = true;
			$msgs[] = sprintf( 'Contraste bajo (%.1f:1): algunos lectores podrían fallar. Se recomienda al menos 4:1.', $min );
		}
		foreach ( $fgs as $c ) {
			if ( self::luminance( $c ) > self::luminance( $bg ) ) {
				$warn   = true;
				$msgs[] = 'Colores invertidos (módulos más claros que el fondo): varios lectores no los reconocen.';
				break;
			}
		}
		if ( $st['transparent'] ) {
			$warn   = true;
			$msgs[] = 'Fondo transparente: úselo solo sobre superficies claras y uniformes.';
		}
		if ( $st['logo_media_id'] && ! self::logo_file( $st ) ) {
			$warn   = true;
			$msgs[] = 'El logotipo no está disponible o no es una imagen PNG, JPG, WebP o GIF; se omite.';
		}
		$mx = $this->matrix( $data, self::logo_file( $st ) ? 'H' : $ecc, self::logo_file( $st ) ? $st['logo_size'] : 0.0 );
		if ( is_wp_error( $mx ) ) {
			return array( 'state' => 'invalid', 'decoded' => false, 'contrast' => $min, 'version' => 0, 'modules' => 0, 'messages' => array( $mx->get_error_message() ), 'checked_at' => gmdate( 'c' ) );
		}
		$decoded = false;
		if ( $decode ) {
			// Varios tamaños (escalas enteras y fraccionarias): el lector de referencia tiene falsos negativos en algunas escalas.
			$tot = $mx['size'] + 2 * $st['margin'];
			$err_dec = '';
			foreach ( array( 8.0, 9.37, 6.71, 11.53 ) as $scale ) {
				$px  = (int) min( 1600, max( 240, round( $tot * $scale ) ) );
				$png = $this->png( $data, $ecc, array_merge( $st, array( 'transparent' => false, 'bg' => $bg ) ), $px );
				if ( is_wp_error( $png ) ) {
					break;
				}
				try {
					$res     = ( new QRCode( new QROptions() ) )->readFromBlob( $png );
					$decoded = (string) $res->data === $data;
					$err_dec = $decoded ? '' : 'La imagen se decodificó con un contenido distinto al esperado.';
				} catch ( \Throwable $e ) {
					$err_dec = 'La verificación automática no pudo leer el código generado. Simplifique el estilo (módulos, colores o logotipo).';
				}
				if ( $decoded ) {
					break;
				}
			}
			if ( ! $decoded && '' !== $err_dec ) {
				$err    = true;
				$msgs[] = $err_dec;
			}
			if ( $decoded ) {
				$msgs[] = 'Decodificación verificada: el contenido leído coincide.';
			}
		}
		if ( $mx['version'] > 25 ) {
			$warn   = true;
			$msgs[] = sprintf( 'Código muy denso (versión %d): imprímalo a mayor tamaño o acorte el contenido.', $mx['version'] );
		}
		return array(
			'state'      => $err ? 'invalid' : ( $warn ? 'warning' : 'valid' ),
			'decoded'    => $decoded,
			'contrast'   => $min,
			'version'    => $mx['version'],
			'modules'    => $mx['size'],
			'messages'   => $msgs,
			'checked_at' => gmdate( 'c' ),
		);
	}
}
