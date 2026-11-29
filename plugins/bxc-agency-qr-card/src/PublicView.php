<?php
namespace BXC\QrCard;

use BXC\Core\Frontend\Router;

defined( 'ABSPATH' ) || exit;

/**
 * Página pública de presentación: /{base}/p/qrcard/{token}[/vcf|svg|png|photo|logo].
 * Sin JavaScript; token aleatorio y revocable; noindex.
 */
final class PublicView {
	public static function render( string $token, string $variant ): bool {
		$id = Module::type()->find_by_token( $token );
		$c  = $id ? Module::type()->get( $id ) : null;
		if ( ! $c || 'active' !== $c['status'] ) {
			return false;
		}
		$svc = bxc_core_service( 'qrcard.service' );
		if ( 'vcf' === $variant ) {
			$f = $svc->vcf( $id );
			header( 'Content-Type: text/vcard; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . $f['filename'] . '"' );
			echo $f['content']; // phpcs:ignore WordPress.Security.EscapeOutput
			return true;
		}
		if ( in_array( $variant, array( 'svg', 'png' ), true ) ) {
			$img = $svc->image( $id, $variant );
			if ( is_wp_error( $img ) ) {
				return false;
			}
			header( 'Content-Type: ' . $img['mime'] );
			header( 'Content-Disposition: ' . ( isset( $_GET['dl'] ) ? 'attachment' : 'inline' ) . '; filename="' . $img['filename'] . '"' ); // phpcs:ignore WordPress.Security.NonceVerification
			header( "Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox" );
			echo $img['content']; // phpcs:ignore WordPress.Security.EscapeOutput
			return true;
		}
		if ( in_array( $variant, array( 'photo', 'logo' ), true ) ) {
			$mid  = (int) $c[ $variant . '_media_id' ];
			$m    = $mid ? bxc_core_service( 'media' )->get( $mid ) : null;
			$path = $m ? bxc_core_service( 'media' )->path( $mid, 'photo' === $variant ? 'thumb' : 'original' ) : null;
			$path = $path && is_readable( $path ) ? $path : ( $m ? bxc_core_service( 'media' )->path( $mid ) : null );
			if ( ! $m || ! $path || ! is_readable( $path ) || ! in_array( $m['mime'], Module::IMAGE_MIMES, true ) ) {
				return false;
			}
			header( 'Content-Type: ' . $m['mime'] );
			header( 'Content-Length: ' . filesize( $path ) );
			header( 'Cache-Control: public, max-age=600' );
			readfile( $path ); // phpcs:ignore
			return true;
		}
		if ( 'view' !== $variant ) {
			return false;
		}
		$base = Router::public_url( Module::ID, $token );
		$svg  = $svc->image( $id, 'svg', 480 );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( "Content-Security-Policy: default-src 'none'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'" );
		$e = static fn( $v ) => esc_html( (string) $v );
		$role = implode( ' · ', array_filter( array( $c['job_title'], $c['company'] ) ) );
		$addr = implode( ', ', array_filter( array( $c['street'], $c['city'], $c['region'], $c['postal_code'], $c['country'] ) ) );
		$share = rawurlencode( $base );
		$initials = mb_strtoupper( mb_substr( $c['first_name'], 0, 1 ) . mb_substr( $c['last_name'], 0, 1 ) );
		?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?php echo $e( $c['name'] ); ?><?php echo $role ? ' · ' . $e( $role ) : ''; ?></title>
<link rel="stylesheet" href="<?php echo esc_url( BXC_QRCARD_URL . 'assets/card.css?v=' . BXC_QRCARD_VERSION ); ?>">
</head><body class="bxk-page">
<article class="bxk-card bxk-card--<?php echo esc_attr( $c['design'] ); ?>" style="--bxk-accent:<?php echo esc_attr( $c['accent'] ); ?>">
<header class="bxk-card__band"><?php if ( $c['logo_media_id'] ) : ?><img class="bxk-card__logo" src="<?php echo esc_url( $base . '/logo' ); ?>" alt="<?php echo esc_attr( $c['company'] ?: 'Logotipo' ); ?>"><?php endif; ?></header>
<div class="bxk-card__id">
<?php if ( $c['photo_media_id'] ) : ?><img class="bxk-card__photo" src="<?php echo esc_url( $base . '/photo' ); ?>" alt="<?php echo esc_attr( $c['name'] ); ?>"><?php else : ?><span class="bxk-card__photo bxk-card__initials" aria-hidden="true"><?php echo $e( $initials ); ?></span><?php endif; ?>
<h1 class="bxk-card__name"><?php echo $e( $c['name'] ); ?></h1>
<?php if ( $role ) : ?><p class="bxk-card__role"><?php echo $e( $role ); ?></p><?php endif; ?>
</div>
<nav class="bxk-card__actions" aria-label="Contacto rápido">
<?php if ( $c['mobile'] || $c['phone'] ) : ?><a class="bxk-act" href="tel:<?php echo esc_attr( $c['mobile'] ?: $c['phone'] ); ?>">Llamar</a><?php endif; ?>
<?php if ( $c['email'] ) : ?><a class="bxk-act" href="mailto:<?php echo esc_attr( $c['email'] ); ?>">Correo</a><?php endif; ?>
<?php if ( $c['website'] ) : ?><a class="bxk-act" href="<?php echo esc_url( $c['website'] ); ?>" rel="noopener noreferrer">Sitio web</a><?php endif; ?>
</nav>
<ul class="bxk-card__list">
<?php if ( $c['mobile'] ) : ?><li><span>Móvil</span><a href="tel:<?php echo esc_attr( $c['mobile'] ); ?>"><?php echo $e( $c['mobile'] ); ?></a></li><?php endif; ?>
<?php if ( $c['phone'] ) : ?><li><span>Teléfono</span><a href="tel:<?php echo esc_attr( $c['phone'] ); ?>"><?php echo $e( $c['phone'] ); ?></a></li><?php endif; ?>
<?php if ( $c['email'] ) : ?><li><span>Correo</span><a href="mailto:<?php echo esc_attr( $c['email'] ); ?>"><?php echo $e( $c['email'] ); ?></a></li><?php endif; ?>
<?php if ( $c['website'] ) : ?><li><span>Web</span><a href="<?php echo esc_url( $c['website'] ); ?>" rel="noopener noreferrer"><?php echo $e( preg_replace( '#^https?://(www\.)?#', '', rtrim( $c['website'], '/' ) ) ); ?></a></li><?php endif; ?>
<?php if ( $addr ) : ?><li><span>Dirección</span><span><?php echo $e( $addr ); ?></span></li><?php endif; ?>
</ul>
<?php if ( $c['socials'] ) : ?><div class="bxk-card__social"><?php foreach ( $c['socials'] as $s ) : ?><a href="<?php echo esc_url( $s['url'] ); ?>" rel="noopener noreferrer me"><?php echo $e( Vcard::NETWORKS[ $s['network'] ] ?? $s['network'] ); ?></a><?php endforeach; ?></div><?php endif; ?>
<?php if ( $c['about'] ) : ?><p class="bxk-card__about"><?php echo nl2br( $e( $c['about'] ) ); // phpcs:ignore ?></p><?php endif; ?>
<?php if ( ! is_wp_error( $svg ) ) : ?><div class="bxk-card__qr"><?php echo $svg['content']; // phpcs:ignore WordPress.Security.EscapeOutput -- SVG generado por el servidor. ?><small>Escanee para guardar el contacto (funciona sin conexión)</small></div><?php endif; ?>
<div class="bxk-card__cta">
<a class="bxk-btn bxk-btn--primary" href="<?php echo esc_url( $base . '/vcf' ); ?>">Agregar a contactos</a>
<a class="bxk-btn" href="<?php echo esc_url( 'https://wa.me/?text=' . $share ); ?>" rel="noopener noreferrer">Compartir por WhatsApp</a>
<a class="bxk-btn" href="<?php echo esc_url( 'mailto:?subject=' . rawurlencode( $c['name'] ) . '&body=' . $share ); ?>">Compartir por correo</a>
</div>
</article></body></html>
		<?php
		return true;
	}
}
