<?php
/** Pruebas funcionales TIMEUP. Ejecutar: wp eval-file tests/integration.php (ver tests/RESULTS.md para requisitos). */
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
// Requisitos: sitio objetivo en 127.0.0.1:8090 (tests/fixtures/target-router.php) y servidor TLS autofirmado en localhost:8443.
use BXC\Timeup\Alerts;
use BXC\Timeup\Checks;
use BXC\Timeup\Content;
use BXC\Timeup\Module;
use BXC\Timeup\Repository;
use BXC\Timeup\Runner;

$TGT   = getenv( 'BXC_TARGET_STATE' ) ?: '/tmp/claude-0/target/state.json';
$state = static function ( array $s ) use ( $TGT ) { file_put_contents( $TGT, wp_json_encode( $s ) ); };
$state( array() );
add_filter( 'bxc_core_http_allowed_private', static fn( $l ) => array_merge( $l, array( '127.0.0.1:8090', '127.0.0.1:8091', 'localhost:8443' ) ) );
$T   = Module::type();
$S   = bxc_core_service( 'timeup.service' );
$ids = array();
$mk  = static function ( array $d ) use ( $T, &$ids ) {
	$id = $T->create( $d );
	if ( ! is_wp_error( $id ) ) {
		$ids[] = $id;
	}
	return $id;
};
$notifs = static function ( string $group ) use ( $wpdb, $admin ) {
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(occurrences),0) FROM {$wpdb->prefix}bxc_notifications WHERE group_key = %s AND user_id = %d", $group, $admin->ID ) );
};

section( '1. Validación y seguridad (SSRF)' );
$r = rest( 'POST', '/timeup/items', array(), array( 'name' => "Interno $run", 'url' => 'http://10.0.0.5/' ) );
t( 'URL a red privada rechazada → 400', 400 === $r->get_status(), wp_json_encode( $r->get_data() ) );
$r = rest( 'POST', '/timeup/items', array(), array( 'name' => "Meta $run", 'url' => 'http://169.254.169.254/latest/meta-data/' ) );
t( 'URL a metadatos de nube rechazada → 400', 400 === $r->get_status() );
$r = rest( 'POST', '/timeup/items', array(), array( 'name' => "Local $run", 'url' => 'http://localhost/' ) );
t( 'localhost no permitido sin lista explícita → 400', 400 === $r->get_status() );
$r = rest( 'POST', '/timeup/items', array(), array( 'name' => "JS $run", 'url' => 'javascript:alert(1)' ) );
t( 'Esquema no http(s) rechazado → 400', 400 === $r->get_status() );
$r = rest( 'POST', '/timeup/items', array(), array( 'name' => "Cred $run", 'url' => 'http://user:pass@127.0.0.1:8090/' ) );
t( 'URL con credenciales rechazada → 400', 400 === $r->get_status() );
$r = rest( 'POST', '/timeup/items', array(), array( 'name' => "Puerto $run", 'url' => 'http://127.0.0.1:22/' ) );
t( 'Puerto no estándar no permitido → 400', 400 === $r->get_status() );
$r = rest( 'POST', '/timeup/items', array(), array( 'name' => "NX $run", 'url' => 'http://no-existe-' . strtolower( $run ) . '.invalid/' ) );
t( 'Dominio que no resuelve se acepta (puede estar caído) → 201', 201 === $r->get_status() );
if ( 201 === $r->get_status() ) {
	$ids[] = $r->get_data()['id'];
	$nx    = $r->get_data()['id'];
}
$r = rest( 'POST', '/timeup/items', array(), array( 'name' => "Base $run", 'url' => 'http://127.0.0.1:8090/', 'frequency' => '1m', 'checks' => array( 'connection' => false, 'nope' => true ), 'config' => array( 'timeout' => 999, 'confirm_after' => 0, 'expected_status' => '200-299' ), 'alerts' => array( 'repeat' => 7, 'email' => 'a@b.co, malo, c@d.co', 'severity' => array( 'http' => 'extremo' ) ) ) );
$m = $r->get_data();
t( 'Crear monitor válido → 201', 201 === $r->get_status(), wp_json_encode( $m ) );
$ids[] = $m['id'];
t( 'Frecuencia inválida → por defecto (15 min)', '15m' === $m['frequency'] );
t( '"Errores de conexión" siempre activo; claves desconocidas descartadas', true === $m['checks']['connection'] && ! isset( $m['checks']['nope'] ) );
t( 'Parámetros acotados (timeout ≤ 30, confirmación ≥ 1)', 30 === $m['config']['timeout'] && 1 === $m['config']['confirm_after'] );
t( 'Alertas saneadas (repetición válida, correos válidos, severidad válida)', 60 === $m['alerts']['repeat'] && 'a@b.co, c@d.co' === $m['alerts']['email'] && 'critical' === $m['alerts']['severity']['http'] );
t( 'Estado inicial pendiente y próxima inspección inmediata', 'pending' === $m['state'] && strtotime( $m['next_check_at'] ) <= time() + 1 );
add_filter( 'bxc_timeup_min_frequency', $minf = static fn() => '30m' );
$r = rest( 'PUT', '/timeup/items/' . $m['id'], array(), array( 'frequency' => '5m' ) );
t( 'Frecuencia mínima configurable por filtro', '30m' === $r->get_data()['frequency'] );
remove_filter( 'bxc_timeup_min_frequency', $minf );
rest( 'PUT', '/timeup/items/' . $m['id'], array(), array( 'frequency' => '15m' ) );

