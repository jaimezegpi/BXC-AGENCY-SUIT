<?php
/** BXC QR-CARD — pruebas de integración. Ejecutar: wp eval-file tests/integration.php */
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
$dec = static function ( string $png ): string {
	try {
		return (string) ( new \BXC\Vendor\chillerlan\QRCode\QRCode( new \BXC\Vendor\chillerlan\QRCode\QROptions() ) )->readFromBlob( $png )->data;
	} catch ( \Throwable $e ) {
		return 'ERR';
	}
};
$mkimg = static function ( int $w, int $h ): string {
	$im = imagecreatetruecolor( $w, $h );
	imagefilledrectangle( $im, 0, 0, $w - 1, $h - 1, imagecolorallocate( $im, 30, 64, 175 ) );
	ob_start();
	imagejpeg( $im, null, 85 );
	return (string) ob_get_clean();
};

section( '1. vCard' );
$base = array( 'first_name' => 'Ana', 'last_name' => 'Pérez', 'job_title' => 'Directora, Marketing', 'company' => 'ACME; Ltda', 'phone' => '+5622123456', 'mobile' => '+56987654321', 'email' => 'ana@example.com', 'website' => 'https://example.com', 'street' => 'Av. Uno 123', 'city' => 'Santiago', 'region' => 'RM', 'postal_code' => '7500000', 'country' => 'Chile', 'socials' => array( array( 'network' => 'linkedin', 'url' => 'https://linkedin.com/in/ana' ) ), 'about' => "Línea 1\nLínea 2" );
$vc   = \BXC\QrCard\Vcard::build( $base );
t( 'Estructura vCard 3.0', str_starts_with( $vc, "BEGIN:VCARD\r\nVERSION:3.0\r\n" ) && str_ends_with( $vc, "END:VCARD\r\n" ) );
t( 'Campos N y FN', str_contains( $vc, "N:Pérez;Ana;;;\r\n" ) && str_contains( $vc, "FN:Ana Pérez\r\n" ) );
t( 'Escape de coma, punto y coma y saltos de línea', str_contains( $vc, 'TITLE:Directora\, Marketing' ) && str_contains( $vc, 'ORG:ACME\; Ltda' ) && str_contains( $vc, 'NOTE:Línea 1\nLínea 2' ) );
t( 'Teléfonos, correo, web y dirección', str_contains( $vc, 'TEL;TYPE=CELL:+56987654321' ) && str_contains( $vc, 'TEL;TYPE=WORK,VOICE:+5622123456' ) && str_contains( $vc, 'EMAIL;TYPE=INTERNET,WORK:ana@example.com' ) && str_contains( $vc, 'URL:https://example.com' ) && str_contains( $vc, 'ADR;TYPE=WORK:;;Av. Uno 123;Santiago;RM;7500000;Chile' ) );
t( 'Redes sociales (X-SOCIALPROFILE)', str_contains( $vc, 'X-SOCIALPROFILE;TYPE=linkedin:https://linkedin.com/in/ana' ) );
$long = \BXC\QrCard\Vcard::build( array_merge( $base, array( 'about' => str_repeat( 'ñandú ', 40 ) ) ) );
$ok   = true;
foreach ( explode( "\r\n", $long ) as $ln ) {
	$ok = $ok && strlen( $ln ) <= 75 && mb_check_encoding( $ln, 'UTF-8' );
}
t( 'Líneas plegadas a 75 octetos sin romper UTF-8', $ok );
$compact = \BXC\QrCard\Vcard::build( $base, null, true );
t( 'vCard del QR compacta (sin NOTE ni REV)', ! str_contains( $compact, 'NOTE:' ) && ! str_contains( $compact, 'REV:' ) && strlen( $compact ) < strlen( $vc ) );

