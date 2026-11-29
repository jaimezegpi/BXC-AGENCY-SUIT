<?php
/** BXC EMMS — pruebas de integración. Ejecutar: wp eval-file tests/integration.php */
$GLOBALS['bxc_t'] = array( 'pass' => 0, 'fail' => 0 );
function t( string $name, bool $ok, string $detail = '' ): void {
	$GLOBALS['bxc_t'][ $ok ? 'pass' : 'fail' ]++;
	echo ( $ok ? "  ✓ " : "  ✗ " ) . $name . ( ! $ok && $detail ? " — $detail" : '' ) . "\n";
}
function section( string $s ): void {
	echo "\n$s\n";
}
function rest( string $method, string $route, array $params = array(), ?array $json = null ): WP_REST_Response {
	$r = new WP_REST_Request( $method, '/bxc/v1' . $route );
	foreach ( $params as $k => $v ) {
		$r->set_param( $k, $v );
	}
	if ( null !== $json ) {
		$r->set_header( 'content-type', 'application/json' );
		$r->set_body( wp_json_encode( $json ) );
	}
	return rest_do_request( $r );
}
function done(): void {
	$tot = $GLOBALS['bxc_t'];
	printf( "\nResultado: %d correctas, %d fallidas\n", $tot['pass'], $tot['fail'] );
}
global $wpdb;
$admin = get_user_by( 'login', 'admin' );
wp_set_current_user( $admin->ID );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient%bxc_rl_%'" );
$run    = 'T' . wp_rand( 10000, 99999 );
$sub_id = username_exists( 'bxc_sub' ) ?: wp_create_user( 'bxc_sub', wp_generate_password(), 'sub@example.com' );
$dev_id = username_exists( 'bxc_dev' ) ?: wp_create_user( 'bxc_dev', wp_generate_password(), 'dev@example.com' );
( new WP_User( $dev_id ) )->set_role( 'developer' );
$mkpng = static function ( int $w, int $h, array $rgb ): string {
	$im = imagecreatetruecolor( $w, $h );
	imagefilledrectangle( $im, 0, 0, $w, $h, imagecolorallocate( $im, ...$rgb ) );
	ob_start();
	imagepng( $im );
	imagedestroy( $im );
	return (string) ob_get_clean();
};
$row = static fn( array $widths, array $blocks_per_col ) => array(
	'id'      => 'r' . wp_rand(),
	'columns' => array_map( static fn( $w, $i ) => array( 'id' => 'c' . wp_rand(), 'width' => $w, 'blocks' => $blocks_per_col[ $i ] ?? array() ), $widths, array_keys( $widths ) ),
);
$camp   = rest( 'POST', '/campaigns/items', array(), array( 'name' => "Camp EM $run", 'utm_defaults' => array( 'utm_source' => 'newsletter', 'utm_medium' => 'email', 'utm_campaign' => 'invierno' ) ) )->get_data();
$design = array(
	'settings' => array( 'width' => 600, 'font' => 'georgia', 'bg_color' => '#eeeeee' ),
	'rows'     => array(
		$row( array( 100 ), array( array(
			array( 'id' => 't1', 'type' => 'text', 'html' => '<p>Hola <strong>mundo</strong>. Visite <a href="">nuestra web</a>, <a href="https://example.com/otra?x=1">otra</a>, <a href="mailto:hola@example.com">correo</a> o <a href="javascript:alert(1)">malo</a>.</p><script>alert(1)</script><div onclick="x()">div</div>' ),
			array( 'id' => 'b1', 'type' => 'button', 'text' => 'Comprar', 'link' => '', 'utm_content' => 'boton-principal' ),
		) ) ),
		$row( array( 50, 50 ), array(
			array( array( 'id' => 'i1', 'type' => 'image', 'src' => 'https://cdn.example.com/foto.jpg', 'alt' => 'Foto', 'link' => 'none' ) ),
			array( array( 'id' => 'd1', 'type' => 'divider' ), array( 'id' => 's1', 'type' => 'spacer', 'height' => 30 ), array( 'id' => 'x1', 'type' => 'video' ) ),
		) ),
	),
);

