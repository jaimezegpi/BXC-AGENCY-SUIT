<?php
/** BXC QR — pruebas de integración. Ejecutar: wp eval-file tests/integration.php */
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
$R   = bxc_core_service( 'qr.renderer' );
$dec = static function ( string $png ): string {
	try {
		return (string) ( new \BXC\Vendor\chillerlan\QRCode\QRCode( new \BXC\Vendor\chillerlan\QRCode\QROptions() ) )->readFromBlob( $png )->data;
	} catch ( \Throwable $e ) {
		return 'ERR:' . $e->getMessage();
	}
};
$mkpng = static function ( int $w, int $h, array $rgb ): string {
	$im = imagecreatetruecolor( $w, $h );
	imagefilledrectangle( $im, 0, 0, $w - 1, $h - 1, imagecolorallocate( $im, ...$rgb ) );
	imagefilledellipse( $im, (int) ( $w / 2 ), (int) ( $h / 2 ), (int) ( $w / 2 ), (int) ( $h / 2 ), imagecolorallocate( $im, 255, 255, 255 ) );
	ob_start();
	imagepng( $im );
	return (string) ob_get_clean();
};

section( '1. Biblioteca y motor de render' );
t( 'Biblioteca con espacio de nombres propio', class_exists( '\BXC\Vendor\chillerlan\QRCode\QRCode' ) && ! class_exists( '\chillerlan\QRCode\QRCode', false ) );
$m = $R->matrix( 'https://example.com', 'M' );
t( 'Matriz generada (versión y tamaño coherentes)', ! is_wp_error( $m ) && $m['size'] === 17 + 4 * $m['version'] );
$svg = $R->svg( 'https://example.com', 'M', array(), 300 );
t( 'SVG válido (XML bien formado)', is_string( $svg ) && false !== @simplexml_load_string( $svg ) && str_contains( $svg, 'viewBox' ) );
$png = $R->png( 'https://example.com', 'M', array(), 512 );
$sz  = getimagesizefromstring( $png );
t( 'PNG del tamaño pedido', 512 === ( $sz[0] ?? 0 ) && 'image/png' === ( $sz['mime'] ?? '' ) );
t( 'PNG decodifica al contenido original', 'https://example.com' === $dec( $png ) );
$styles = array(
	'clásico'     => array(),
	'colores'     => array( 'fg' => '#1d4ed8', 'eye_color' => '#0f172a' ),
	'degradado'   => array( 'fg' => '#1e3a8a', 'gradient' => 'linear', 'gradient_to' => '#7c3aed', 'gradient_angle' => 135 ),
	'radial'      => array( 'fg' => '#000000', 'gradient' => 'radial', 'gradient_to' => '#0f766e' ),
	'esquinas'    => array( 'eye_frame' => 'circle', 'eye_ball' => 'circle' ),
	'redondeados' => array( 'module' => 'rounded', 'eye_frame' => 'rounded', 'eye_ball' => 'rounded' ),
	'puntos'      => array( 'module' => 'dots' ),
	'classy'      => array( 'module' => 'classy' ),
);
foreach ( $styles as $n => $s ) {
	$v = $R->validate( 'https://bxc.example/promo?utm_source=qr', 'Q', $s );
	t( "Estilo $n: validado y decodificado", 'valid' === $v['state'] && $v['decoded'], wp_json_encode( $v['messages'] ) );
}
$ns = \BXC\Qr\Renderer::normalize_style( array( 'fg' => 'red', 'module' => 'x', 'margin' => 1, 'logo_size' => 0.9, 'gradient' => 'zz', 'bg' => '#ABC' ) );
t( 'Estilo saneado (valores inválidos → predeterminados)', '#111827' === $ns['fg'] && 'square' === $ns['module'] && 4 === $ns['margin'] && 0.25 === $ns['logo_size'] && 'none' === $ns['gradient'] && '#aabbcc' === $ns['bg'] );
$low = $R->validate( 'https://example.com', 'M', array( 'fg' => '#c0c0c0' ) );
t( 'Contraste insuficiente → no legible', 'invalid' === $low['state'] && $low['contrast'] < 3 );
$inv = $R->validate( 'https://example.com', 'M', array( 'fg' => '#ffffff', 'bg' => '#000000' ) );
t( 'Colores invertidos → advertencia/no legible', in_array( $inv['state'], array( 'warning', 'invalid' ), true ) && str_contains( implode( ' ', $inv['messages'] ), 'invertidos' ) );
$tr = $R->validate( 'https://example.com', 'M', array( 'transparent' => true ) );
t( 'Fondo transparente → advertencia, pero decodifica', 'warning' === $tr['state'] && $tr['decoded'] );
$tp = $R->png( 'https://example.com', 'M', array( 'transparent' => true ), 256 );
$ti = imagecreatefromstring( $tp );
t( 'PNG transparente conserva canal alfa', 127 === ( imagecolorat( $ti, 1, 1 ) >> 24 & 0x7F ) );
$big = $R->matrix( str_repeat( 'ñ', 1000 ), 'H' );
t( 'Contenido excesivo para la corrección → error claro', is_wp_error( $big ) && str_contains( $big->get_error_message(), 'demasiado largo' ) );
t( 'Logotipo exige corrección H', is_wp_error( $R->matrix( 'x', 'M', 0.2 ) ) );