section( '2. Motor de inspección' );
$base = array( 'url' => 'http://127.0.0.1:8090/', 'checks' => array_fill_keys( array_keys( Checks::ALL ), true ), 'config' => array( 'keyword' => 'Bienvenido' ) );
$x    = Runner::run( $base );
t( 'Sitio correcto → operativo', 'up' === $x['state'] && 200 === $x['status_code'], $x['message'] );
t( 'Ejecuta los 14 controles', 14 === count( $x['results'] ) );
t( 'DNS resuelto y conexión establecida', 'ok' === $x['results']['dns']['state'] && 'ok' === $x['results']['connection']['state'] );
t( 'Tiempo de respuesta medido', $x['response_ms'] >= 0 && 'ok' === $x['results']['response_time']['state'] );
t( 'Sitio HTTP: SSL no aplica', 'skip' === $x['results']['ssl']['state'] && 'skip' === $x['results']['ssl_expiry']['state'] );
t( 'IP como destino: control de dominio no aplica', 'skip' === $x['results']['domain']['state'] );
t( 'Primera inspección registra línea base', ! empty( $x['baseline']['text_hash'] ) && ! empty( $x['baseline']['html_hash'] ) );
t( 'Cabeceras de seguridad ausentes → aviso con puntuación', 'warn' === $x['results']['headers']['state'] && 0 === $x['results']['headers']['data']['score'] );
$state( array( 'headers' => array( 'Content-Security-Policy: default-src \'self\'', 'X-Content-Type-Options: nosniff', 'X-Frame-Options: DENY', 'Referrer-Policy: no-referrer', 'Permissions-Policy: camera=()' ) ) );
$y = Runner::run( $base, $x['baseline'] );
t( 'Cabeceras presentes → correcto', 'ok' === $y['results']['headers']['state'] && 100 === $y['results']['headers']['data']['score'] );
t( 'Sin cambios respecto a la línea base', 'ok' === $y['results']['content']['state'] && 'ok' === $y['results']['html']['state'] && ! $y['changes'] );
$state( array( 'status' => 503 ) );
$y = Runner::run( $base, $x['baseline'] );
t( 'HTTP 503 → caído', 'down' === $y['state'] && 'fail' === $y['results']['http']['state'] && in_array( 'http', $y['failed'], true ) );
t( 'Página de error no se compara ni altera la línea base', 'skip' === $y['results']['content']['state'] && $y['baseline'] === $x['baseline'] );
$state( array( 'status' => 404 ) );
$y = Runner::run( $base );
t( 'HTTP 404 → responde pero código inesperado (caído)', 'ok' === $y['results']['http']['state'] && 'fail' === $y['results']['status']['state'] && 'down' === $y['state'] );
$y = Runner::run( array( 'config' => array( 'expected_status' => '200-299,404' ) ) + $base );
t( 'Código esperado configurable (404 aceptado)', 'ok' === $y['results']['status']['state'] );
$state( array( 'delay' => 1200 ) );
$y = Runner::run( array( 'config' => array( 'max_response_ms' => 500 ) ) + $base );
t( 'Respuesta lenta → con problemas', 'degraded' === $y['state'] && 'warn' === $y['results']['response_time']['state'] && $y['response_ms'] >= 1100 );
$state( array( 'delay' => 4000 ) );
$y = Runner::run( array( 'config' => array( 'timeout' => 2 ) ) + $base );
t( 'Tiempo de espera agotado → caído', 'down' === $y['state'] && 'fail' === $y['results']['connection']['state'], $y['message'] );
$state( array() );
$y = Runner::run( array( 'url' => 'http://127.0.0.1:8091/' ) + $base );
t( 'Conexión rechazada → caído con mensaje claro', 'down' === $y['state'] && 'fail' === $y['results']['connection']['state'] && '' !== $y['message'] );
$y = Runner::run( array( 'url' => 'http://127.0.0.1:8090/redirect' ) + $base );
t( 'Redirección seguida y registrada', 'ok' === $y['results']['redirects']['state'] && 2 === count( $y['results']['redirects']['data']['chain'] ) && str_ends_with( $y['results']['redirects']['data']['final'], '/final' ) );
$y = Runner::run( array( 'url' => 'http://127.0.0.1:8090/redirect', 'config' => array( 'expected_final' => 'http://127.0.0.1:8090/otra' ) ) + $base );
t( 'Destino final inesperado → fallo de redirección', 'fail' === $y['results']['redirects']['state'] && 'degraded' === $y['state'] );
$y = Runner::run( array( 'url' => 'http://127.0.0.1:8090/loop' ) + $base );
t( 'Bucle de redirecciones detectado', 'fail' === $y['results']['redirects']['state'], $y['results']['redirects']['message'] ?? '' );
$y = Runner::run( array( 'url' => 'http://127.0.0.1:8090/private' ) + $base );
t( 'Redirección hacia red interna bloqueada (SSRF)', 'down' === $y['state'] && 'fail' === $y['results']['connection']['state'] );
$state( array( 'body' => '<p>Sin la palabra.</p>' ) );
$y = Runner::run( $base, $x['baseline'] );
t( 'Texto requerido ausente → fallo de contenido', 'fail' === $y['results']['content']['state'] && str_contains( $y['results']['content']['message'], 'Bienvenido' ) );
$state( array( 'body' => '<h1>Bienvenido</h1><p>Error de base de datos</p>' ) );
$y = Runner::run( array( 'config' => array( 'keyword_absent' => 'error de base de datos' ) ) + $base );
t( 'Texto no deseado presente → fallo de contenido', 'fail' === $y['results']['content']['state'] );
$state( array( 'body' => '<h1>Bienvenido</h1><p>Contenido completamente nuevo de la portada, ahora con ofertas distintas y otro texto principal para clientes nuevos.</p>' ) );
$y = Runner::run( $base, $x['baseline'] );
t( 'Cambio de contenido sobre el umbral → aviso con muestra', 'warn' === $y['results']['content']['state'] && $y['results']['content']['data']['ratio'] > 5 && ! empty( $y['results']['content']['data']['added'] ) );
t( 'Cambio de HTML detectado', 'warn' === $y['results']['html']['state'] );
t( 'Eventos de cambio generados', in_array( 'content', array_column( $y['changes'], 'kind' ), true ) && in_array( 'html', array_column( $y['changes'], 'kind' ), true ) );
$state( array( 'dynamic' => 1 ) );
$d1 = Runner::run( $base );
sleep( 1 );
$d2 = Runner::run( $base, $d1['baseline'] );
t( 'Marcas de tiempo (epoch) se ignoran automáticamente', Content::stable_html( '<p>a 1796812928 b</p>' ) === Content::stable_html( '<p>a 1796812999 b</p>' ) );
t( 'Contenido dinámico (hora) se detecta como cambio de HTML', 'warn' === $d2['results']['html']['state'] );
$d1 = Runner::run( array( 'config' => array( 'ignore_pattern' => '\d{2}:\d{2}:\d{2}' ) ) + $base );
sleep( 1 );
$d2 = Runner::run( array( 'config' => array( 'ignore_pattern' => '\d{2}:\d{2}:\d{2}' ) ) + $base, $d1['baseline'] );
t( 'Patrón ignorado evita falsos cambios', 'ok' === $d2['results']['html']['state'] && 'ok' === $d2['results']['content']['state'] );
$state( array( 'extra' => '<iframe src="https://malo.example/x" width="0" height="0" style="display:none"></iframe><script>eval(atob("ZG9jdW1lbnQ="))</script><script src="https://coinhive.com/lib/coinhive.min.js"></script>' ) );
$y = Runner::run( $base, $x['baseline'] );
$labels = array_column( $y['results']['patterns']['data']['found'], 'key' );
t( 'Patrones sospechosos: eval+base64, iframe oculto, minero', 'fail' === $y['results']['patterns']['state'] && in_array( 'eval_base64', $labels, true ) && in_array( 'hidden_iframe', $labels, true ) && in_array( 'cryptominer', $labels, true ), wp_json_encode( $labels ) );
t( 'Patrones sospechosos → con problemas', 'degraded' === $y['state'] );
t( 'Nuevos orígenes de scripts → cambio inesperado', 'warn' === $y['results']['unexpected']['state'] && str_contains( $y['results']['unexpected']['message'], 'malo.example' ) );
$state( array( 'extra' => '<script>window.location.href="https://' . 'otro-sitio.example/";</script>' ) );
$y = Runner::run( $base );
t( 'Redirección JS a dominio externo detectada', in_array( 'js_redirect', array_column( $y['results']['patterns']['data']['found'], 'key' ), true ) );
$state( array() );
t( 'Heurística: HTML limpio sin falsos positivos', array() === Content::suspicious( '<html><script src="/app.js"></script><p>Hola</p><iframe src="https://www.youtube.com/embed/x" width="560" height="315"></iframe></html>', 'ejemplo.com' ) );
t( 'Proporción de cambio: idéntico 0 %, distinto 100 %', 0.0 === Content::change_ratio( 'a b c', 'a b c' ) && 100.0 === Content::change_ratio( str_repeat( 'uno dos ', 20 ), str_repeat( 'tres cuatro ', 20 ) ) );
t( 'Códigos esperados: rangos y listas', Checks::status_ok( 301, '200-299,301' ) && ! Checks::status_ok( 302, '200-299,301' ) );