section( '1. Diseño y saneamiento' );
$r = rest( 'POST', '/emms/items', array(), array( 'name' => "Boletín $run", 'subject' => 'Novedades de invierno', 'preheader' => 'Lo nuevo de la temporada', 'general_url' => 'https://example.com/promo', 'campaign_id' => $camp['id'], 'design' => $design, 'tags' => 'boletin, invierno' ) );
$e = $r->get_data();
t( 'Crear emailing → 201', 201 === $r->get_status(), wp_json_encode( $e ) );
$D = $e['design'];
t( 'Ajustes por defecto completados', 600 === $D['settings']['width'] && 'georgia' === $D['settings']['font'] && '#ffffff' === $D['settings']['content_bg'] );
t( 'Anchos de columna normalizados a 100 %', 100.0 === round( array_sum( array_column( $D['rows'][1]['columns'], 'width' ) ), 2 ) );
t( 'Tipo de bloque desconocido descartado', 2 === count( $D['rows'][1]['columns'][1]['blocks'] ) );
$html0 = $D['rows'][0]['columns'][0]['blocks'][0]['html'];
t( 'Texto enriquecido sin <script>, <div> ni eventos', ! str_contains( $html0, '<script' ) && ! str_contains( $html0, '<div' ) && ! str_contains( $html0, 'onclick' ) && str_contains( $html0, '<strong>mundo</strong>' ), $html0 );
t( 'Enlace javascript: eliminado', ! str_contains( $html0, 'javascript' ) );
t( 'Enlaces de bloque: mailto/tel válidos, javascript rechazado', 'mailto:a@b.co' === \BXC\Emms\Design::link( 'mailto:a@b.co?subject=x' ) && 'tel:+56912345678' === \BXC\Emms\Design::link( 'tel:+56 9 1234 5678' ) && '' === \BXC\Emms\Design::link( 'javascript:alert(1)' ) );
$big = array( 'rows' => array_fill( 0, 50, array( 'columns' => array_fill( 0, 6, array( 'width' => 10, 'blocks' => array_fill( 0, 40, array( 'type' => 'spacer' ) ) ) ) ) ) );
$bs  = \BXC\Emms\Design::sanitize( $big );
t( 'Límites: 40 filas, 4 columnas, 30 bloques', 40 === count( $bs['rows'] ) && 4 === count( $bs['rows'][0]['columns'] ) && 30 === count( $bs['rows'][0]['columns'][0]['blocks'] ) );
$cl = \BXC\Emms\Design::sanitize( array( 'settings' => array( 'width' => 5000, 'bg_color' => 'red;x' ) ) );
t( 'Ancho acotado y color inválido reemplazado', $cl['settings']['width'] <= 800 && preg_match( '/^#[0-9a-f]{6}$/', $cl['settings']['bg_color'] ) );
t( 'Etiquetas guardadas', array( 'boletin', 'invierno' ) === $e['tags'] );