section( '2. Registros y tipos de contenido' );
$camp = rest( 'POST', '/campaigns/items', array(), array( 'name' => "QR Camp $run", 'utm_defaults' => array( 'utm_source' => 'QR', 'utm_medium' => 'Print' ) ) )->get_data();
$r = rest( 'POST', '/qr/items', array(), array( 'name' => "Afiche $run", 'content_type' => 'url', 'destination' => 'https://example.com/afiche', 'campaign_id' => $camp['id'], 'utm' => array( 'utm_content' => 'A3' ), 'style' => array( 'module' => 'rounded', 'fg' => '#0f172a' ), 'ecc' => 'Q', 'size' => 800, 'tags' => 'impreso' ) );
$q = $r->get_data();
t( 'Crear QR de URL → 201', 201 === $r->get_status(), wp_json_encode( $q ) );
t( 'Hereda UTM de la campaña', str_contains( $q['data'] ?? '', 'utm_source=qr' ) && str_contains( $q['data'], 'utm_medium=print' ) && str_contains( $q['data'], 'utm_content=a3' ), $q['data'] ?? '' );
t( 'Validación automática al guardar (decodificado)', 'valid' === $q['validation']['state'] && true === $q['validation']['decoded'] );
t( 'Campos del registro (tamaño, corrección, formato, fecha)', 800 === $q['size'] && 'Q' === $q['ecc'] && 'both' === $q['export_format'] && ! empty( $q['created_at'] ) );
t( 'Etiqueta de contenido', 'URL de destino' === $q['content_label'] );
$cases = array(
	'text'  => array( array( 'text' => "Hola $run" ), "Hola $run" ),
	'email' => array( array( 'email' => 'ventas@example.com', 'subject' => 'Consulta web' ), 'mailto:ventas@example.com?subject=Consulta%20web' ),
	'phone' => array( array( 'phone' => '+56 9 1234 5678' ), 'tel:+56912345678' ),
	'sms'   => array( array( 'phone' => '+56912345678', 'message' => 'INFO' ), 'SMSTO:+56912345678:INFO' ),
	'wifi'  => array( array( 'ssid' => 'Ofi;na', 'password' => 'clave:segura"1', 'encryption' => 'WPA' ), 'WIFI:T:WPA;S:Ofi\;na;P:clave\:segura\"1;;' ),
);
foreach ( $cases as $type => [ $payload, $expect ] ) {
	$x = rest( 'POST', '/qr/items', array(), array( 'name' => "$type $run", 'content_type' => $type, 'payload' => $payload ) )->get_data();
	t( "Tipo $type codifica el formato estándar", ( $x['data'] ?? '' ) === $expect && 'valid' === ( $x['validation']['state'] ?? '' ), ( $x['data'] ?? wp_json_encode( $x ) ) );
	$ids[ $type ] = $x['id'] ?? 0;
}
t( 'Decodificación del Wi-Fi conserva el escape', $cases['wifi'][1] === $dec( bxc_core_service( 'qr.service' )->image( $ids['wifi'], 'png', 600 )['content'] ) );
foreach ( array(
	'URL inválida'         => array( 'content_type' => 'url', 'destination' => 'javascript:alert(1)' ),
	'Correo inválido'      => array( 'content_type' => 'email', 'payload' => array( 'email' => 'no-es-correo' ) ),
	'Wi-Fi clave corta'    => array( 'content_type' => 'wifi', 'payload' => array( 'ssid' => 'x', 'password' => '123' ) ),
	'Texto vacío'          => array( 'content_type' => 'text', 'payload' => array( 'text' => '  ' ) ),
	'Tipo desconocido'     => array( 'content_type' => 'bitcoin' ),
	'Texto demasiado largo' => array( 'content_type' => 'text', 'ecc' => 'H', 'payload' => array( 'text' => str_repeat( 'ñ', 1000 ) ) ),
) as $label => $body ) {
	$st = rest( 'POST', '/qr/items', array(), array_merge( array( 'name' => 'x' ), $body ) )->get_status();
	t( "$label → 400", 400 === $st, (string) $st );
}
$lowq = rest( 'POST', '/qr/items', array(), array( 'name' => "Gris $run", 'content_type' => 'text', 'payload' => array( 'text' => 'hola' ), 'style' => array( 'fg' => '#cccccc' ) ) );
t( 'QR ilegible se guarda marcado como no legible', 201 === $lowq->get_status() && 'invalid' === $lowq->get_data()['validation']['state'] );
bxc_core_service( 'summary' )->invalidate( 'qr' );
$sm = bxc_core_service( 'summary' )->module_summary( 'qr' );
t( 'Resumen del módulo advierte QR no legibles', 'warning' === ( $sm['status'] ?? '' ) && ( $sm['metrics']['qr_codes'] ?? 0 ) >= 7, wp_json_encode( $sm ) );
t( 'Filtro por validación', 0 === count( array_filter( rest( 'GET', '/qr/items', array( 'validation' => 'invalid', 'per_page' => 100 ) )->get_data()['items'], static fn( $i ) => 'invalid' !== $i['validation']['state'] ) ) );
t( 'Filtro por tipo de contenido', 1 <= rest( 'GET', '/qr/items', array( 'content_type' => 'wifi', 'search' => 'wifi' ) )->get_data()['total'] );
$stats = rest( 'GET', '/qr/stats' )->get_data();
t( 'Estadísticas por validación', isset( $stats['valid'], $stats['invalid'] ) && $stats['invalid'] >= 1 );