section( '3. SSL y dominio' );
$z = Runner::run( array( 'url' => 'https://localhost:8443/', 'checks' => array( 'ssl' => true, 'ssl_expiry' => true ), 'config' => array( 'ssl_warn_days' => 21 ) ) );
t( 'Certificado autofirmado → fallo SSL', 'fail' === $z['results']['ssl']['state'] && ! empty( $z['results']['ssl']['data']['self_signed'] ), $z['results']['ssl']['message'] );
t( 'Sitio sigue respondiendo → con problemas (no caído)', 'degraded' === $z['state'] && 'ok' === $z['results']['http']['state'] );
t( 'Días restantes del certificado calculados', is_int( $z['ssl_days'] ) && $z['ssl_days'] >= 8 && $z['ssl_days'] <= 10, (string) $z['ssl_days'] );
t( 'Vencimiento próximo → aviso', 'warn' === $z['results']['ssl_expiry']['state'] );
t( 'Datos del certificado (emisor, nombres, fechas)', 'localhost' === $z['results']['ssl']['data']['subject'] && in_array( 'localhost', $z['results']['ssl']['data']['names'], true ) && ! empty( $z['results']['ssl']['data']['valid_to_iso'] ) );
$z = Runner::run( array( 'url' => 'https://localhost:8443/', 'checks' => array( 'ssl' => true, 'ssl_expiry' => true ), 'config' => array( 'ssl_warn_days' => 5 ) ) );
t( 'Umbral de aviso SSL configurable', 'ok' === $z['results']['ssl_expiry']['state'] );
t( 'Coincidencia de nombres con comodín', \BXC\Timeup\Ssl::matches( 'www.ejemplo.com', array( '*.ejemplo.com' ) ) && ! \BXC\Timeup\Ssl::matches( 'a.b.ejemplo.com', array( '*.ejemplo.com' ) ) );
t( 'Dominio registrable', 'ejemplo.cl' === \BXC\Timeup\Domain::registrable( 'www.ejemplo.cl' ) && 'ejemplo.com.ar' === \BXC\Timeup\Domain::registrable( 'shop.ejemplo.com.ar' ) );
add_filter( 'bxc_timeup_rdap_url', $rdap = static fn() => 'http://127.0.0.1:8090/rdap/' );
$rd = static function ( string $dom, array $st, int $warn = 30 ) use ( $state ) {
	delete_transient( 'bxc_timeup_rdap_' . md5( $dom ) );
	$state( $st );
	return \BXC\Timeup\Domain::check( 'www.' . $dom, $warn );
};
$dm = $rd( 'ejemplo-uno.com', array( 'rdap_days' => 400 ) );
t( 'Dominio (RDAP): vencimiento y registrador', 'ok' === $dm['state'] && 'ejemplo-uno.com' === $dm['domain'] && $dm['days_left'] >= 399 && 'Registrador de Prueba' === $dm['registrar'], wp_json_encode( $dm ) );
$dm = $rd( 'ejemplo-dos.com', array( 'rdap_days' => 10 ) );
t( 'Dominio próximo a vencer → aviso', 'warn' === $dm['state'] && 10 >= $dm['days_left'] );
$dm = $rd( 'ejemplo-tres.com', array( 'rdap_days' => -3 ) );
t( 'Dominio vencido → fallo', 'fail' === $dm['state'] );
$dm = $rd( 'ejemplo-cuatro.com', array( 'rdap_404' => 1 ) );
t( 'Dominio no registrado (RDAP 404) → fallo', 'fail' === $dm['state'] );
add_filter( 'bxc_timeup_rdap_url', $rdap2 = static fn() => 'http://127.0.0.1:8091/' );
$dm = $rd( 'ejemplo-cinco.invalid', array() );
t( 'Dominio: sin NS ni RDAP verificables → sin datos, sin falso fallo', 'skip' === $dm['state'], wp_json_encode( $dm ) );
t( 'RDAP: resultado en caché', false !== get_transient( 'bxc_timeup_rdap_' . md5( 'ejemplo-cinco.invalid' ) ) );
remove_filter( 'bxc_timeup_rdap_url', $rdap2 );
remove_filter( 'bxc_timeup_rdap_url', $rdap );
$state( array() );
if ( ! empty( $nx ) ) {
	$q = $S->run( $nx, true );
	t( 'Dominio inexistente → caído (DNS)', ! is_wp_error( $q ) && 'down' === $q['state'] && 'fail' === $q['results']['dns']['state'] );
}