section( '2. URL general, UTM y enlaces' );
$q = array();
parse_str( (string) wp_parse_url( $e['final_url'], PHP_URL_QUERY ), $q );
t( 'URL general hereda UTM de la campaña', 'newsletter' === ( $q['utm_source'] ?? '' ) && 'invierno' === ( $q['utm_campaign'] ?? '' ), $e['final_url'] );
$html = bxc_core_service( 'emms.service' )->html( $e['id'] );
t( 'HTML generado y guardado en el registro', is_string( $html ) && str_contains( $html, 'Novedades de invierno' ) && get_post( $e['id'] )->post_content === $html );
t( 'Enlace de texto vacío → URL general con UTM', str_contains( $html, 'href="' . esc_attr( $e['final_url'] ) . '"' ) );
t( 'Enlace propio recibe UTM y conserva sus parámetros', (bool) preg_match( '#href="https://example\.com/otra\?x=1&amp;utm_source=newsletter[^"]*"#', $html ), $html );
t( 'Destino no admitido en texto queda sin enlace', (bool) preg_match( '#<a style="[^"]*">malo</a>#', $html ) && ! str_contains( $html, 'href="http://alert' ) && ! str_contains( $html, 'javascript:' ) );
t( 'mailto se mantiene sin UTM', str_contains( $html, 'href="mailto:hola@example.com"' ) );
t( 'Botón sin enlace usa la URL general con utm_content propio', (bool) preg_match( '#href="https://example\.com/promo\?[^"]*utm_content=boton-principal#', $html ) );
t( 'Enlaces con target _blank y estilo en línea', str_contains( $html, 'target="_blank" rel="noopener" style="color:' ) );
t( 'Imagen con enlace "Sin enlace" no se envuelve en <a>', ! preg_match( '#<a [^>]*><img[^>]*foto\.jpg#', $html ) );
$u2 = rest( 'PUT', '/emms/items/' . $e['id'], array(), array( 'utm' => array( 'utm_source' => 'mailchimp' ) ) )->get_data();
t( 'Cambiar UTM regenera el HTML', str_contains( bxc_core_service( 'emms.service' )->html( $e['id'] ), 'utm_source=mailchimp' ) && str_contains( $u2['final_url'], 'utm_source=mailchimp' ) );
$hist = array_column( rest( 'GET', '/emms/items/' . $e['id'] . '/history' )->get_data()['items'], 'action' );
t( 'Auditoría registra cambio de URL general', in_array( 'general_url_changed', $hist, true ), wp_json_encode( $hist ) );
t( 'URL general inválida → 400', 400 === rest( 'POST', '/emms/items', array(), array( 'name' => 'x', 'general_url' => 'javascript:alert(1)' ) )->get_status() );
$nog = rest( 'POST', '/emms/items', array(), array( 'name' => "Sin URL $run", 'design' => $design ) )->get_data();
$hn  = bxc_core_service( 'emms.service' )->html( $nog['id'] );
t( 'Sin URL general: botón con "#" y advertencia de enlace', str_contains( $hn, 'href="#"' ) && str_contains( implode( ' ', $nog['validation']['warnings'] ), 'sin destino' ), wp_json_encode( $nog['validation']['warnings'] ) );

