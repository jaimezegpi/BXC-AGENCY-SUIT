<?php
namespace BXC\Qr;

use BXC\Core\Frontend\Router;

defined( 'ABSPATH' ) || exit;

/** Vista previa pública: /{base}/p/qr/{token}[/svg|/png]. Token aleatorio y revocable. */
final class PublicView {
	public static function render( string $token, string $variant ): bool {
		$id = Module::type()->find_by_token( $token );
		$q  = $id ? Module::type()->get( $id ) : null;
		if ( ! $q || 'active' !== $q['status'] ) {
			return false;
		}
		if ( in_array( $variant, array( 'svg', 'png' ), true ) ) {
			$img = bxc_core_service( 'qr.service' )->image( $id, $variant );
			if ( is_wp_error( $img ) ) {
				return false;
			}
			header( 'Content-Type: ' . $img['mime'] );
			header( 'Content-Disposition: ' . ( isset( $_GET['dl'] ) ? 'attachment' : 'inline' ) . '; filename="' . $img['filename'] . '"' ); // phpcs:ignore WordPress.Security.NonceVerification
			header( "Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox" );
			header( 'Cache-Control: public, max-age=300' );
			echo $img['content']; // phpcs:ignore WordPress.Security.EscapeOutput -- imagen generada por el servidor.
			return true;
		}
		if ( 'view' !== $variant ) {
			return false;
		}
		$svg = bxc_core_service( 'qr.service' )->image( $id, 'svg', 640 );
		if ( is_wp_error( $svg ) ) {
			return false;
		}
		$base = Router::public_url( Module::ID, $token );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( "Content-Security-Policy: default-src 'none'; img-src data: 'self'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'" );
		$dest = $q['final_url'] && preg_match( '#^https?://#i', $q['final_url'] ) ? $q['final_url'] : '';
		?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?php echo esc_html( $q['name'] ); ?> · Código QR</title>
<style>
:root{--bg:#f4f6fb;--card:#fff;--tx:#111827;--mu:#6b7280;--bd:#e5e7eb;--ac:#2563eb}
@media (prefers-color-scheme:dark){:root{--bg:#0b1020;--card:#121a2e;--tx:#e5e7eb;--mu:#9aa3b2;--bd:#26304a;--ac:#60a5fa}}
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;background:var(--bg);color:var(--tx);font:15px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;padding:24px 16px}
.c{background:var(--card);border:1px solid var(--bd);border-radius:16px;padding:28px;max-width:440px;width:100%;text-align:center;box-shadow:0 10px 30px rgba(0,0,0,.06)}
h1{font-size:20px;margin:0 0 4px}.m{color:var(--mu);font-size:13px;margin:0 0 20px;word-break:break-all}
.q{background:#fff;border-radius:12px;padding:12px;display:inline-block;max-width:100%}.q svg{width:100%;height:auto;max-width:320px;display:block}
.a{display:flex;gap:8px;justify-content:center;flex-wrap:wrap;margin-top:20px}
.a a{display:inline-flex;align-items:center;padding:9px 14px;border-radius:8px;border:1px solid var(--bd);color:var(--tx);text-decoration:none;font-weight:600;font-size:14px}
.a a.p{background:var(--ac);border-color:var(--ac);color:#fff}
</style></head><body><main class="c">
<h1><?php echo esc_html( $q['name'] ); ?></h1>
<p class="m"><?php echo $dest ? esc_html( $dest ) : esc_html( Payload::TYPES[ $q['content_type'] ] ?? '' ); ?></p>
<div class="q"><?php echo $svg['content']; // phpcs:ignore WordPress.Security.EscapeOutput -- SVG generado por el servidor, sin contenido de usuario. ?></div>
<div class="a">
<?php if ( $dest ) : ?><a class="p" href="<?php echo esc_url( $dest ); ?>" rel="noopener noreferrer">Abrir destino</a><?php endif; ?>
<a href="<?php echo esc_url( $base . '/svg?dl=1' ); ?>">Descargar SVG</a>
<a href="<?php echo esc_url( $base . '/png?dl=1' ); ?>">Descargar PNG</a>
</div></main></body></html>
		<?php
		return true;
	}
}