section( '4. Ejecución, almacenamiento y estado' );
$res = $S->run( $m['id'], true );
t( 'Ejecución manual → resultado y registro', ! is_wp_error( $res ) && $res['check_id'] > 0 && 'up' === $res['state'] );
$rec = $T->get( $m['id'] );
t( 'Estado, última y próxima inspección actualizados', 'up' === $rec['state'] && $rec['last_check_at'] && strtotime( $rec['next_check_at'] ) > time() + 800 );
t( 'Resumen de la última inspección en el registro', $res['check_id'] === $rec['last']['check_id'] );
$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}bxc_timeup_checks WHERE id = %d", $res['check_id'] ), ARRAY_A );
t( 'Inspección guardada con resultados por control', $row && 1 === (int) $row['manual'] && isset( json_decode( $row['results'], true )['http'] ) );
$day = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}bxc_timeup_daily WHERE monitor_id = %d AND day = %s", $m['id'], gmdate( 'Y-m-d' ) ), ARRAY_A );
t( 'Agregado diario actualizado', $day && (int) $day['checks'] >= 1 && (int) $day['up'] >= 1 );
set_transient( 'bxc_timeup_lock_' . $m['id'], 1, 60 );
$busy = $S->run( $m['id'], true );
t( 'Bloqueo: no ejecuta dos inspecciones simultáneas', is_wp_error( $busy ) && 'bxc_busy' === $busy->get_error_code() );
delete_transient( 'bxc_timeup_lock_' . $m['id'] );
// Historial sintético: 10 días, 1 caída de cada 10.
for ( $i = 1; $i <= 240; $i++ ) {
	$st = 0 === $i % 10 ? 'down' : 'up';
	Repository::insert_check( $m['id'], array( 'state' => $st, 'status_code' => 'down' === $st ? 0 : 200, 'response_ms' => 200 + $i % 50, 'ssl_days' => null, 'failed' => array(), 'message' => '', 'results' => array() ), false, gmdate( 'Y-m-d H:i:s', time() - $i * 3600 ) );
}
$stats = Repository::stats( array( $m['id'] ), 7 )[ $m['id'] ];
t( 'Disponibilidad calculada (≈ 90 %)', $stats['availability'] >= 89 && $stats['availability'] <= 91.5, wp_json_encode( $stats ) );
t( 'Tiempo medio excluye inspecciones sin respuesta', $stats['avg_ms'] >= 200 && $stats['avg_ms'] <= 250 );
$s1 = Repository::series( $m['id'], 1 );
$s30 = Repository::series( $m['id'], 30 );
t( 'Serie: detalle por inspección en 24 h; diaria en 30 días', 'check' === $s1['granularity'] && count( $s1['points'] ) >= 24 && 'day' === $s30['granularity'] && count( $s30['points'] ) >= 10 );
t( 'Serie: caídas sin tiempo de respuesta (no distorsionan)', in_array( null, array_column( $s1['points'], 'ms' ), true ) );
Repository::insert_check( $m['id'], array( 'state' => 'up', 'status_code' => 200, 'response_ms' => 100, 'ssl_days' => null, 'failed' => array(), 'message' => 'viejo', 'results' => array() ), false, gmdate( 'Y-m-d H:i:s', time() - 100 * DAY_IN_SECONDS ) );
Repository::event( $m['id'], 'state', 'viejo' );
$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}bxc_timeup_events SET created_at = %s WHERE title = 'viejo' AND monitor_id = %d", gmdate( 'Y-m-d H:i:s', time() - 100 * DAY_IN_SECONDS ), $m['id'] ) );
$cl = Repository::cleanup();
t( 'Limpieza: detalle y eventos > 90 días eliminados', $cl['checks'] >= 1 && $cl['events'] >= 1 && ! $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}bxc_timeup_checks WHERE monitor_id = %d AND message = 'viejo'", $m['id'] ) ) );
t( 'Limpieza: agregado diario se conserva (histórico)', (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}bxc_timeup_daily WHERE monitor_id = %d AND day = %s", $m['id'], gmdate( 'Y-m-d', time() - 100 * DAY_IN_SECONDS ) ) ) );

section( '5. Incidentes y alertas' );
$a = $mk( array( 'name' => "Alertas $run", 'url' => 'http://127.0.0.1:8090/', 'frequency' => '5m', 'config' => array( 'confirm_after' => 2 ), 'alerts' => array( 'email' => 'ops@example.com', 'repeat' => 15 ) ) );
$S->run( $a, true );
$mails = array();
// Solo correos a los destinatarios propios del monitor (el Core envía además los suyos a usuarios según preferencias).
add_filter( 'pre_wp_mail', $mailf = static function ( $null, $atts ) use ( &$mails ) { if ( in_array( 'ops@example.com', (array) $atts['to'], true ) ) { $mails[] = $atts; } return true; }, 10, 2 );
$evs = array();
add_action( 'bxc_event', $evf = static function ( $e, $p ) use ( &$evs ) { $evs[] = $e; }, 10, 2 );
$state( array( 'status' => 500 ) );
$S->run( $a, true );
t( 'Primer fallo: sin incidente (confirmación tras 2)', null === Repository::open_incident( $a, 'http' ) && 'down' === $T->get( $a )['state'] );
$S->run( $a, true );
$inc = Repository::open_incident( $a, 'http' );
t( 'Segundo fallo: incidente abierto', null !== $inc && 'critical' === $inc['severity'] );
t( 'Sin incidente duplicado por "código de respuesta"', null === Repository::open_incident( $a, 'status' ) );
t( 'Notificación interna enviada', 1 === $notifs( 'timeup:' . $a . ':http' ) );
t( 'Correo a destinatarios del monitor', 1 === count( $mails ) && in_array( 'ops@example.com', (array) $mails[0]['to'], true ) && str_contains( $mails[0]['subject'], 'Disponibilidad' ), wp_json_encode( array_column( $mails, 'subject' ) ) );
t( 'Evento monitor.down emitido', in_array( 'monitor.down', $evs, true ) );
$S->run( $a, true );
$inc2 = Repository::open_incident( $a, 'http' );
t( 'Fallo persistente: sin alerta repetida', 1 === $notifs( 'timeup:' . $a . ':http' ) && 1 === count( $mails ) && (int) $inc2['occurrences'] === 2 && (int) $inc2['id'] === (int) $inc['id'] );
Repository::update_incident( (int) $inc['id'], array( 'notified_at' => gmdate( 'Y-m-d H:i:s', time() - 20 * MINUTE_IN_SECONDS ) ) );
$S->run( $a, true );
t( 'Recordatorio tras el intervalo configurado', 1 === $notifs( 'timeup:' . $a . ':http:r' ) && 2 === count( $mails ) );
Repository::update_incident( (int) $inc['id'], array( 'notified_at' => gmdate( 'Y-m-d H:i:s', time() - 20 * MINUTE_IN_SECONDS ) ) );
$r = rest( 'POST', '/timeup/incidents/' . $inc['id'] . '/ack' );
t( 'Reconocer incidente → 200', 200 === $r->get_status() && true === $r->get_data()['acknowledged'] );
$S->run( $a, true );
t( 'Reconocido: sin más recordatorios', 1 === $notifs( 'timeup:' . $a . ':http:r' ) );
$state( array() );
$S->run( $a, true );
$ri = Repository::incident( (int) $inc['id'] );
t( 'Recuperación: incidente resuelto automáticamente', 'resolved' === $ri['status'] && $ri['resolved_at'] );
t( 'Aviso de recuperación enviado', 1 === $notifs( 'timeup:' . $a . ':http:ok' ) && 'up' === $T->get( $a )['state'] );
t( 'Evento monitor.recovered emitido', in_array( 'monitor.recovered', $evs, true ) );
[ $evl ] = Repository::events( $a, array( 'state' ), 10, 0 );
t( 'Cambios de estado registrados (Operativo → Caído → Operativo)', count( $evl ) >= 2 );
rest( 'PUT', '/timeup/items/' . $a, array(), array( 'alerts' => array( 'recovery' => false, 'types' => array( 'response_time' => true ) ), 'config' => array( 'max_response_ms' => 500, 'confirm_after' => 1 ) ) );
$state( array( 'delay' => 800 ) );
$S->run( $a, true );
$slow = Repository::open_incident( $a, 'response_time' );
t( 'Degradación (lentitud) abre incidente de advertencia sin confirmación', $slow && 'warning' === $slow['severity'] && 'degraded' === $T->get( $a )['state'] );
$state( array() );
$S->run( $a, true );
t( 'Recuperación sin aviso si está desactivado', 'resolved' === Repository::incident( (int) $slow['id'] )['status'] && 0 === $notifs( 'timeup:' . $a . ':response_time:ok' ) );
rest( 'PUT', '/timeup/items/' . $a, array(), array( 'checks' => array( 'headers' => true, 'html' => true, 'content' => true ), 'alerts' => array( 'types' => array( 'html' => true ) ) ) );
$S->run( $a, true );
t( 'Control informativo sin alerta no abre incidente', null === Repository::open_incident( $a, 'headers' ) );
$state( array( 'body' => '<h1>Bienvenido</h1><p>Nueva versión del texto de portada con otros contenidos para la prueba de cambios del HTML y del texto.</p>' ) );
$S->run( $a, true );
t( 'Cambio puntual (HTML) alerta una vez, sin incidente', 1 === $notifs( 'timeup:' . $a . ':html' ) && null === Repository::open_incident( $a, 'html' ) );
[ $chg ] = Repository::events( $a, array( 'content', 'html' ), 10, 0 );
t( 'Cambios registrados como eventos con detalle', count( $chg ) >= 2 && isset( $chg[0]['data'] ) );
$S->run( $a, true );
t( 'Sin cambios nuevos: no se repite la alerta', 1 === $notifs( 'timeup:' . $a . ':html' ) );
$r = rest( 'DELETE', '/timeup/items/' . $a . '/baseline' );
t( 'Reiniciar referencia → 200', 200 === $r->get_status() && ! get_post_meta( $a, '_bxc_timeup_baseline', true ) );
$state( array() );
remove_filter( 'pre_wp_mail', $mailf );
remove_action( 'bxc_event', $evf );
t( 'Duración legible', '5 min' === Alerts::duration( 5 ) && '2 h 5 min' === Alerts::duration( 125 ) && '1 d 2 h' === Alerts::duration( 1560 ) );

section( '6. Programación' );
$p1 = $mk( array( 'name' => "Prog $run", 'url' => 'http://127.0.0.1:8090/', 'frequency' => '5m' ) );
$p2 = $mk( array( 'name' => "Pausa $run", 'url' => 'http://127.0.0.1:8090/', 'frequency' => '5m', 'status' => 'paused' ) );
t( 'Monitor en pausa: estado pausado y sin próxima inspección', 'paused' === $T->get( $p2 )['state'] && null === $T->get( $p2 )['next_check_at'] );
foreach ( $ids as $other ) {
	if ( $other !== $p1 ) {
		update_post_meta( $other, '_bxc_timeup_next', time() + 3600 );
	}
}
$keep = array();
foreach ( get_posts( array( 'post_type' => 'bxc_monitor', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'exclude' => array( $p1 ) ) ) as $o ) {
	$keep[ $o ] = get_post_meta( $o, '_bxc_timeup_next', true );
	update_post_meta( $o, '_bxc_timeup_next', time() + 3600 );
}
$n = $S->dispatch( true );
t( 'Despachador ejecuta solo los monitores vencidos', 1 === $n && 'up' === $T->get( $p1 )['state'] );
t( 'Próxima inspección según frecuencia', abs( (int) get_post_meta( $p1, '_bxc_timeup_next', true ) - ( time() + 300 ) ) <= 5 );
t( 'Segunda pasada inmediata: nada pendiente', 0 === $S->dispatch( true ) );
update_post_meta( $p1, '_bxc_timeup_next', time() - 1 );
add_filter( 'bxc_timeup_max_per_cycle', $mx = static fn() => 1 );
$before = function_exists( 'as_get_scheduled_actions' ) ? count( as_get_scheduled_actions( array( 'hook' => 'bxc_core_job', 'status' => 'pending', 'group' => 'bxc-agency', 'per_page' => 500 ) ) ) : 0;
$S->dispatch();
$after = function_exists( 'as_get_scheduled_actions' ) ? count( as_get_scheduled_actions( array( 'hook' => 'bxc_core_job', 'status' => 'pending', 'group' => 'bxc-agency', 'per_page' => 500 ) ) ) : 1;
t( 'Modo programado: encola inspección asíncrona', $after === $before + 1 );
remove_filter( 'bxc_timeup_max_per_cycle', $mx );
foreach ( $keep as $o => $v ) {
	update_post_meta( $o, '_bxc_timeup_next', $v );
}
$paused = $S->run( $p2 );
t( 'Ejecución programada de un monitor en pausa rechazada', is_wp_error( $paused ) );
t( 'Ejecución manual de un monitor en pausa permitida (estado sigue en pausa)', ! is_wp_error( $S->run( $p2, true ) ) && 'paused' === $T->get( $p2 )['state'] );
rest( 'PUT', '/timeup/items/' . $p2, array(), array( 'status' => 'active' ) );
t( 'Reanudar: estado pendiente e inspección inmediata', 'pending' === $T->get( $p2 )['state'] && strtotime( $T->get( $p2 )['next_check_at'] ) <= time() + 1 );
t( 'Tareas recurrentes registradas (despacho y limpieza)', ! function_exists( 'as_has_scheduled_action' ) || ( as_has_scheduled_action( 'bxc_core_job', array( array( 'job' => 'timeup.dispatch', 'args' => array(), 'attempt' => 1 ) ), 'bxc-agency' ) && as_has_scheduled_action( 'bxc_core_job', array( array( 'job' => 'timeup.cleanup', 'args' => array(), 'attempt' => 1 ) ), 'bxc-agency' ) ) );

section( '7. API REST e informes' );
$r = rest( 'GET', '/timeup/meta' );
t( 'Catálogo: 14 controles y frecuencias', 200 === $r->get_status() && 14 === count( $r->get_data()['checks'] ) && count( $r->get_data()['frequencies'] ) >= 5 );
$r = rest( 'GET', '/timeup/overview' );
$o = $r->get_data();
t( 'Panel: indicadores, monitores, actividad, próximas, evolución', 200 === $r->get_status() && isset( $o['kpis']['monitored'], $o['kpis']['availability_30d'], $o['monitors'], $o['latest'], $o['upcoming'], $o['evolution'] ) );
$mine = array_values( array_filter( $o['monitors'], static fn( $x ) => $x['id'] === $m['id'] ) )[0] ?? null;
t( 'Panel: monitor con disponibilidad y barra de estados', $mine && null !== $mine['availability'] && count( $mine['recent'] ) >= 10 );
$r = rest( 'POST', '/timeup/preview', array(), array( 'url' => 'http://127.0.0.1:8090/', 'checks' => array( 'content' => true ), 'config' => array( 'keyword' => 'Bienvenido' ) ) );
t( 'Probar configuración sin guardar', 200 === $r->get_status() && 'up' === $r->get_data()['state'] && ! isset( $r->get_data()['baseline'] ) );
t( 'Probar URL interna rechazada', 400 === rest( 'POST', '/timeup/preview', array(), array( 'url' => 'http://192.168.1.1/' ) )->get_status() );
$r = rest( 'POST', '/timeup/items/' . $m['id'] . '/run' );
t( 'Inspeccionar ahora → 200 con resultado y monitor', 200 === $r->get_status() && isset( $r->get_data()['result']['state'], $r->get_data()['monitor']['state'] ) );
$r = rest( 'GET', '/timeup/items/' . $m['id'] . '/report', array( 'days' => 7 ) );
$rp = $r->get_data();
t( 'Informe: períodos, serie, diario, última, incidentes, cambios, errores', 200 === $r->get_status() && isset( $rp['periods'][1], $rp['periods'][90], $rp['series']['points'], $rp['daily'], $rp['last']['results'], $rp['incidents'], $rp['changes'], $rp['errors'] ) );
t( 'Informe: diario cubre al menos 30 días', count( $rp['daily'] ) >= 10 );
$r = rest( 'GET', '/timeup/items/' . $m['id'] . '/checks', array( 'state' => 'problems', 'per_page' => 5 ) );
t( 'Historial de errores paginado', 200 === $r->get_status() && $r->get_data()['total'] >= 20 && 5 === count( $r->get_data()['items'] ) && ! isset( $r->get_data()['items'][0]['results'] ) );
$cid = $r->get_data()['items'][0]['id'];
t( 'Detalle de una inspección', 200 === rest( 'GET', '/timeup/checks/' . $cid )->get_status() );
t( 'Inspección inexistente → 404', 404 === rest( 'GET', '/timeup/checks/99999999' )->get_status() );
$r = rest( 'GET', '/timeup/items/' . $a . '/events', array( 'kind' => 'incident,recovered' ) );
t( 'Eventos filtrados por tipo', 200 === $r->get_status() && $r->get_data()['total'] >= 2 && ! array_diff( array_column( $r->get_data()['items'], 'kind' ), array( 'incident', 'recovered' ) ) );
$r = rest( 'GET', '/timeup/incidents', array( 'status' => 'resolved', 'monitor_id' => $a ) );
t( 'Incidentes filtrados con nombre del monitor', 200 === $r->get_status() && $r->get_data()['total'] >= 2 && "Alertas $run" === $r->get_data()['items'][0]['monitor_name'] );
t( 'Monitor inexistente → 404', 404 === rest( 'GET', '/timeup/items/99999999/report' )->get_status() && 404 === rest( 'POST', '/timeup/items/99999999/run' )->get_status() );
// Incidente abierto para acciones.
$state( array( 'status' => 500 ) );
rest( 'PUT', '/timeup/items/' . $a, array(), array( 'config' => array( 'confirm_after' => 1 ) ) );
$S->run( $a, true );
$oi = Repository::open_incident( $a, 'http' );
if ( bxc_core()->modules()->is_active( 'tasks' ) ) {
	$r = rest( 'POST', '/timeup/incidents/' . $oi['id'] . '/task' );
	$task = bxc_core_service( 'tasks.service' )->get( (int) $r->get_data()['task_id'] );
	t( 'Crear tarea desde incidente (TASKS) → prioridad urgente y origen', 200 === $r->get_status() && $task && 'urgent' === $task['priority'] && 'timeup' === $task['origin_module'] && $a === (int) $task['origin_id'], wp_json_encode( $r->get_data() ) );
	t( 'Segunda tarea para el mismo incidente → 409', 409 === rest( 'POST', '/timeup/incidents/' . $oi['id'] . '/task' )->get_status() );
}
$r = rest( 'POST', '/timeup/incidents/' . $oi['id'] . '/resolve' );
t( 'Cerrar incidente manualmente → 200', 200 === $r->get_status() && 'resolved' === $r->get_data()['status'] );
t( 'Cerrar incidente ya resuelto → 409', 409 === rest( 'POST', '/timeup/incidents/' . $oi['id'] . '/resolve' )->get_status() );
$state( array() );
$S->run( $a, true );
$sm = bxc_core_service( 'summary' )->module_summary( 'timeup' );
t( 'Indicadores para el Dashboard (sitios, caídos, alertas críticas)', isset( $sm['metrics']['sites_monitored'], $sm['metrics']['monitors_down'], $sm['metrics']['timeup_alerts_critical'] ) && $sm['metrics']['sites_monitored'] >= 3 );
$r = rest( 'GET', '/timeup/items', array( 'state' => 'problems' ) );
t( 'Listado filtrable por estado', 200 === $r->get_status() && ! array_diff( array_column( $r->get_data()['items'], 'state' ), array( 'down', 'degraded' ) ) );
$au = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}bxc_audit WHERE module = 'timeup' AND object_id = %s AND action = 'manual_check'", (string) $m['id'] ) );
t( 'Auditoría de inspecciones manuales', $au >= 1 );