section( '3. Integración con URL marcada' );
$url = rest( 'POST', '/url/items', array(), array( 'name' => "URL QR $run", 'original_url' => 'https://example.com/a', 'utm' => array( 'utm_source' => 'flyer' ) ) )->get_data();
$qu  = rest( 'POST', '/qr/items', array(), array( 'name' => "QR de URL $run", 'content_type' => 'url_record', 'url_id' => $url['id'] ) )->get_data();
t( 'QR usa la URL resultante de la URL marcada', ( $qu['data'] ?? '' ) === $url['final_url'] );
t( 'Relación QR → URL registrada', (bool) bxc_core_service( 'relations' )->find( 'qr', $qu['id'], 'url', $url['id'], 'uses' ) );
t( 'URL marcada inexistente → 400', 400 === rest( 'POST', '/qr/items', array(), array( 'name' => 'x', 'content_type' => 'url_record', 'url_id' => 999999 ) )->get_status() );
rest( 'PUT', '/url/items/' . $url['id'], array(), array( 'original_url' => 'https://example.com/b' ) );
$qu2 = rest( 'GET', '/qr/items/' . $qu['id'] )->get_data();
t( 'Cambio en la URL marcada regenera el QR', str_starts_with( $qu2['data'], 'https://example.com/b' ) && 'valid' === $qu2['validation']['state'], $qu2['data'] );
rest( 'DELETE', '/url/items/' . $url['id'] );
$qu3 = rest( 'GET', '/qr/items/' . $qu['id'] )->get_data();
t( 'URL marcada eliminada: el QR conserva el destino como URL directa', 'url' === $qu3['content_type'] && $qu3['data'] === $qu2['data'] && 0 === $qu3['url_id'] );