section( '3. Compatibilidad del HTML' );
$dom = new DOMDocument();
libxml_use_internal_errors( true );
$ok_dom = $dom->loadHTML( $html );
libxml_clear_errors();
t( 'Doctype XHTML y UTF-8', str_starts_with( $html, '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN"' ) && str_contains( $html, 'charset=UTF-8' ) );
t( 'Condicionales MSO (DPI y tabla fantasma)', str_contains( $html, '<o:PixelsPerInch>96</o:PixelsPerInch>' ) && str_contains( $html, '<!--[if mso]>' ) );
t( 'Botón a prueba de Outlook (VML)', str_contains( $html, '<v:roundrect' ) );
t( 'Sin flexbox, grid, position ni float', ! preg_match( '/display\s*:\s*(flex|grid)|position\s*:|float\s*:/i', $html ) );
t( 'Sin <script>, <form>, <iframe> ni eventos', ! preg_match( '/<(script|form|iframe)\b|\son[a-z]+\s*=/i', $html ) );
t( 'Media query responsive para columnas', str_contains( $html, '@media only screen and (max-width:620px)' ) && str_contains( $html, 'class="bx-col"' ) );
t( 'Preheader oculto incluido', str_contains( $html, 'Lo nuevo de la temporada' ) && str_contains( $html, 'mso-hide:all' ) );
t( 'HTML final sin marcadores del editor', ! str_contains( $html, 'data-bx-id' ) );
t( 'Imagen con width, alt y display:block', (bool) preg_match( '#<img [^>]*src="https://cdn\.example\.com/foto\.jpg"[^>]*width="\d+"[^>]*>#', $html ) && str_contains( $html, 'alt="Foto"' ) );
t( 'Fuente del diseño aplicada', str_contains( $html, 'Georgia' ) );
t( 'Validación: estado válido', 'valid' === $e['validation']['state'] && ! $e['validation']['errors'], wp_json_encode( $e['validation'] ) );
$emp = rest( 'POST', '/emms/items', array(), array( 'name' => "Vacío $run", 'design' => array( 'rows' => array() ) ) )->get_data();
t( 'Emailing sin contenido → validación con error', 'invalid' === $emp['validation']['state'] && in_array( 'El emailing no tiene contenido.', $emp['validation']['errors'], true ) );
t( 'Falta asunto y preheader → advertencias', str_contains( implode( ' ', $emp['validation']['warnings'] ), 'Falta el asunto' ) );
$noalt = $design;
$noalt['rows'][1]['columns'][0]['blocks'][0]['alt'] = '';
$na    = rest( 'POST', '/emms/items', array(), array( 'name' => "Sin alt $run", 'subject' => 's', 'preheader' => 'p', 'general_url' => 'https://example.com', 'design' => $noalt ) )->get_data();
t( 'Imagen sin alt → advertencia', 'warning' === $na['validation']['state'] && str_contains( implode( ' ', $na['validation']['warnings'] ), 'sin texto alternativo' ) );
$bad = \BXC\Emms\Checker::check( '<html><body><div style="display:flex"><img src="/rel.png"><script>x</script></div></body></html>', \BXC\Emms\Design::sanitize( $design ), array(), array( 'subject' => 's', 'preheader' => 'p' ) );
t( 'Validador detecta flex, script, ruta relativa y falta de width', 'invalid' === $bad['state'] && 4 <= count( $bad['errors'] ), wp_json_encode( $bad['errors'] ) );
$heavy = \BXC\Emms\Checker::check( $html . str_repeat( '<!-- relleno -->', 8000 ), \BXC\Emms\Design::sanitize( $design ), array(), array( 'subject' => 's', 'preheader' => 'p' ) );
t( 'Validador advierte recorte de Gmail (>102 KB)', str_contains( implode( ' ', $heavy['warnings'] ), 'Gmail' ) );
$wide = rest( 'POST', '/emms/render', array(), array( 'name' => 'w', 'subject' => 's', 'preheader' => 'p', 'design' => array_merge( $design, array( 'settings' => array( 'width' => 760 ) ) ) ) )->get_data();
t( 'Ancho mayor de 640 px → advertencia', str_contains( implode( ' ', $wide['validation']['warnings'] ), '640' ) );
t( 'Filtro por validación', 0 === count( array_filter( rest( 'GET', '/emms/items', array( 'validation' => 'invalid', 'search' => $run ) )->get_data()['items'], static fn( $i ) => 'invalid' !== $i['validation']['state'] ) ) && 1 <= rest( 'GET', '/emms/items', array( 'validation' => 'invalid', 'search' => $run ) )->get_data()['total'] );

section( '4. Vista previa del editor' );
$pr = rest( 'POST', '/emms/render', array(), array( 'name' => 'Prev', 'subject' => 'S', 'general_url' => 'https://example.com', 'design' => $design ) );
$pd = $pr->get_data();
t( 'Render en vivo → 200 con HTML de vista previa', 200 === $pr->get_status() && str_contains( $pd['preview'], 'data-bx-id="t1"' ) && str_contains( $pd['preview'], '[data-bx-sel]' ) );
t( 'Render devuelve diseño saneado y validación', isset( $pd['design']['rows'], $pd['validation']['state'] ) );
t( 'Render con URL inválida → 400', 400 === rest( 'POST', '/emms/render', array(), array( 'general_url' => 'ftp://x', 'design' => $design ) )->get_status() );
t( 'Render no crea registros', (int) rest( 'GET', '/emms/items', array( 'search' => 'Prev' ) )->get_data()['total'] === 0 );