section( '2. Registros' );
$r = rest( 'POST', '/qrcard/items', array(), array_merge( $base, array( 'first_name' => "Ana $run", 'design' => 'modern', 'accent' => '#7c3aed', 'socials' => array( array( 'network' => 'linkedin', 'url' => 'https://linkedin.com/in/ana' ), array( 'network' => 'whatsapp', 'url' => '+56 9 8765 4321' ), array( 'network' => 'bad', 'url' => 'https://x' ), array( 'network' => 'x', 'url' => 'javascript:alert(1)' ) ) ) ) );
$c = $r->get_data();
t( 'Crear tarjeta → 201', 201 === $r->get_status(), wp_json_encode( $c ) );
t( 'Nombre completo como título', "Ana $run Pérez" === ( $c['name'] ?? '' ) );
t( 'Redes saneadas (WhatsApp → wa.me, inválidas descartadas)', 2 === count( $c['socials'] ) && 'https://wa.me/56987654321' === $c['socials'][1]['url'] );
t( 'QR contiene la vCard y se valida decodificando', str_starts_with( $c['vcard'], 'BEGIN:VCARD' ) && 'valid' === $c['validation']['state'] && $c['validation']['decoded'] );
$png = bxc_core_service( 'qrcard.service' )->image( $c['id'], 'png', 1024 );
t( 'El PNG del QR decodifica a la vCard (sin conexión)', $c['vcard'] === $dec( $png['content'] ) );
t( 'Diseño y acento guardados', 'modern' === $c['design'] && '#7c3aed' === $c['accent'] && 'Moderno' === $c['design_label'] );
t( 'Sin datos de contacto → 400', 400 === rest( 'POST', '/qrcard/items', array(), array( 'first_name' => 'X' ) )->get_status() );
t( 'Nombre obligatorio → 400', 400 === rest( 'POST', '/qrcard/items', array(), array( 'email' => 'a@b.co' ) )->get_status() );
t( 'Correo inválido → 400', 400 === rest( 'POST', '/qrcard/items', array(), array( 'first_name' => 'X', 'email' => 'no-correo' ) )->get_status() );
t( 'Sitio web inválido → 400', 400 === rest( 'POST', '/qrcard/items', array(), array( 'first_name' => 'X', 'website' => 'javascript:alert(1)' ) )->get_status() );
t( 'Diseño desconocido → clásico', 'classic' === rest( 'POST', '/qrcard/items', array(), array( 'first_name' => "D $run", 'email' => 'd@example.com', 'design' => 'zzz' ) )->get_data()['design'] );
$st = rest( 'POST', '/qrcard/items', array(), array( 'first_name' => "Estilo $run", 'email' => 'e@example.com', 'qr_style' => array( 'module' => 'dots', 'eye_frame' => 'circle', 'fg' => '#7c3aed', 'logo_media_id' => 99 ) ) )->get_data();
t( 'Estilo de QR aplicado y sin logotipo', 'dots' === $st['qr_style']['module'] && 0 === $st['qr_style']['logo_media_id'] && $st['validation']['decoded'] );
t( 'Datos excesivos para el QR → 400', 400 === rest( 'POST', '/qrcard/items', array(), array( 'first_name' => str_repeat( 'ñ', 80 ), 'last_name' => str_repeat( 'ñ', 80 ), 'company' => str_repeat( 'ñ', 120 ), 'job_title' => str_repeat( 'ñ', 120 ), 'street' => str_repeat( 'ñ', 150 ), 'email' => 'a@b.co', 'qr_ecc' => 'H', 'socials' => array_fill( 0, 10, array( 'network' => 'other', 'url' => 'https://example.com/' . str_repeat( 'a', 200 ) ) ) ) )->get_status() );

section( '3. Fotografía y logotipo' );
add_filter( 'bxc_qrcard_allow_local_upload', '__return_true' );
$up = static function ( string $name, string $bytes ) {
	$tmp = wp_tempnam( $name );
	file_put_contents( $tmp, $bytes );
	$q = new WP_REST_Request( 'POST', '/bxc/v1/qrcard/image' );
	$q->set_file_params( array( 'file' => array( 'name' => $name, 'tmp_name' => $tmp, 'error' => 0, 'size' => strlen( $bytes ) ) ) );
	return rest_do_request( $q );
};
$ph = $up( "foto-$run.jpg", $mkimg( 900, 700 ) );
t( 'Subir fotografía → 201', 201 === $ph->get_status() );
$lg = $up( "logo-$run.jpg", $mkimg( 300, 100 ) );
t( 'SVG rechazado como imagen', 400 === $up( 'x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>' )->get_status() );
remove_filter( 'bxc_qrcard_allow_local_upload', '__return_true' );
$u = rest( 'PUT', '/qrcard/items/' . $c['id'], array(), array( 'photo_media_id' => $ph->get_data()['media_id'], 'logo_media_id' => $lg->get_data()['media_id'] ) )->get_data();
t( 'Tarjeta con foto y logotipo (URLs de vista)', ! empty( $u['photo_url'] ) && ! empty( $u['logo_url'] ) );
t( 'La foto no se incluye en el QR', $u['vcard'] === $c['vcard'] );
$vcf = bxc_core_service( 'qrcard.service' )->vcf( $c['id'] );
t( 'VCF incluye foto JPEG en base64', str_contains( $vcf['content'], 'PHOTO;ENCODING=b;TYPE=JPEG:' ) && 'text/vcard; charset=utf-8' === $vcf['mime'] );
t( 'VCF incluye información adicional', str_contains( $vcf['content'], 'NOTE:Línea 1\nLínea 2' ) );
$foreign = bxc_core_service( 'media' )->store_contents( $mkimg( 20, 20 ), 'otro.jpg', array( 'module' => 'core' ) );
t( 'Imagen de otro módulo rechazada', 400 === rest( 'PUT', '/qrcard/items/' . $c['id'], array(), array( 'photo_media_id' => $foreign ) )->get_status() );
if ( bxc_core()->modules()->is_active( 'assets' ) ) {
	$aid = bxc_core_service( 'assets.service' )->import_contents( $mkimg( 200, 200 ), "retrato-$run.jpg", array() );
	$ua  = rest( 'PUT', '/qrcard/items/' . $st['id'], array(), array( 'photo_asset_id' => $aid ) )->get_data();
	t( 'Fotografía desde ASSETS', ! empty( $ua['photo_media_id'] ) && ! empty( $ua['photo_url'] ) );
	t( 'ASSETS registra el uso por la tarjeta', in_array( (int) $st['id'], array_column( array_filter( bxc_core_service( 'assets.service' )->usage( $aid ), static fn( $x ) => 'qrcard' === $x['module'] ), 'record_id' ), true ) );
}