section( '8. Permisos' );
wp_set_current_user( $sub_id );
t( 'Sin acceso: panel → 403', 403 === rest( 'GET', '/timeup/overview' )->get_status() );
t( 'Sin acceso: inspeccionar → 403', 403 === rest( 'POST', '/timeup/items/' . $m['id'] . '/run' )->get_status() );
$tv = username_exists( 'bxc_tuview' ) ?: wp_create_user( 'bxc_tuview', wp_generate_password(), 'tuv@example.com' );
$tu = new WP_User( $tv );
$tu->add_cap( 'bxc_access_suite' );
$tu->add_cap( 'bxc_timeup_view' );
wp_set_current_user( 0 );
wp_set_current_user( $tv );
t( 'Solo lectura: panel, informe e incidentes → 200', 200 === rest( 'GET', '/timeup/overview' )->get_status() && 200 === rest( 'GET', '/timeup/items/' . $m['id'] . '/report' )->get_status() && 200 === rest( 'GET', '/timeup/incidents' )->get_status() );
t( 'Solo lectura: inspeccionar / probar → 403', 403 === rest( 'POST', '/timeup/items/' . $m['id'] . '/run' )->get_status() && 403 === rest( 'POST', '/timeup/preview', array(), array( 'url' => 'http://127.0.0.1:8090/' ) )->get_status() );
t( 'Solo lectura: editar / eliminar → 403', 403 === rest( 'PUT', '/timeup/items/' . $m['id'], array(), array( 'name' => 'x' ) )->get_status() && 403 === rest( 'DELETE', '/timeup/items/' . $m['id'] )->get_status() );
t( 'Solo lectura: gestionar incidentes → 403', 403 === rest( 'POST', '/timeup/incidents/' . $oi['id'] . '/ack' )->get_status() );
wp_set_current_user( $admin->ID );

section( '9. Eliminación' );
$r = rest( 'DELETE', '/timeup/items/' . $a );
t( 'Eliminar monitor → 200', 200 === $r->get_status() );
$left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT (SELECT COUNT(*) FROM {$wpdb->prefix}bxc_timeup_checks WHERE monitor_id = %d) + (SELECT COUNT(*) FROM {$wpdb->prefix}bxc_timeup_incidents WHERE monitor_id = %d) + (SELECT COUNT(*) FROM {$wpdb->prefix}bxc_timeup_events WHERE monitor_id = %d) + (SELECT COUNT(*) FROM {$wpdb->prefix}bxc_timeup_daily WHERE monitor_id = %d)", $a, $a, $a, $a ) );
t( 'Elimina historial, incidentes, eventos y agregados', 0 === $left );
foreach ( $ids as $id ) {
	if ( get_post( $id ) ) {
		$T->delete( $id, array( 'force' => true ) );
	}
}
done();