section( '5. Miniatura' );
$thumb_id = (int) get_post_meta( $e['id'], '_bxc_emms_thumb', true );
$tr       = rest( 'GET', '/emms/items/' . $e['id'] . '/thumbnail' );
$tinfo    = getimagesizefromstring( (string) $tr->get_data() );
t( 'Miniatura PNG generada al guardar', $thumb_id > 0 && 'image/png' === ( $tr->get_headers()['Content-Type'] ?? '' ) && 320 === ( $tinfo[0] ?? 0 ) );
t( 'Miniatura recortada al contenido (160–420 px)', $tinfo[1] >= 160 && $tinfo[1] <= 420, (string) $tinfo[1] );
rest( 'PUT', '/emms/items/' . $e['id'], array(), array( 'notes' => 'solo notas' ) );
t( 'Cambio sin diseño no regenera la miniatura', $thumb_id === (int) get_post_meta( $e['id'], '_bxc_emms_thumb', true ) );
$d2                                      = $e['design'];
$d2['rows'][0]['bg_color']               = '#ff0000';
rest( 'PUT', '/emms/items/' . $e['id'], array(), array( 'design' => $d2 ) );
$thumb2 = (int) get_post_meta( $e['id'], '_bxc_emms_thumb', true );
t( 'Cambio de diseño regenera la miniatura y elimina la anterior', $thumb2 > 0 && $thumb2 !== $thumb_id && ! bxc_core_service( 'media' )->get( $thumb_id ) );

section( '6. Imágenes de la biblioteca (ASSETS)' );
if ( bxc_core()->modules()->is_active( 'assets' ) ) {
	$as   = bxc_core_service( 'assets.service' );
	$pub  = $as->import_contents( $mkpng( 600, 300, array( 200, 30, 30 ) ), "banner-$run.png", array( 'shared' => true ) );
	$priv = $as->import_contents( $mkpng( 100, 100, array( 0, 0, 0 ) ), "privada-$run.png", array( 'shared' => false ) );
	$da   = $design;
	$da['rows'][1]['columns'][0]['blocks'][0] = array( 'id' => 'ia', 'type' => 'image', 'asset_id' => $pub, 'alt' => 'Banner' );
	$da['rows'][1]['columns'][1]['blocks'][]  = array( 'id' => 'ib', 'type' => 'image', 'asset_id' => $priv, 'alt' => 'Privada' );
	$ea   = rest( 'POST', '/emms/items', array(), array( 'name' => "Con recursos $run", 'subject' => 's', 'preheader' => 'p', 'general_url' => 'https://example.com', 'design' => $da ) )->get_data();
	$ha   = bxc_core_service( 'emms.service' )->html( $ea['id'] );
	t( 'Imagen de ASSETS usa su URL pública absoluta', str_contains( $ha, 'src="' . esc_attr( $as->get( $pub )['url'] ) . '"' ) );
	t( 'Imagen no compartida → advertencia', str_contains( implode( ' ', $ea['validation']['warnings'] ), 'no está compartida' ), wp_json_encode( $ea['validation']['warnings'] ) );
	$usage = rest( 'GET', '/assets/items/' . $pub . '/usage' )->get_data();
	t( 'ASSETS registra el uso por el emailing', in_array( 'emms', array_column( (array) ( $usage['usage'] ?? array() ), 'module' ), true ), wp_json_encode( $usage ) );
	$zr = rest( 'GET', '/emms/items/' . $ea['id'] . '/zip' );
	$zf = wp_tempnam( 'e.zip' );
	file_put_contents( $zf, $zr->get_data() );
	$za    = new ZipArchive();
	$names = array();
	if ( true === $za->open( $zf ) ) {
		for ( $i = 0; $i < $za->numFiles; $i++ ) {
			$names[] = $za->getNameIndex( $i );
		}
	}
	$slug = sanitize_title( "Con recursos $run" );
	t( 'ZIP: index.html, index-online.html, LEEME e imágenes', in_array( "$slug/index.html", $names, true ) && in_array( "$slug/index-online.html", $names, true ) && in_array( "$slug/LEEME.txt", $names, true ) && in_array( "$slug/images/privada-" . strtolower( $run ) . ".png", $names, true ) && 2 === count( preg_grep( '#^' . preg_quote( $slug, '#' ) . '/images/[a-z0-9_-]+\.png$#', $names ) ), wp_json_encode( $names ) );
	t( 'ZIP sin recorridos de directorio', 0 === count( array_filter( $names, static fn( $n ) => str_contains( $n, '..' ) || str_starts_with( $n, '/' ) ) ) );
	$local = (string) $za->getFromName( "$slug/index.html" );
	t( 'index.html usa rutas locales images/…', (bool) preg_match( '#src="images/[a-z0-9_-]+\.png"#', $local ) && ! str_contains( $local, $as->get( $pub )['url'] ) );
	t( 'index-online.html conserva URLs absolutas', str_contains( (string) $za->getFromName( "$slug/index-online.html" ), $as->get( $pub )['url'] ) );
	t( 'Imágenes del ZIP legibles', false !== getimagesizefromstring( (string) $za->getFromName( array_values( preg_grep( '#/images/#', $names ) )[0] ) ) );
	$za->close();
	wp_delete_file( $zf );
	$e3 = rest( 'POST', '/emms/items', array(), array( 'name' => "Miniatura local $run", 'design' => array( 'rows' => array( $row( array( 100 ), array( array( array( 'type' => 'image', 'asset_id' => $pub, 'alt' => 'b', 'padding' => array( 0, 0, 0, 0 ) ) ) ) ) ) ) ) )->get_data();
	$tp = bxc_core_service( 'emms.service' )->thumbnail( $e3['id'] );
	$ti = imagecreatefromstring( $tp['content'] );
	$px = imagecolorsforindex( $ti, imagecolorat( $ti, 160, 40 ) );
	t( 'Miniatura dibuja la imagen local de la biblioteca', $px['red'] > 150 && $px['green'] < 80, wp_json_encode( $px ) );
	rest( 'DELETE', '/emms/items/' . $ea['id'] );
	t( 'Eliminar emailing libera el uso del recurso', array() === $as->used_by( 'emms', (int) $ea['id'] ) );
} else {
	echo "  (ASSETS inactivo: sección omitida)\n";
}

