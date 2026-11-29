<?php
// Sitio objetivo de pruebas TIMEUP: comportamiento controlado por /tmp/claude-0/target/state.json
$st = json_decode( @file_get_contents( __DIR__ . '/state.json' ), true ) ?: array();
$path = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
if ( '/set' === $path ) { file_put_contents( __DIR__ . '/state.json', file_get_contents( 'php://input' ) ); echo 'ok'; return; }
if ( str_starts_with( $path, '/rdap/' ) ) {
	if ( ! empty( $st['rdap_404'] ) ) { http_response_code( 404 ); echo '{}'; return; }
	header( 'Content-Type: application/rdap+json' );
	echo json_encode( array( 'ldhName' => basename( $path ), 'events' => array( array( 'eventAction' => 'expiration', 'eventDate' => gmdate( 'c', time() + (int) ( $st['rdap_days'] ?? 400 ) * 86400 ) ) ), 'entities' => array( array( 'roles' => array( 'registrar' ), 'vcardArray' => array( 'vcard', array( array( 'version', array(), 'text', '4.0' ), array( 'fn', array(), 'text', 'Registrador de Prueba' ) ) ) ) ) ) );
	return;
}
if ( '/down' === $path ) { http_response_code( 500 ); echo 'Error de base de datos'; return; }
if ( '/slow' === $path ) { usleep( 1200000 ); echo '<html><body><h1>Lento</h1></body></html>'; return; }
if ( '/redirect' === $path ) { header( 'Location: /final', true, 301 ); return; }
if ( '/loop' === $path ) { header( 'Location: /loop2', true, 302 ); return; }
if ( '/loop2' === $path ) { header( 'Location: /loop', true, 302 ); return; }
if ( '/private' === $path ) { header( 'Location: http://127.0.0.1:22/', true, 302 ); return; }
if ( ! empty( $st['delay'] ) ) { usleep( (int) $st['delay'] * 1000 ); }
http_response_code( (int) ( $st['status'] ?? 200 ) );
foreach ( (array) ( $st['headers'] ?? array() ) as $h ) { header( $h ); }
header( 'Content-Type: text/html; charset=utf-8' );
$title = $st['title'] ?? 'Sitio de prueba';
$body  = $st['body'] ?? '<h1>Bienvenido</h1><p>Contenido estable de la portada con texto suficiente para comparar cambios entre inspecciones sucesivas del monitor de pruebas. Servicios, productos, contacto y novedades de la agencia.</p><p>Párrafo adicional con más palabras para el cálculo de la proporción de cambio de contenido en bloques de doce palabras cada uno.</p>';
$extra = $st['extra'] ?? '';
echo "<!doctype html><html><head><title>$title</title><script src=\"/app.js\"></script></head><body>$body $extra <footer>Hora: " . ( empty( $st['dynamic'] ) ? '' : '<span class="clock">' . gmdate( 'H:i:s' ) . '</span>' ) . "</footer></body></html>";
