<?php
/**
 * BXC DATA-VIEWER 2.x — pruebas de integración (wp eval-file).
 * Requisitos: este sitio con Core + DATA-VIEWER (+ STATS para el origen local) y un segundo sitio con BXC STATS 2.2+
 * accesible por HTTP. Variables de entorno (por defecto, el entorno de pruebas local):
 *   BXC_DV_STATS_PATH  ruta de WordPress del sitio con STATS (se usa wp-cli para sembrar datos y generar la clave)
 *   BXC_DV_WP          comando wp-cli (por defecto «wp --allow-root»)
 * En HTTP local se necesitan los filtros bxc_dataviewer_allow_http y bxc_core_http_allowed_private (host:puerto) aquí,
 * y BXC_STATS_REMOTE_ALLOW_HTTP en el sitio con STATS.
 */
$GLOBALS['bxc_t'] = array( 'pass' => 0, 'fail' => 0 );
function t( string $name, bool $ok, string $detail = '' ): void {
	$GLOBALS['bxc_t'][ $ok ? 'pass' : 'fail' ]++;
	echo ( $ok ? '  ✓ ' : '  ✗ ' ) . $name . ( ! $ok && $detail ? " — $detail" : '' ) . "\n";
}
function section( string $s ): void {
	echo "\n$s\n";
}
function rest( string $method, string $route, array $params = array(), ?array $json = null ): WP_REST_Response {
	$r = new WP_REST_Request( $method, '/bxc/v1' . $route );
	if ( 'GET' === $method ) {
		$r->set_query_params( $params );
	} else {
		foreach ( $params as $k => $v ) {
			$r->set_param( $k, $v );
		}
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

use BXC\DataViewer\Client;
use BXC\DataViewer\Installer;
use BXC\DataViewer\Module;
use BXC\DataViewer\Service;

global $wpdb;
$admin = get_user_by( 'login', 'admin' );
wp_set_current_user( $admin->ID );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient%bxc_rl_%'" );
$run   = 'T' . wp_rand( 10000, 99999 );
$B     = getenv( 'BXC_DV_STATS_PATH' ) ?: '/home/user/wp/b';
$WP    = getenv( 'BXC_DV_WP' ) ?: 'wp --allow-root';
$FIX   = __DIR__ . '/fixtures/stats-site.php';
$on_b  = static function ( string $action ) use ( $B, $WP, $FIX ): array {
	$out = (string) shell_exec( sprintf( '%s --path=%s eval-file %s %s 2>&1', $WP, escapeshellarg( $B ), escapeshellarg( $FIX ), escapeshellarg( $action ) ) );
	return preg_match( '/BXCJSON(\{.*\})/', $out, $m ) ? (array) json_decode( $m[1], true ) : array( 'error' => $out );
};
$T      = Module::type();
$S      = bxc_core_service( 'dataviewer.service' );
$ids    = array();
$notifs = static fn( int $id, string $level ) => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(occurrences),0) FROM {$wpdb->prefix}bxc_notifications WHERE group_key = %s AND user_id = %d", 'dataviewer:' . $id . ':' . $level, $admin->ID ) );
$stats_on = Client::local_available();
// Una conexión local existente se aparta durante la prueba.
$held = get_posts( array( 'post_type' => 'bxc_dlsite', 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => -1, 'meta_query' => array( array( 'key' => '_bxc_dv_uid', 'value' => 'local' ) ) ) ); // phpcs:ignore
foreach ( $held as $h ) {
	update_post_meta( $h, '_bxc_dv_uid', 'hold-local' );
}
register_shutdown_function( static function () use ( $held, &$ids, $T, $on_b ) {
	foreach ( $ids as $i ) {
		if ( $T->get( $i ) ) {
			$T->delete( $i, array( 'force' => true ) );
		}
	}
	foreach ( $held as $h ) {
		update_post_meta( $h, '_bxc_dv_uid', 'local' );
	}
	$on_b( 'restore' );
} );

$seed = $on_b( 'seed' );
if ( empty( $seed['key'] ) ) {
	echo "No se pudo preparar el sitio con STATS ($B): " . ( $seed['error'] ?? '' ) . "\n";
	done();
	return;
}
$URL = $seed['url'];
$UID = $seed['uid'];
$KEY = $seed['key'];

section( '1. Alta y validación' );
$bad = static fn( array $d ) => $T->create( $d + array( 'name' => "X $run" ) );
$e   = $bad( array( 'url' => 'example.com', 'site_uid' => $UID, 'keypass' => $KEY ) );
t( 'URL sin esquema → error en «url»', is_wp_error( $e ) && 'url' === ( $e->get_error_data()['field'] ?? '' ) );
$e = $bad( array( 'url' => $URL, 'site_uid' => 'c25c9ef2-dd9d-48f2-9224-d272e4afc7f0', 'keypass' => $KEY ) );
t( 'UID con formato antiguo (DATA-LINK) → error en «site_uid»', is_wp_error( $e ) && 'site_uid' === ( $e->get_error_data()['field'] ?? '' ) );
$e = $bad( array( 'url' => $URL, 'site_uid' => $UID, 'keypass' => 'bxcdl_xxxx' ) );
t( 'Clave con formato no válido → error en «keypass»', is_wp_error( $e ) && 'keypass' === ( $e->get_error_data()['field'] ?? '' ) );
$e = $bad( array( 'url' => $URL, 'site_uid' => $UID ) );
t( 'Sin clave → error en «keypass»', is_wp_error( $e ) && 'keypass' === ( $e->get_error_data()['field'] ?? '' ) );
remove_all_filters( 'bxc_dataviewer_allow_http' );
$e = $bad( array( 'url' => $URL, 'site_uid' => $UID, 'keypass' => $KEY ) );
t( 'HTTP rechazado sin el filtro de pruebas', is_wp_error( $e ) && str_contains( $e->get_error_message(), 'HTTPS' ) );
add_filter( 'bxc_dataviewer_allow_http', '__return_true' );
$r = rest( 'POST', '/dataviewer/items', array(), array( 'name' => "Sitio B $run", 'source' => 'remote', 'url' => $URL . '/', 'site_uid' => strtoupper( $UID ), 'keypass' => $KEY, 'tags' => array( 'prueba' ) ) );
$id = (int) ( $r->get_data()['id'] ?? 0 );
$ids[] = $id;
t( 'Conexión remota creada por REST', 201 === $r->get_status() && $id > 0, wp_json_encode( $r->get_data() ) );
$rec = $T->get( $id );
t( 'URL normalizada y UID en minúsculas', $URL === $rec['url'] && $UID === $rec['site_uid'] );
t( 'Estado inicial «Sin comprobar»', 'pending' === $rec['connection'] && 'remote' === $rec['source'] && false === $rec['legacy'] );
$e = $bad( array( 'url' => $URL, 'site_uid' => $UID, 'keypass' => $KEY ) );
t( 'Mismo UID dos veces → 409', is_wp_error( $e ) && 409 === ( $e->get_error_data()['status'] ?? 0 ) );
if ( $stats_on ) {
	$lid   = (int) $T->create( array( 'name' => "Local $run", 'source' => 'local', 'url' => 'https://ignorado.example', 'site_uid' => 'x' ) );
	$ids[] = $lid;
	$lrec  = $T->get( $lid );
	t( 'Origen local: URL de este sitio y UID «local», sin clave', $lid > 0 && 'local' === $lrec['site_uid'] && home_url( '/' ) === $lrec['url'] && $lrec['has_keypass'] );
	$e = $T->create( array( 'name' => "Local 2 $run", 'source' => 'local' ) );
	t( 'Segundo origen local → 409', is_wp_error( $e ) && 409 === ( $e->get_error_data()['status'] ?? 0 ) );
}

section( '2. Protección de la clave' );
$meta = (string) get_post_meta( $id, '_bxc_dv_keypass', true );
t( 'Clave cifrada en la base de datos', '' !== $meta && ! str_contains( $meta, substr( $KEY, 15 ) ) );
t( 'Clave descifrable solo en el servidor', $KEY === Module::keypass( $id ) );
$api = rest( 'GET', '/dataviewer/items/' . $id )->get_data();
$js  = wp_json_encode( $api );
t( 'La API nunca devuelve la clave', ! str_contains( $js, substr( $KEY, 15 ) ) && true === $api['has_keypass'] && str_ends_with( $api['keypass_hint'], '_••••' ) );
$r = rest( 'PUT', '/dataviewer/items/' . $id, array(), array( 'notes' => 'nota' ) );
t( 'Editar sin escribir la clave la conserva', 200 === $r->get_status() && $KEY === Module::keypass( $id ) );
t( 'Auditoría sin el valor de la clave', ! (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}bxc_audit WHERE object_id = %s AND ( message LIKE %s OR context LIKE %s )", (string) $id, '%' . $wpdb->esc_like( substr( $KEY, 15 ) ) . '%', '%' . $wpdb->esc_like( substr( $KEY, 15 ) ) . '%' ) ) );

section( '3. Prueba de conexión' );
$r = rest( 'POST', '/dataviewer/test', array(), array( 'source' => 'remote', 'url' => $URL, 'site_uid' => $UID, 'keypass' => $KEY ) );
$d = $r->get_data();
t( 'Prueba correcta con firma verificada', 200 === $r->get_status() && true === ( $d['ok'] ?? false ), wp_json_encode( $d ) );
t( 'Datos del sitio: nombre, URL y versión de STATS', ! empty( $d['remote']['name'] ) && ! empty( $d['remote']['version'] ) && version_compare( $d['remote']['version'], '2.2.0', '>=' ) );
$r = rest( 'POST', '/dataviewer/test', array(), array( 'id' => $id, 'source' => 'remote', 'url' => $URL, 'site_uid' => $UID ) );
t( 'Prueba con la clave guardada (sin reescribirla)', 200 === $r->get_status() );
$wrong = 'bxcst_' . explode( '_', $KEY )[1] . '_' . str_repeat( 'Z', 43 );
$r     = rest( 'POST', '/dataviewer/test', array(), array( 'source' => 'remote', 'url' => $URL, 'site_uid' => $UID, 'keypass' => $wrong ) );
t( 'Clave incorrecta → credenciales rechazadas', 'bxc_dv_auth' === ( $r->get_data()['code'] ?? '' ), wp_json_encode( $r->get_data() ) );
$r = rest( 'POST', '/dataviewer/test', array(), array( 'source' => 'remote', 'url' => $URL, 'site_uid' => 'st-0000000000000000', 'keypass' => $KEY ) );
t( 'UID incorrecto → credenciales rechazadas', 'bxc_dv_auth' === ( $r->get_data()['code'] ?? '' ) );
$r = rest( 'POST', '/dataviewer/test', array(), array( 'source' => 'remote', 'url' => 'http://127.0.0.1:1', 'site_uid' => $UID, 'keypass' => $KEY ) );
t( 'Host privado no autorizado → 400', 400 === $r->get_status() );
if ( $stats_on ) {
	t( 'Prueba del origen local', 200 === rest( 'POST', '/dataviewer/test', array(), array( 'source' => 'local' ) )->get_status() );
}

section( '4. Comprobación y resumen' );
$r = rest( 'POST', '/dataviewer/items/' . $id . '/check' );
$c = $r->get_data();
t( 'Comprobación correcta → Conectado', 200 === $r->get_status() && 'connected' === $c['site']['connection'], wp_json_encode( $c ) );
t( 'Resumen de 30 días = datos del STATS remoto', (int) $seed['sessions'] === (int) $c['result']['overview']['sessions'] && (int) $seed['pageviews'] === (int) $c['result']['overview']['pageviews'], wp_json_encode( $c['result']['overview'] ?? null ) );
t( 'Minigráfico de 30 días', 30 === count( $c['result']['overview']['spark'] ?? array() ) );
t( 'Datos del sitio guardados (versión, zona horaria)', ! empty( $c['site']['remote']['version'] ) && ! empty( $c['site']['remote']['timezone'] ) && false === $c['site']['remote']['leads'] );
$ov = rest( 'GET', '/dataviewer/overview' )->get_data();
$mine = array_values( array_filter( $ov['sites'], static fn( $s ) => (int) $s['id'] === $id ) );
t( 'Panel: sitio con su resumen en caché', $mine && (int) $seed['sessions'] === (int) $mine[0]['overview']['sessions'] && $ov['totals']['connected'] >= 1, wp_json_encode( $mine[0]['overview'] ?? null ) );
t( 'Panel: indica si hay STATS local', $stats_on === (bool) $ov['local_available'] );

section( '5. Interfaz de STATS sobre el sitio conectado (proxy de solo lectura)' );
$P    = static fn( string $op, array $q = array() ) => rest( 'GET', '/dataviewer/items/' . $id . '/stats/' . $op, $q );
$r    = $P( 'meta' );
$m    = $r->get_data();
t( 'meta: 200 con datos del sitio', 200 === $r->get_status() && $URL === $m['site_url'] && "Sitio B $run" === $m['site_name'] && true === $m['remote'] );
t( 'meta: solo lectura (sin editar ni informes programables)', false === $m['caps']['edit'] && false === $m['caps']['reports'] && array() === $m['reports'] && true === $m['caps']['view'] );
t( 'meta: leads no compartidos → sin acceso a leads', false === $m['caps']['leads'] );
$r = $P( 'overview', array( 'preset' => 'last_30', 'compare' => 'previous' ) );
t( 'overview remoto = STATS del sitio', 200 === $r->get_status() && (int) $seed['sessions'] === (int) $r->get_data()['current']['sessions'], wp_json_encode( $r->get_data()['current'] ?? $r->get_data() ) );
$r = $P( 'timeseries', array( 'preset' => 'last_7', 'interval' => 'day' ) );
t( 'timeseries: 7 puntos', 200 === $r->get_status() && 7 === count( $r->get_data()['points'] ?? array() ) );
$r  = $P( 'breakdown', array( 'preset' => 'last_30', 'dim' => 'channel' ) );
$bd = (array) ( $r->get_data()['items'] ?? $r->get_data()['rows'] ?? array() );
t( 'breakdown por canal', 200 === $r->get_status() && count( $bd ) >= 2, wp_json_encode( $r->get_data() ) );
$r = $P( 'breakdown', array( 'preset' => 'last_30', 'dim' => 'campaign' ) );
t( 'breakdown por campaña UTM (verano)', 200 === $r->get_status() && str_contains( strtolower( wp_json_encode( $r->get_data() ) ), 'verano' ) );
foreach ( array( 'heatmap' => array( 'preset' => 'last_30' ), 'realtime' => array(), 'events/items' => array(), 'funnels/items' => array(), 'schedules/items' => array(), 'explore' => array( 'preset' => 'last_30', 'type' => 'pages' ) ) as $op => $q ) {
	$r = $P( $op, $q );
	t( "$op → 200", 200 === $r->get_status(), $r->get_status() . ' ' . wp_json_encode( $r->get_data() ) );
}
$r = $P( 'export', array( 'preset' => 'last_30', 'dataset' => 'report', 'format' => 'csv' ) );
t( 'Exportación CSV del sitio (archivo)', 200 === $r->get_status() && ! empty( $r->get_headers()['X-BXC-Raw'] ) && str_starts_with( (string) $r->get_headers()['Content-Type'], 'text/csv' ) && is_string( $r->get_data() ) && '' !== $r->get_data() );
$r = $P( 'report/html', array( 'preset' => 'last_30' ) );
t( 'Informe HTML del sitio', 200 === $r->get_status() && str_contains( (string) $r->get_data(), '<html' ) );
foreach ( array( 'settings', 'activity', 'remote', 'leads/1/delete' ) as $op ) {
	$r = $P( $op );
	t( "Operación no publicada ($op) → rechazada", in_array( $r->get_status(), array( 403, 404 ), true ), (string) $r->get_status() );
}
t( 'Escritura no disponible: el proxy solo acepta GET', 404 === rest( 'PUT', '/dataviewer/items/' . $id . '/stats/settings', array(), array( 'tracking' => false ) )->get_status() );

section( '6. Leads (datos personales)' );
$r = $P( 'leads' );
t( 'Leads no compartidos por el sitio → 403', 403 === $r->get_status(), $r->get_status() . ' ' . wp_json_encode( $r->get_data() ) );
$on_b( 'leads-on' );
Service::flush( $id );
$r = $P( 'leads' );
$l = (array) ( $r->get_data()['items'] ?? array() );
t( 'Leads compartidos → 200 con el lead del sitio', 200 === $r->get_status() && 1 === count( $l ) && str_contains( wp_json_encode( $l ), 'luis@example.com' ), wp_json_encode( $r->get_data() ) );
t( 'Consulta de leads auditada', (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}bxc_audit WHERE module = 'dataviewer' AND action = 'leads_view' AND object_id = %s", (string) $id ) ) );
$S->check( $id );
t( 'meta: leads compartidos → acceso a leads', true === $P( 'meta' )->get_data()['caps']['leads'] );
$viewer = get_user_by( 'login', 'bxc_dvview' ) ?: get_user_by( 'id', wp_create_user( 'bxc_dvview', wp_generate_password(), 'dvview@example.com' ) );
$viewer->set_role( 'subscriber' );
foreach ( array( BXC\Core\Security\Capabilities::ACCESS, 'bxc_dataviewer_view', 'bxc_dataviewer_edit', 'bxc_dataviewer_personal' ) as $cap ) {
	$viewer->remove_cap( $cap );
}
$viewer->add_cap( BXC\Core\Security\Capabilities::ACCESS );
$viewer->add_cap( 'bxc_dataviewer_view' );
wp_set_current_user( 0 );
wp_set_current_user( $viewer->ID );
t( 'Sin permiso de datos personales → 403 en leads', 403 === $P( 'leads' )->get_status() );
t( 'Sin permiso de datos personales: meta sin leads', false === $P( 'meta' )->get_data()['caps']['leads'] );
t( 'Solo lectura: ve las estadísticas', 200 === $P( 'overview', array( 'preset' => 'last_7' ) )->get_status() );
t( 'Solo lectura: no puede probar, comprobar ni revocar → 403', 403 === rest( 'POST', '/dataviewer/test', array(), array( 'source' => 'local' ) )->get_status() && 403 === rest( 'POST', '/dataviewer/items/' . $id . '/check' )->get_status() && 403 === rest( 'POST', '/dataviewer/items/' . $id . '/revoke' )->get_status() );
t( 'Solo lectura: no puede editar ni eliminar → 403', 403 === rest( 'PUT', '/dataviewer/items/' . $id, array(), array( 'name' => 'x' ) )->get_status() && 403 === rest( 'DELETE', '/dataviewer/items/' . $id )->get_status() );
$sub = get_user_by( 'login', 'bxc_sub' ) ?: get_user_by( 'id', wp_create_user( 'bxc_sub', wp_generate_password(), 'sub@example.com' ) );
wp_set_current_user( $sub->ID );
t( 'Sin permiso: panel y estadísticas → 403', 403 === rest( 'GET', '/dataviewer/overview' )->get_status() && 403 === $P( 'overview' )->get_status() );
wp_set_current_user( $admin->ID );
$on_b( 'leads-off' );
Service::flush( $id );

section( '7. Caché' );
$calls = 0;
add_filter( 'pre_http_request', $count = static function ( $pre ) use ( &$calls ) {
	++$calls;
	return $pre;
}, 1 );
$P( 'overview', array( 'preset' => 'last_90' ) );
$P( 'overview', array( 'preset' => 'last_90' ) );
t( 'Consulta repetida servida desde caché (1 llamada)', 1 === $calls, (string) $calls );
$P( 'realtime' );
$P( 'realtime' );
t( 'Tiempo real nunca en caché', 3 === $calls, (string) $calls );
rest( 'POST', '/dataviewer/items/' . $id . '/check' );
$calls = 0;
$P( 'overview', array( 'preset' => 'last_90' ) );
t( 'Comprobación manual vacía la caché', 1 === $calls, (string) $calls );
remove_filter( 'pre_http_request', $count, 1 );

section( '8. Errores y avisos' );
$on_b( 'ips:10.20.30.40' );
Service::flush( $id );
$x = $S->fetch( $id, 'overview', array( 'preset' => 'last_7' ) );
t( 'IP no autorizada en el sitio → error «forbidden»', is_wp_error( $x ) && 'bxc_dv_forbidden' === $x->get_error_code(), is_wp_error( $x ) ? $x->get_error_code() : wp_json_encode( $x ) );
$on_b( 'ips:127.0.0.1' );
$x = $S->fetch( $id, 'overview', array( 'preset' => 'last_7' ) );
t( 'IP autorizada → vuelve a responder', is_array( $x ) && 200 === $x['status'] );
$rot = $on_b( 'rotate' );
$S->flush( $id );
$S->check( $id );
$rec = $T->get( $id );
t( 'Clave rotada en el sitio → error de credenciales', 'error' === $rec['connection'] && str_contains( $rec['last_error'], 'Credenciales' ), $rec['last_error'] );
t( 'Aviso crítico al rechazar credenciales', $notifs( $id, 'critical' ) >= 1 );
$r = rest( 'PUT', '/dataviewer/items/' . $id, array(), array( 'keypass' => $rot['key'] ) );
$c = rest( 'POST', '/dataviewer/items/' . $id . '/check' )->get_data();
t( 'Clave nueva → conectado y error limpio', 'connected' === $c['site']['connection'] && '' === $c['site']['last_error'] && 0 === $c['site']['failures'] );
t( 'Aviso de conexión restablecida', $notifs( $id, 'success' ) >= 1 );
$fid   = (int) $T->create( array( 'name' => "Caído $run", 'url' => 'http://127.0.0.1:8082/no-existe', 'site_uid' => 'st-' . bin2hex( random_bytes( 8 ) ), 'keypass' => $rot['key'] ) );
$ids[] = $fid;
add_filter( 'pre_http_request', $down = static fn( $pre, $args, $url ) => str_contains( $url, '/no-existe' ) ? new WP_Error( 'http_request_failed', 'cURL error 7: Failed to connect' ) : $pre, 5, 3 );
for ( $i = 0; $i < 3; $i++ ) {
	$S->check( $fid );
}
remove_filter( 'pre_http_request', $down, 5 );
$f = $T->get( $fid );
t( 'Sitio sin respuesta: error y fallos contados', 'error' === $f['connection'] && 3 === $f['failures'] && str_contains( $f['last_error'], 'No se pudo conectar' ) );
t( 'Aviso al tercer fallo (sin repetir)', 1 === $notifs( $fid, 'warning' ) );
$ov = rest( 'GET', '/dataviewer/overview' )->get_data();
t( 'Panel: alerta del sitio con error', (bool) array_filter( $ov['alerts'], static fn( $a ) => "Caído $run" === $a['title'] ) );
$x = rest( 'GET', '/dataviewer/items/' . $fid . '/stats/overview' );
t( 'Proxy con sitio caído → 502 con mensaje', 502 === $x->get_status() );

if ( $stats_on ) {
	section( '9. Origen local (STATS de este sitio)' );
	$PL = static fn( string $op, array $q = array() ) => rest( 'GET', '/dataviewer/items/' . $lid . '/stats/' . $op, $q );
	$lr = new WP_REST_Request( 'GET', '/bxc/v1/stats/overview' );
	$lr->set_query_params( array( 'preset' => 'last_30' ) );
	$lo = rest_do_request( $lr )->get_data();
	$r  = $PL( 'overview', array( 'preset' => 'last_30' ) );
	t( 'overview local = API de STATS', 200 === $r->get_status() && $lo['current'] === $r->get_data()['current'] );
	t( 'meta local: solo lectura y leads según permisos', false === $PL( 'meta' )->get_data()['caps']['edit'] && current_user_can( 'bxc_dataviewer_personal' ) === $PL( 'meta' )->get_data()['caps']['leads'] );
	$c = rest( 'POST', '/dataviewer/items/' . $lid . '/check' )->get_data();
	t( 'Comprobación local → conectado', 'connected' === $c['site']['connection'] );
}

section( '10. Informes (fuente DATA-VIEWER)' );
if ( function_exists( 'bxc_core_service' ) && class_exists( '\BXC\Reports\Sources' ) ) {
	$client = (int) bxc_core_service( 'clients' )->create( array( 'trade_name' => "Cliente DV $run" ) );
	$T->update( $id, array( 'client_id' => $client ) );
	\BXC\Reports\Sources::reset();
	$res = \BXC\Reports\Sources::fetch( 'dataviewer.traffic', array( 'client_id' => $client, 'from' => wp_date( 'Y-m-d', time() - 29 * DAY_IN_SECONDS ), 'to' => wp_date( 'Y-m-d' ), 'compare' => false, 'user_id' => $admin->ID ) );
	$kp  = array_column( (array) ( $res['kpis'] ?? array() ), null, 'key' );
	t( 'Reports: tráfico del sitio conectado', 'real' === ( $res['status'] ?? '' ) && (int) $seed['sessions'] === (int) ( $kp['sessions']['value'] ?? -1 ), wp_json_encode( $res ) );
	$T->update( $id, array( 'client_id' => 0 ) );
	bxc_core_service( 'clients' )->delete( $client );
} else {
	echo "  (REPORTS no activo: se omite)\n";
}

section( '11. Revocación, migración y eliminación' );
$r = rest( 'POST', '/dataviewer/items/' . $id . '/revoke' );
t( 'Revocar: sin clave y «Sin credencial»', 200 === $r->get_status() && false === $r->get_data()['has_keypass'] && 'revoked' === $r->get_data()['connection'] && '' === Module::keypass( $id ) );
$x = $S->fetch( $id, 'overview' );
t( 'Sin clave no se consulta el sitio', is_wp_error( $x ) && 'bxc_dv_keypass' === $x->get_error_code() );
$u = $T->update( $id, array( 'status' => 'archived' ) );
$x = $S->fetch( $id, 'overview' );
t( 'Conexión sin clave puede archivarse; archivada no consulta', ! is_wp_error( $u ) && is_wp_error( $x ) && 'bxc_dv_archived' === $x->get_error_code(), is_wp_error( $u ) ? $u->get_error_message() : ( is_wp_error( $x ) ? $x->get_error_code() : '' ) );
// Conexión heredada de DATA-LINK (1.x): UID UUID y clave bxcdl_.
$old = wp_insert_post( array( 'post_type' => 'bxc_dlsite', 'post_status' => 'publish', 'post_title' => "Antiguo $run" ) );
$ids[] = $old;
foreach ( array( '_bxc_status' => 'active', '_bxc_data' => wp_slash( wp_json_encode( array( 'name' => "Antiguo $run", 'url' => 'https://antiguo.example', 'site_uid' => 'c25c9ef2-dd9d-48f2-9224-d272e4afc7f0' ) ) ), '_bxc_dv_uid' => 'c25c9ef2-dd9d-48f2-9224-d272e4afc7f0', '_bxc_dv_keypass' => 'cifrada', '_bxc_dv_conn' => 'connected', '_bxc_dv_last_sync' => '2026-01-01' ) as $k => $v ) {
	update_post_meta( $old, $k, $v );
}
$prev = get_option( 'bxc_dataviewer_version' );
update_option( 'bxc_dataviewer_version', '1.2.0', false );
Installer::maybe_upgrade();
$o = $T->get( $old );
t( 'Migración desde 1.x: conexión antigua sin credencial y con aviso', ! ( $dbg = wp_json_encode( $o ) ) || 'revoked' === $o['connection'] && true === $o['legacy'] && str_contains( $o['last_error'], 'DATA-LINK' ) && ! get_post_meta( $old, '_bxc_dv_keypass', true ) && ! get_post_meta( $old, '_bxc_dv_last_sync', true ), $dbg );
t( 'Versión registrada tras migrar', BXC_DATAVIEWER_VERSION === get_option( 'bxc_dataviewer_version' ) );
t( 'Tareas de sincronización retiradas', ! function_exists( 'as_has_scheduled_action' ) || ! as_has_scheduled_action( 'bxc_core_job', array( array( 'job' => 'dataviewer.sync', 'args' => array(), 'attempt' => 1 ) ), 'bxc-agency' ) );
$r = rest( 'DELETE', '/dataviewer/items/' . $id, array( 'force' => true ) );
t( 'Eliminación definitiva', 200 === $r->get_status() && ! $T->get( $id ) );
done();