section( '7. Exportación HTML' );
$hr = rest( 'GET', '/emms/items/' . $e['id'] . '/html' );
t( 'HTML para la ficha (JSON)', 200 === $hr->get_status() && str_starts_with( $hr->get_data()['html'], '<!DOCTYPE' ) );
$hd = rest( 'GET', '/emms/items/' . $e['id'] . '/html', array( 'download' => 1 ) );
t( 'Descarga HTML como adjunto con nosniff', str_starts_with( $hd->get_headers()['Content-Type'], 'text/html' ) && str_starts_with( $hd->get_headers()['Content-Disposition'], 'attachment' ) && 'nosniff' === $hd->get_headers()['X-Content-Type-Options'] );
$zr = rest( 'GET', '/emms/items/' . $e['id'] . '/zip' );
t( 'ZIP sin imágenes de biblioteca → 200', 200 === $zr->get_status() && str_starts_with( (string) $zr->get_data(), 'PK' ) );
$rv = rest( 'POST', '/emms/items/' . $e['id'] . '/validate' );
t( 'Revalidar → 200 con fecha', 200 === $rv->get_status() && ! empty( $rv->get_data()['validation']['checked_at'] ), wp_json_encode( $rv->get_data() ) );
$dp = rest( 'POST', '/emms/items/' . $e['id'] . '/duplicate' );
t( 'Duplicar → 201 con el mismo diseño', 201 === $dp->get_status() && wp_json_encode( $dp->get_data()['design'] ) === wp_json_encode( rest( 'GET', '/emms/items/' . $e['id'] )->get_data()['design'] ) );
t( 'Duplicado tiene su propia miniatura', (int) get_post_meta( $dp->get_data()['id'], '_bxc_emms_thumb', true ) > 0 && (int) get_post_meta( $dp->get_data()['id'], '_bxc_emms_thumb', true ) !== $thumb2 );
$st = rest( 'GET', '/emms/stats' )->get_data();
t( 'Estadísticas por estado y validación', isset( $st['draft'] ) || isset( $st['by_status'] ), wp_json_encode( $st ) );