section( '4. Logotipo' );
add_filter( 'bxc_qr_allow_local_upload', '__return_true' );
$tmp = wp_tempnam( 'logo.png' );
file_put_contents( $tmp, $mkpng( 200, 200, array( 220, 38, 38 ) ) );
$req = new WP_REST_Request( 'POST', '/bxc/v1/qr/logo' );
$req->set_file_params( array( 'file' => array( 'name' => "logo-$run.png", 'tmp_name' => $tmp, 'error' => 0, 'size' => filesize( $tmp ) ) ) );
$lr = rest_do_request( $req );
$logo_id = (int) ( $lr->get_data()['media_id'] ?? 0 );
t( 'Subir logotipo propio → 201', 201 === $lr->get_status() && $logo_id > 0, wp_json_encode( $lr->get_data() ) );
$tmp2 = wp_tempnam( 'l.svg' );
file_put_contents( $tmp2, '<svg xmlns="http://www.w3.org/2000/svg"/>' );
$req2 = new WP_REST_Request( 'POST', '/bxc/v1/qr/logo' );
$req2->set_file_params( array( 'file' => array( 'name' => 'l.svg', 'tmp_name' => $tmp2, 'error' => 0, 'size' => 40 ) ) );
t( 'Logotipo SVG rechazado', 400 === rest_do_request( $req2 )->get_status() );
remove_filter( 'bxc_qr_allow_local_upload', '__return_true' );
$ql = rest( 'POST', '/qr/items', array(), array( 'name' => "Con logo $run", 'content_type' => 'url', 'destination' => 'https://example.com/logo', 'ecc' => 'M', 'style' => array( 'logo_media_id' => $logo_id, 'logo_size' => 0.22, 'module' => 'rounded' ) ) )->get_data();
t( 'Con logotipo se fuerza corrección H (con aviso)', 'H' === ( $ql['ecc'] ?? '' ) && str_contains( implode( ' ', $ql['warnings'] ?? array() ), 'corrección de errores H' ), wp_json_encode( $ql ) );
t( 'QR con logotipo decodifica correctamente', 'valid' === $ql['validation']['state'] && $ql['validation']['decoded'], wp_json_encode( $ql['validation'] ) );
t( 'SVG incrusta el logotipo como imagen embebida', str_contains( bxc_core_service( 'qr.service' )->image( $ql['id'], 'svg' )['content'], 'href="data:image/png;base64,' ) );
$foreign = bxc_core_service( 'media' )->store_contents( $mkpng( 50, 50, array( 0, 0, 0 ) ), 'otro.png', array( 'module' => 'core' ) );
t( 'Archivo de otro módulo no se acepta como logotipo', 400 === rest( 'POST', '/qr/items', array(), array( 'name' => 'x', 'destination' => 'https://example.com', 'style' => array( 'logo_media_id' => $foreign ) ) )->get_status() );
if ( bxc_core()->modules()->is_active( 'assets' ) ) {
	$aid = bxc_core_service( 'assets.service' )->import_contents( $mkpng( 120, 120, array( 37, 99, 235 ) ), "logo-asset-$run.png", array() );
	$qa  = rest( 'POST', '/qr/items', array(), array( 'name' => "Logo recurso $run", 'destination' => 'https://example.com', 'style' => array( 'logo_asset_id' => $aid ) ) )->get_data();
	t( 'Logotipo desde ASSETS (resuelve archivo y valida)', ! empty( $qa['style']['logo_media_id'] ) && $qa['validation']['decoded'], wp_json_encode( $qa ) );
	$usage = rest( 'GET', '/assets/items/' . $aid . '/usage' )->get_data();
	t( 'ASSETS registra el uso del recurso por el QR', in_array( 'qr', array_column( (array) ( $usage['usage'] ?? array() ), 'module' ), true ), wp_json_encode( $usage ) );
	rest( 'PUT', '/qr/items/' . $qa['id'], array(), array( 'style' => array( 'logo_asset_id' => 0 ) ) );
	t( 'Quitar el logotipo libera el uso del recurso', array() === bxc_core_service( 'assets.service' )->used_by( 'qr', (int) $qa['id'] ) );
}