section( '4. Descargas' );
$d1 = rest( 'GET', '/qrcard/items/' . $c['id'] . '/download', array( 'format' => 'svg', 'download' => 1 ) );
t( 'QR SVG descargable', 'image/svg+xml' === $d1->get_headers()['Content-Type'] && str_starts_with( $d1->get_data(), '<svg' ) && str_starts_with( $d1->get_headers()['Content-Disposition'], 'attachment' ) );
$d2 = rest( 'GET', '/qrcard/items/' . $c['id'] . '/download', array( 'format' => 'png', 'size' => 600 ) );
t( 'QR PNG descargable del tamaño pedido', 'image/png' === $d2->get_headers()['Content-Type'] && 600 === getimagesizefromstring( $d2->get_data() )[0] );
$d3 = rest( 'GET', '/qrcard/items/' . $c['id'] . '/download', array( 'format' => 'vcf' ) );
t( 'VCF descargable como adjunto', str_contains( $d3->get_headers()['Content-Type'], 'text/vcard' ) && str_contains( $d3->get_headers()['Content-Disposition'], '.vcf' ) && str_starts_with( $d3->get_data(), 'BEGIN:VCARD' ) );
$zr = rest( 'GET', '/qrcard/items/' . $c['id'] . '/zip' );
$zf = wp_tempnam( 'c.zip' );
file_put_contents( $zf, $zr->get_data() );
$za = new ZipArchive();
$za->open( $zf );
$names = array();
for ( $i = 0; $i < $za->numFiles; $i++ ) {
	$names[] = $za->getNameIndex( $i );
}
$slug = sanitize_title( "Ana $run Pérez" );
t( 'ZIP completo (SVG, PNG, VCF, foto, logotipo, información)', array( "$slug-qr.svg", "$slug-qr.png", "$slug.vcf", 'foto.jpg', 'logotipo.jpg', 'informacion.txt' ) === $names, wp_json_encode( $names ) );
t( 'ZIP sin rutas', 0 === count( array_filter( $names, static fn( $n ) => str_contains( $n, '/' ) || str_contains( $n, '..' ) ) ) );
t( 'PNG del ZIP decodifica a la vCard', $c['vcard'] === $dec( (string) $za->getFromName( "$slug-qr.png" ) ) );
$za->close();
wp_delete_file( $zf );