section( '8. Vista pública' );
$pub = rest( 'POST', '/emms/items/' . $e['id'] . '/public' )->get_data();
t( 'Enlace público generado', ! empty( $pub['public_url'] ) && str_contains( $pub['public_url'], '/p/emms/' ) );
$res = wp_remote_get( $pub['public_url'], array( 'timeout' => 15 ) );
if ( ! is_wp_error( $res ) ) {
	t( 'Vista pública sin sesión: HTML idéntico al guardado', 200 === wp_remote_retrieve_response_code( $res ) && wp_remote_retrieve_body( $res ) === bxc_core_service( 'emms.service' )->html( $e['id'] ) );
	t( 'Cabeceras: noindex y CSP restrictiva', str_contains( (string) wp_remote_retrieve_header( $res, 'x-robots-tag' ), 'noindex' ) && str_contains( (string) wp_remote_retrieve_header( $res, 'content-security-policy' ), "script-src 'none'" ) || str_contains( (string) wp_remote_retrieve_header( $res, 'content-security-policy' ), 'sandbox' ) );
	rest( 'PUT', '/emms/items/' . $e['id'], array(), array( 'status' => 'archived' ) );
	t( 'Emailing archivado → 404', 404 === wp_remote_retrieve_response_code( wp_remote_get( $pub['public_url'], array( 'timeout' => 15 ) ) ) );
	rest( 'PUT', '/emms/items/' . $e['id'], array(), array( 'status' => 'sent' ) );
	t( 'Emailing enviado sigue visible', 200 === wp_remote_retrieve_response_code( wp_remote_get( $pub['public_url'], array( 'timeout' => 15 ) ) ) );
	rest( 'DELETE', '/emms/items/' . $e['id'] . '/public' );
	t( 'Enlace revocado → 404', 404 === wp_remote_retrieve_response_code( wp_remote_get( $pub['public_url'], array( 'timeout' => 15 ) ) ) );
} else {
	t( 'Servidor HTTP disponible para la prueba pública', false, $res->get_error_message() );
}
t( 'Resumen del módulo cuenta enviados', ( bxc_core_service( 'summary' )->module_summary( 'emms' )['metrics']['emailings_sent'] ?? 0 ) >= 1 );

section( '9. Permisos y eliminación' );
wp_set_current_user( $sub_id );
t( 'Sin acceso: listar → 403', 403 === rest( 'GET', '/emms/items' )->get_status() );
t( 'Sin acceso: render → 403', 403 === rest( 'POST', '/emms/render', array(), array( 'design' => $design ) )->get_status() );
$viewer = username_exists( 'bxc_emview' ) ?: wp_create_user( 'bxc_emview', wp_generate_password(), 'emv@example.com' );
$vu     = new WP_User( $viewer );
$vu->add_cap( 'bxc_access_suite' );
$vu->add_cap( 'bxc_emms_view' );
wp_set_current_user( 0 );
wp_set_current_user( $viewer );
t( 'Solo lectura: ver HTML y ZIP → 200', 200 === rest( 'GET', '/emms/items/' . $e['id'] . '/html' )->get_status() && 200 === rest( 'GET', '/emms/items/' . $e['id'] . '/zip' )->get_status() );
t( 'Solo lectura: editar → 403', 403 === rest( 'PUT', '/emms/items/' . $e['id'], array(), array( 'name' => 'x' ) )->get_status() );
t( 'Solo lectura: render → 403', 403 === rest( 'POST', '/emms/render', array(), array( 'design' => $design ) )->get_status() );
t( 'Solo lectura: eliminar → 403', 403 === rest( 'DELETE', '/emms/items/' . $e['id'] )->get_status() );
wp_set_current_user( $admin->ID );
$did = $dp->get_data()['id'];
$dth = (int) get_post_meta( $did, '_bxc_emms_thumb', true );
t( 'Eliminar (admin) → 200', 200 === rest( 'DELETE', '/emms/items/' . $did )->get_status() );
t( 'Eliminar borra la miniatura derivada', $dth > 0 && ! bxc_core_service( 'media' )->get( $dth ) );
done();