section( '5. Exportación' );
$ir = rest( 'GET', '/qr/items/' . $q['id'] . '/image', array( 'format' => 'png' ) );
$h  = $ir->get_headers();
t( 'Descarga PNG: binario con cabeceras correctas', 'image/png' === ( $h['Content-Type'] ?? '' ) && str_starts_with( $ir->get_data(), "\x89PNG" ) && ! empty( $h['X-BXC-Raw'] ) );
t( 'PNG usa el tamaño del registro', 800 === getimagesizefromstring( $ir->get_data() )[0] );
t( 'PNG descargado decodifica al contenido del registro', $q['data'] === $dec( $ir->get_data() ) );
$is = rest( 'GET', '/qr/items/' . $q['id'] . '/image', array( 'format' => 'svg', 'download' => 1 ) );
t( 'Descarga SVG como adjunto', 'image/svg+xml' === $is->get_headers()['Content-Type'] && str_starts_with( $is->get_headers()['Content-Disposition'], 'attachment' ) && str_starts_with( $is->get_data(), '<svg' ) );
t( 'Cabeceras de seguridad (nosniff, CSP sandbox)', 'nosniff' === $is->get_headers()['X-Content-Type-Options'] && str_contains( $is->get_headers()['Content-Security-Policy'], 'sandbox' ) );
ob_start();
$served = \BXC\Core\Rest\RestApi::serve_raw( false, $is, null, null );
$body   = ob_get_clean();
t( 'Respuesta binaria se envía sin serializar a JSON', true === $served && str_starts_with( $body, '<svg' ) );
$zr = rest( 'GET', '/qr/items/' . $q['id'] . '/zip' );
$zf = wp_tempnam( 'z.zip' );
file_put_contents( $zf, $zr->get_data() );
$za    = new ZipArchive();
$names = array();
if ( true === $za->open( $zf ) ) {
	for ( $i = 0; $i < $za->numFiles; $i++ ) {
		$names[] = $za->getNameIndex( $i );
	}
}
$slug = sanitize_title( "Afiche $run" );
t( 'ZIP con SVG, PNG, información, URL de destino y configuración', array( "$slug.svg", "$slug.png", 'informacion.txt', 'url-destino.txt', 'configuracion.json' ) === $names, wp_json_encode( $names ) );
t( 'ZIP sin rutas ni recorridos de directorio', 0 === count( array_filter( $names, static fn( $n ) => str_contains( $n, '/' ) || str_contains( $n, '..' ) ) ) );
$conf = json_decode( (string) $za->getFromName( 'configuracion.json' ), true );
t( 'Configuración utilizada en JSON', 'Q' === ( $conf['ecc'] ?? '' ) && 'rounded' === ( $conf['style']['module'] ?? '' ) && ! isset( $conf['style']['logo_media_id'] ) );
t( 'URL de destino en el ZIP', trim( (string) $za->getFromName( 'url-destino.txt' ) ) === $q['final_url'] );
t( 'Información incluye validación', str_contains( (string) $za->getFromName( 'informacion.txt' ), 'Validación: Validado' ) );
t( 'PNG del ZIP decodifica', $q['data'] === $dec( (string) $za->getFromName( "$slug.png" ) ) );
$za->close();
$zw = rest( 'GET', '/qr/items/' . $ids['wifi'] . '/zip' );
file_put_contents( $zf, $zw->get_data() );
$za->open( $zf );
t( 'ZIP de Wi-Fi no expone la contraseña en texto', ! str_contains( (string) $za->getFromName( 'informacion.txt' ), 'clave' ) && false === $za->getFromName( 'url-destino.txt' ) );
$za->close();
wp_delete_file( $zf );

section( '6. Vista previa, revalidación y duplicado' );
$pv = rest( 'POST', '/qr/preview', array(), array( 'content_type' => 'url', 'destination' => 'https://example.com/p', 'campaign_id' => $camp['id'], 'style' => array( 'module' => 'dots' ) ) );
$pd = $pv->get_data();
t( 'Vista previa en vivo (SVG + datos, sin guardar)', 200 === $pv->get_status() && str_starts_with( $pd['svg'], '<svg' ) && str_contains( $pd['data'], 'utm_source=qr' ) && false === $pd['validation']['decoded'] );
t( 'Vista previa con error de contenido → 400', 400 === rest( 'POST', '/qr/preview', array(), array( 'content_type' => 'email', 'payload' => array( 'email' => 'x' ) ) )->get_status() );
$rv = rest( 'POST', '/qr/items/' . $q['id'] . '/validate' );
t( 'Revalidar actualiza la fecha de verificación', 200 === $rv->get_status() && $rv->get_data()['validation']['checked_at'] >= $q['validation']['checked_at'] );
$dp = rest( 'POST', '/qr/items/' . $q['id'] . '/duplicate' );
t( 'Duplicar QR → 201 con mismo contenido', 201 === $dp->get_status() && $dp->get_data()['data'] === $q['data'] );
$hist = array_column( rest( 'GET', '/qr/items/' . $q['id'] . '/history' )->get_data()['items'], 'action' );
t( 'Historial registra exportación', in_array( 'exported', $hist, true ), wp_json_encode( $hist ) );