section( '5. Página pública' );
$pub = rest( 'POST', '/qrcard/items/' . $c['id'] . '/public' )->get_data();
t( 'Enlace público generado', str_contains( (string) $pub['public_url'], '/p/qrcard/' ) );
$hr = wp_remote_get( $pub['public_url'], array( 'timeout' => 15 ) );
if ( ! is_wp_error( $hr ) ) {
	$b = wp_remote_retrieve_body( $hr );
	t( 'Página pública 200 con datos y QR', 200 === wp_remote_retrieve_response_code( $hr ) && str_contains( $b, "Ana $run Pérez" ) && str_contains( $b, 'Directora, Marketing' ) && str_contains( $b, '<svg' ) && str_contains( $b, 'bxk-card--modern' ) );
	t( 'Acciones: llamar, correo, agregar a contactos, compartir', str_contains( $b, 'href="tel:+56987654321"' ) && str_contains( $b, 'mailto:ana@example.com' ) && str_contains( $b, '/vcf"' ) && str_contains( $b, 'wa.me/?text=' ) );
	t( 'Sin scripts y con CSP restrictiva', ! str_contains( $b, '<script' ) && str_contains( (string) wp_remote_retrieve_header( $hr, 'content-security-policy' ), "default-src 'none'" ) );
	$hv = wp_remote_get( $pub['public_url'] . '/vcf', array( 'timeout' => 15 ) );
	t( 'Descarga pública del VCF', str_contains( (string) wp_remote_retrieve_header( $hv, 'content-type' ), 'text/vcard' ) && str_contains( wp_remote_retrieve_body( $hv ), 'FN:Ana ' . $run . ' Pérez' ) );
	$hp = wp_remote_get( $pub['public_url'] . '/photo', array( 'timeout' => 15 ) );
	t( 'Fotografía servida en la página pública', 200 === wp_remote_retrieve_response_code( $hp ) && str_starts_with( (string) wp_remote_retrieve_header( $hp, 'content-type' ), 'image/' ) );
	$hq = wp_remote_get( $pub['public_url'] . '/png', array( 'timeout' => 15 ) );
	t( 'QR PNG público decodifica', $c['vcard'] === $dec( wp_remote_retrieve_body( $hq ) ) );
	rest( 'DELETE', '/qrcard/items/' . $c['id'] . '/public' );
	t( 'Enlace revocado → 404', 404 === wp_remote_retrieve_response_code( wp_remote_get( $pub['public_url'], array( 'timeout' => 15 ) ) ) );
} else {
	t( 'Servidor HTTP disponible para la prueba pública', false, $hr->get_error_message() );
}

section( '6. Vista previa, duplicado e historial' );
$pv = rest( 'POST', '/qrcard/preview', array(), array( 'first_name' => 'Prev', 'email' => 'p@example.com', 'qr_style' => array( 'module' => 'rounded' ) ) );
t( 'Vista previa del QR sin guardar', 200 === $pv->get_status() && str_starts_with( $pv->get_data()['svg'], '<svg' ) && str_contains( $pv->get_data()['vcard'], 'FN:Prev' ) );
$dp = rest( 'POST', '/qrcard/items/' . $c['id'] . '/duplicate' );
t( 'Duplicar → 201', 201 === $dp->get_status() && $dp->get_data()['vcard'] === $u['vcard'] );
$rv = rest( 'POST', '/qrcard/items/' . $c['id'] . '/validate' );
t( 'Revalidar → 200', 200 === $rv->get_status() && 'valid' === $rv->get_data()['validation']['state'] );
t( 'Historial registra exportación', in_array( 'exported', array_column( rest( 'GET', '/qrcard/items/' . $c['id'] . '/history' )->get_data()['items'], 'action' ), true ) );
t( 'Dependencia declarada: requiere QR', in_array( 'qr', (array) bxc_core()->modules()->get( 'qrcard' )->requires_modules, true ) );

section( '7. Permisos' );
wp_set_current_user( $sub_id );
t( 'Sin acceso: listar → 403', 403 === rest( 'GET', '/qrcard/items' )->get_status() );
t( 'Sin acceso: VCF → 403', 403 === rest( 'GET', '/qrcard/items/' . $c['id'] . '/download', array( 'format' => 'vcf' ) )->get_status() );
$viewer = username_exists( 'bxc_cardview' ) ?: wp_create_user( 'bxc_cardview', wp_generate_password(), 'cv@example.com' );
$vu     = new WP_User( $viewer );
$vu->add_cap( 'bxc_access_suite' );
$vu->add_cap( 'bxc_qrcard_view' );
wp_set_current_user( 0 );
wp_set_current_user( $viewer );
t( 'Solo lectura: ZIP → 200', 200 === rest( 'GET', '/qrcard/items/' . $c['id'] . '/zip' )->get_status() );
t( 'Solo lectura: crear → 403', 403 === rest( 'POST', '/qrcard/items', array(), array( 'first_name' => 'x', 'email' => 'x@example.com' ) )->get_status() );
t( 'Solo lectura: publicar → 403', 403 === rest( 'POST', '/qrcard/items/' . $c['id'] . '/public' )->get_status() );
t( 'Solo lectura: subir imagen → 403', 403 === rest( 'POST', '/qrcard/image' )->get_status() );
wp_set_current_user( $admin->ID );
t( 'Eliminar (admin) → 200', 200 === rest( 'DELETE', '/qrcard/items/' . $dp->get_data()['id'] )->get_status() );
done();