section( '7. Vista previa pública' );
$pub = rest( 'POST', '/qr/items/' . $q['id'] . '/public' )->get_data();
t( 'Enlace público generado', ! empty( $pub['public_url'] ) && str_contains( $pub['public_url'], '/p/qr/' ) );
$hr = wp_remote_get( $pub['public_url'], array( 'timeout' => 15 ) );
if ( ! is_wp_error( $hr ) ) {
	$hb = wp_remote_retrieve_body( $hr );
	t( 'Página pública sin sesión (200, SVG, noindex)', 200 === wp_remote_retrieve_response_code( $hr ) && str_contains( $hb, '<svg' ) && str_contains( $hb, esc_html( "Afiche $run" ) ) && str_contains( (string) wp_remote_retrieve_header( $hr, 'x-robots-tag' ), 'noindex' ) );
	$hp = wp_remote_get( $pub['public_url'] . '/png', array( 'timeout' => 15 ) );
	t( 'PNG público descargable y legible', 'image/png' === wp_remote_retrieve_header( $hp, 'content-type' ) && $q['data'] === $dec( wp_remote_retrieve_body( $hp ) ) );
	rest( 'PUT', '/qr/items/' . $q['id'], array(), array( 'status' => 'archived' ) );
	t( 'QR archivado → enlace público 404', 404 === wp_remote_retrieve_response_code( wp_remote_get( $pub['public_url'], array( 'timeout' => 15 ) ) ) );
	rest( 'PUT', '/qr/items/' . $q['id'], array(), array( 'status' => 'active' ) );
	rest( 'DELETE', '/qr/items/' . $q['id'] . '/public' );
	t( 'Enlace revocado → 404', 404 === wp_remote_retrieve_response_code( wp_remote_get( $pub['public_url'], array( 'timeout' => 15 ) ) ) );
} else {
	t( 'Servidor HTTP disponible para la prueba pública', false, $hr->get_error_message() );
}

section( '8. Permisos' );
wp_set_current_user( $sub_id );
t( 'Sin acceso: listar → 403', 403 === rest( 'GET', '/qr/items' )->get_status() );
t( 'Sin acceso: imagen → 403', 403 === rest( 'GET', '/qr/items/' . $q['id'] . '/image' )->get_status() );
$viewer = username_exists( 'bxc_qrview' ) ?: wp_create_user( 'bxc_qrview', wp_generate_password(), 'qrv@example.com' );
$vu     = new WP_User( $viewer );
$vu->add_cap( 'bxc_access_suite' );
$vu->add_cap( 'bxc_qr_view' );
wp_set_current_user( 0 );
wp_set_current_user( $viewer );
t( 'Solo lectura: descargar ZIP → 200', 200 === rest( 'GET', '/qr/items/' . $q['id'] . '/zip' )->get_status() );
t( 'Solo lectura: crear → 403', 403 === rest( 'POST', '/qr/items', array(), array( 'name' => 'x', 'destination' => 'https://example.com' ) )->get_status() );
t( 'Solo lectura: vista previa → 403', 403 === rest( 'POST', '/qr/preview', array(), array( 'destination' => 'https://example.com' ) )->get_status() );
t( 'Solo lectura: subir logotipo → 403', 403 === rest( 'POST', '/qr/logo' )->get_status() );
t( 'Solo lectura: eliminar → 403', 403 === rest( 'DELETE', '/qr/items/' . $q['id'] )->get_status() );
wp_set_current_user( $admin->ID );
t( 'Eliminar (admin) → 200', 200 === rest( 'DELETE', '/qr/items/' . $dp->get_data()['id'] )->get_status() );
done();
