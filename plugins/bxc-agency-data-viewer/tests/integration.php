<?php
/** BXC DATA-VIEWER — pruebas de integración (wp eval-file). */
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
// Requisitos: un sitio con BXC DATA-LINK accesible. Variables de entorno (por defecto, el entorno de pruebas local):
//   BXC_DL_URL, BXC_DL_UID, BXC_DL_KEYPASS. En HTTP local se necesita el filtro bxc_dataviewer_allow_http
//   y, si el host es privado, bxc_core_http_allowed_private (host:puerto).
use BXC\DataViewer\Client;
use BXC\DataViewer\Installer;
use BXC\DataViewer\Module;
use BXC\DataViewer\Repository;
use BXC\DataViewer\Sync;

$DL_URL = getenv( 'BXC_DL_URL' ) ?: 'http://localhost:8081';
$DL_UID = getenv( 'BXC_DL_UID' ) ?: 'c25c9ef2-dd9d-48f2-9224-d272e4afc7f0';
$DL_KP  = getenv( 'BXC_DL_KEYPASS' ) ?: trim( (string) @file_get_contents( '/tmp/claude-0/kp.txt' ) );
$T      = Module::type();
$S      = bxc_core_service( 'dataviewer.service' );
$ids    = array();
$notifs = static fn( int $id, string $level ) => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(occurrences),0) FROM {$wpdb->prefix}bxc_notifications WHERE group_key = %s AND user_id = %d", 'dataviewer:' . $id . ':' . $level, $admin->ID ) );
// Una conexión existente con el mismo identificador se aparta durante la prueba (se restaura al final).
$held = get_posts( array( 'post_type' => 'bxc_dlsite', 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => -1, 'meta_query' => array( array( 'key' => '_bxc_dv_uid', 'value' => $DL_UID ) ) ) ); // phpcs:ignore
foreach ( $held as $h ) {
	update_post_meta( $h, '_bxc_dv_uid', 'hold-' . $DL_UID );
}
register_shutdown_function( static function () use ( $held, $DL_UID, &$ids, $T ) {
	foreach ( $ids as $i ) {
		if ( $T->get( $i ) ) {
			$T->delete( $i, array( 'force' => true ) );
		}
	}
	foreach ( $held as $h ) {
		update_post_meta( $h, '_bxc_dv_uid', $DL_UID );
	}
} );

section( '1. Alta y validación' );
remove_all_filters( 'bxc_dataviewer_allow_http' );
$base = array( 'name' => "Sitio $run", 'url' => $DL_URL, 'site_uid' => $DL_UID, 'keypass' => $DL_KP );
$r = rest( 'POST', '/dataviewer/items', array(), $base );
t( 'HTTP sin cifrar rechazado por defecto (exige HTTPS)', 400 === $r->get_status() && false !== strpos( $r->get_data()['message'], 'HTTPS' ) );
add_filter( 'bxc_dataviewer_allow_http', '__return_true' );
$r = rest( 'POST', '/dataviewer/items', array(), array_merge( $base, array( 'url' => 'http://192.168.1.20' ) ) );
t( 'Red privada rechazada (SSRF) → 400', 400 === $r->get_status() );
$r = rest( 'POST', '/dataviewer/items', array(), array_merge( $base, array( 'url' => 'ftp://x.example' ) ) );
t( 'Esquema no válido → 400', 400 === $r->get_status() );
$r = rest( 'POST', '/dataviewer/items', array(), array_merge( $base, array( 'site_uid' => 'no-es-uuid' ) ) );
t( 'Identificador no UUID → 400', 400 === $r->get_status() && 'site_uid' === ( $r->get_data()['data']['field'] ?? '' ) );
$r = rest( 'POST', '/dataviewer/items', array(), array_diff_key( $base, array( 'keypass' => 1 ) ) );
t( 'KEYPASS obligatoria al crear → 400', 400 === $r->get_status() );
$r = rest( 'POST', '/dataviewer/items', array(), array_merge( $base, array( 'keypass' => 'clave-cualquiera' ) ) );
t( 'KEYPASS con formato no válido → 400', 400 === $r->get_status() );
$r = rest( 'POST', '/dataviewer/items', array(), $base );
$site = $r->get_data();
t( 'Conexión creada → 201', 201 === $r->get_status(), wp_json_encode( $site ) );
$ids[] = $id = (int) $site['id'];
t( 'Estado inicial: pendiente de sincronizar', 'pending' === $site['connection'] && null === $site['last_sync_at'] );
$r = rest( 'POST', '/dataviewer/items', array(), array_merge( $base, array( 'name' => 'Duplicado' ) ) );
t( 'La misma instalación no se conecta dos veces → 409', 409 === $r->get_status() );

section( '2. Protección de la KEYPASS' );
$raw = (string) get_post_meta( $id, '_bxc_dv_keypass', true );
t( 'Guardada cifrada (libsodium)', 0 === strpos( $raw, 'bxc1:' ) && false === strpos( $raw, substr( $DL_KP, 15 ) ) );
$secret = substr( $DL_KP, 15 );
$outs   = array( rest( 'GET', '/dataviewer/items/' . $id )->get_data(), rest( 'GET', '/dataviewer/items' )->get_data(), $site );
t( 'Nunca se devuelve por la API (detalle, listado, alta)', false === strpos( wp_json_encode( $outs ), $secret ) );
t( 'Solo se muestra una pista (bxcdl_<kid>_••••)', $site['has_keypass'] && preg_match( '/^bxcdl_[0-9a-f]{8}_••••$/u', $site['keypass_hint'] ) );
$aud = (string) wp_json_encode( $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}bxc_audit ORDER BY id DESC LIMIT 20", ARRAY_A ) );
t( 'La auditoría registra el cambio sin el valor', false !== strpos( $aud, 'credential_set' ) && false === strpos( $aud, $secret ) );
$logs = (string) @file_get_contents( WP_CONTENT_DIR . '/debug.log' );
t( 'No aparece en el registro de errores', false === strpos( $logs, $secret ) );
$r = rest( 'PUT', '/dataviewer/items/' . $id, array(), array( 'notes' => 'Editado sin tocar la clave' ) );
t( 'Editar sin indicar KEYPASS conserva la guardada', 200 === $r->get_status() && $r->get_data()['has_keypass'] && get_post_meta( $id, '_bxc_dv_keypass', true ) === $raw );

section( '3. Prueba de conexión' );
$r = rest( 'POST', '/dataviewer/items/' . $id . '/test' );
$d = $r->get_data();
t( 'Prueba con la credencial guardada → 200', 200 === $r->get_status(), wp_json_encode( $d ) );
t( 'Devuelve versión de WordPress, DATA-LINK y API', ! empty( $d['remote']['wp_version'] ) && 'v1' === $d['remote']['api'] && isset( $d['latency_ms'] ) );
$r = rest( 'POST', '/dataviewer/test', array(), array( 'url' => $DL_URL, 'site_uid' => $DL_UID, 'keypass' => $DL_KP ) );
t( 'Prueba antes de guardar → 200', 200 === $r->get_status() );
$r = rest( 'POST', '/dataviewer/test', array(), array( 'url' => $DL_URL, 'site_uid' => $DL_UID, 'keypass' => '', 'id' => $id ) );
t( 'Prueba al editar sin reescribir la KEYPASS (usa la guardada)', 200 === $r->get_status() );
$r = rest( 'POST', '/dataviewer/test', array(), array( 'url' => $DL_URL, 'site_uid' => wp_generate_uuid4(), 'keypass' => $DL_KP ) );
t( 'Identificador incorrecto → rechazado por el sitio', 502 === $r->get_status() && 'bxc_dv_auth' === $r->get_data()['code'] );
$r = rest( 'POST', '/dataviewer/test', array(), array( 'url' => $DL_URL, 'site_uid' => $DL_UID, 'keypass' => 'bxcdl_' . substr( $DL_KP, 6, 8 ) . '_' . str_repeat( 'A', 43 ) ) );
t( 'KEYPASS incorrecta → credenciales rechazadas', 502 === $r->get_status() && 'bxc_dv_auth' === $r->get_data()['code'] );
add_filter( 'bxc_core_http_allowed_private', $priv = static fn( $l ) => array_merge( $l, array( '127.0.0.1:8091' ) ) );
$r = rest( 'POST', '/dataviewer/test', array(), array( 'url' => 'http://127.0.0.1:8091', 'site_uid' => $DL_UID, 'keypass' => $DL_KP ) );
t( 'Sitio inaccesible → error claro', 502 === $r->get_status() && 'bxc_dv_unreachable' === $r->get_data()['code'] );
$r = rest( 'POST', '/dataviewer/test', array(), array( 'url' => 'http://127.0.0.1:8090', 'site_uid' => $DL_UID, 'keypass' => $DL_KP ) );
t( 'Sitio sin DATA-LINK → error claro', 502 === $r->get_status() && in_array( $r->get_data()['code'], array( 'bxc_dv_notfound', 'bxc_dv_format', 'bxc_dv_http' ), true ), wp_json_encode( $r->get_data() ) );

section( '4. Sincronización' );
$remote = rest( 'POST', '/dataviewer/items/' . $id . '/test' )->get_data()['remote']['counts'];
$r = rest( 'POST', '/dataviewer/items/' . $id . '/sync' );
$d = $r->get_data();
t( 'Primera sincronización → 200', 200 === $r->get_status(), wp_json_encode( $d ) );
$st = $d['result']['stats'] ?? array();
t( 'Descarga todos los formularios y eventos del sitio', $remote['forms'] === $st['forms_new'] && $remote['activity'] === $st['activity_new'], wp_json_encode( array( $remote, $st ) ) );
t( 'Tráfico inicial (hasta 90 días)', $st['days'] >= 1 && $st['days'] <= 90 );
t( 'Estado conectado con fecha de sincronización', 'connected' === $d['site']['connection'] && null !== $d['site']['last_sync_at'] && 0 === $d['site']['failures'] );
t( 'Guarda la versión remota', ! empty( $d['site']['remote']['plugin_version'] ) );
$cnt = static fn( string $tb ) => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Installer::t( $tb ) . ' WHERE site_id = %d', $id ) );
$f1  = $cnt( 'forms' );
$a1  = $cnt( 'activity' );
$tr1 = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(sessions) FROM ' . Installer::t( 'traffic' ) . ' WHERE site_id = %d', $id ) );
$d2  = rest( 'POST', '/dataviewer/items/' . $id . '/sync' )->get_data()['result']['stats'];
t( 'Segunda sincronización incremental: sin duplicados', 0 === $d2['forms_new'] && 0 === $d2['activity_new'] && $f1 === $cnt( 'forms' ) && $a1 === $cnt( 'activity' ) );
t( 'Tráfico: solo los últimos días se reemplazan (sin duplicar)', $d2['days'] <= Sync::OVERLAP_DAYS + 1 && $tr1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(sessions) FROM ' . Installer::t( 'traffic' ) . ' WHERE site_id = %d', $id ) ) );
t( 'Información adicional solo en los 10 más recientes y cifrada', 10 >= (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Installer::t( 'forms' ) . ' WHERE site_id = %d AND extra IS NOT NULL', $id ) ) && ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Installer::t( 'forms' ) . " WHERE site_id = %d AND extra IS NOT NULL AND extra NOT LIKE 'bxc1:%%'", $id ) ) );
$n = Sync::store_forms( $id, array( array( 'id' => 1, 'created_at' => '2026-01-01T00:00:00Z', 'form_title' => 'X' ) ) );
t( 'Clave única (sitio, id remoto): un reenvío no duplica', 0 === $n );
$sy = rest( 'GET', '/dataviewer/items/' . $id . '/syncs' )->get_data();
t( 'Historial de sincronizaciones con estadísticas y duración', 2 <= $sy['total'] && 'ok' === $sy['items'][0]['status'] && isset( $sy['items'][0]['duration_ms'] ) );
set_transient( 'bxc_dv_lock_' . $id, 1, 60 );
$r = rest( 'POST', '/dataviewer/items/' . $id . '/sync' );
t( 'Bloqueo: no se ejecutan dos sincronizaciones a la vez → 409', 409 === $r->get_status() );
delete_transient( 'bxc_dv_lock_' . $id );
$aud = (string) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}bxc_audit WHERE action = 'manual_sync' AND object_id = %d", $id ) );
t( 'Sincronización manual auditada', (int) $aud >= 2 );

section( '5. Integridad de las respuestas' );
$tamper = static function ( $pre, $args, $url ) {
	if ( false === strpos( $url, 'bxc-datalink' ) ) {
		return $pre;
	}
	return array( 'headers' => array(), 'body' => wp_json_encode( array( 'payload' => '{"site_id":"x"}', 'timestamp' => (string) time(), 'signature' => str_repeat( '0', 64 ) ) ), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
};
add_filter( 'pre_http_request', $tamper, 10, 3 );
$res = Client::get( Sync::connection( $id ), 'ping' );
t( 'Respuesta con firma no válida → datos descartados', is_wp_error( $res ) && 'bxc_dv_signature' === $res->get_error_code() );
remove_filter( 'pre_http_request', $tamper, 10 );
$plain = static function ( $pre, $args, $url ) {
	return false === strpos( $url, 'bxc-datalink' ) ? $pre : array( 'headers' => array(), 'body' => '<html>hola</html>', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
};
add_filter( 'pre_http_request', $plain, 10, 3 );
$res = Client::get( Sync::connection( $id ), 'ping' );
t( 'Respuesta sin formato esperado → error', is_wp_error( $res ) && 'bxc_dv_format' === $res->get_error_code() );
remove_filter( 'pre_http_request', $plain, 10 );
$bad = Sync::store_traffic( $id, '2026-01-01', '2026-01-31', array( 'daily' => array( array( 'day' => '2025-12-31', 'pageviews' => 1, 'visitors' => 1, 'sessions' => 1 ), array( 'day' => 'x', 'pageviews' => 1 ) ) ) );
t( 'Días fuera del rango solicitado o mal formados se ignoran', 0 === $bad );

section( '6. Errores, reintentos y avisos' );
$s2 = $T->create( array( 'name' => "Caído $run", 'url' => 'http://127.0.0.1:8091', 'site_uid' => wp_generate_uuid4() ), array( 'keypass' => $DL_KP ) );
if ( is_wp_error( $s2 ) ) {
	$r  = rest( 'POST', '/dataviewer/items', array(), array( 'name' => "Caído $run", 'url' => 'http://127.0.0.1:8091', 'site_uid' => wp_generate_uuid4(), 'keypass' => $DL_KP ) );
	$s2 = (int) ( $r->get_data()['id'] ?? 0 );
}
$ids[] = $s2;
$wpdb->query( "DELETE FROM {$wpdb->prefix}bxc_notifications WHERE group_key LIKE 'dataviewer:{$s2}:%'" );
$sched = bxc_core_service( 'scheduler' );
$sched->run( array( 'job' => 'dataviewer.sync', 'args' => array( 'id' => $s2 ), 'attempt' => 1 ) );
$m = $T->get( $s2 );
t( 'Sitio inaccesible: estado de error con mensaje', 'error' === $m['connection'] && '' !== $m['last_error'] && 1 === $m['failures'] );
$retry = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}actionscheduler_actions WHERE status = 'pending' AND args LIKE '%dataviewer.sync%' AND args LIKE '%\"id\":{$s2}%' AND args LIKE '%\"attempt\":2%'" );
t( 'Error transitorio: reintento programado con espera', 1 === $retry );
t( 'Sin aviso en el primer fallo de red', 0 === $notifs( $s2, 'warning' ) );
$sched->run( array( 'job' => 'dataviewer.sync', 'args' => array( 'id' => $s2 ), 'attempt' => 2 ) );
$sched->run( array( 'job' => 'dataviewer.sync', 'args' => array( 'id' => $s2 ), 'attempt' => 3 ) );
t( 'Aviso al tercer fallo consecutivo', 1 === $notifs( $s2, 'warning' ) && 3 === $T->get( $s2 )['failures'] );
$wpdb->query( "DELETE FROM {$wpdb->prefix}actionscheduler_actions WHERE args LIKE '%dataviewer.sync%' AND args LIKE '%\"id\":{$s2}%'" );
$syn = rest( 'GET', '/dataviewer/items/' . $s2 . '/syncs' )->get_data();
t( 'Fallos registrados en el historial', 3 === $syn['total'] && 'error' === $syn['items'][0]['status'] );
// Credencial rechazada: aviso inmediato y sin reintento.
update_post_meta( $id, '_bxc_dv_keypass', BXC\Core\Security\Crypto::encrypt( 'bxcdl_' . substr( $DL_KP, 6, 8 ) . '_' . str_repeat( 'B', 43 ) ) );
$wpdb->query( "DELETE FROM {$wpdb->prefix}bxc_notifications WHERE group_key LIKE 'dataviewer:{$id}:%'" );
$before = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Installer::t( 'forms' ) . ' WHERE site_id = %d', $id ) );
$sched->run( array( 'job' => 'dataviewer.sync', 'args' => array( 'id' => $id ), 'attempt' => 1 ) );
t( 'Credencial rechazada: aviso crítico inmediato', 1 === $notifs( $id, 'critical' ) && 'error' === $T->get( $id )['connection'] );
$retry = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}actionscheduler_actions WHERE status = 'pending' AND args LIKE '%dataviewer.sync%' AND args LIKE '%\"id\":{$id}%' AND args LIKE '%\"attempt\":2%'" );
t( 'Credencial rechazada: sin reintentos inútiles', 0 === $retry );
t( 'Ante un fallo se conservan los datos anteriores', $before === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Installer::t( 'forms' ) . ' WHERE site_id = %d', $id ) ) );
$r = rest( 'GET', '/dataviewer/overview' );
t( 'El panel general muestra la alerta', in_array( $id, array_column( $r->get_data()['alerts'], 'site_id' ), true ) );
rest( 'PUT', '/dataviewer/items/' . $id, array(), array( 'keypass' => $DL_KP ) );
rest( 'POST', '/dataviewer/items/' . $id . '/sync' );
t( 'Recuperación: vuelve a conectado y avisa del restablecimiento', 'connected' === $T->get( $id )['connection'] && 1 === $notifs( $id, 'success' ) );

section( '7. Informes' );
$to   = current_time( 'Y-m-d' );
$from = gmdate( 'Y-m-d', strtotime( $to . ' -29 days' ) );
$r    = rest( 'GET', '/dataviewer/items/' . $id . '/report', array( 'from' => $from, 'to' => $to ) );
$rep  = $r->get_data();
t( 'Informe individual → 200', 200 === $r->get_status() );
$sum = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(sessions) FROM ' . Installer::t( 'traffic' ) . ' WHERE site_id = %d AND day BETWEEN %s AND %s', $id, $from, $to ) );
t( 'Totales de tráfico coinciden con la caché', $sum === (int) $rep['traffic']['totals']['sessions'] );
t( 'Período anterior del mismo largo', 30 === (int) round( ( strtotime( $rep['period']['prev_to'] ) - strtotime( $rep['period']['prev_from'] ) ) / DAY_IN_SECONDS ) + 1 && $rep['period']['prev_to'] === gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) ) );
t( 'Variación porcentual calculada', null === $rep['traffic']['delta']['sessions'] || is_numeric( $rep['traffic']['delta']['sessions'] ) );
t( 'Serie diaria completa (30 días, con ceros)', 30 === count( $rep['traffic']['daily'] ) );
t( 'Conversión = formularios / sesiones', null === $rep['forms']['conversion'] || abs( $rep['forms']['conversion'] - round( $rep['forms']['total'] / max( 1, $rep['traffic']['totals']['sessions'] ) * 100, 2 ) ) < 0.01 );
t( 'Formularios por campaña, referente y formulario', isset( $rep['forms']['by_campaign'], $rep['forms']['by_referrer'], $rep['forms']['by_form'] ) );
t( 'Últimos 10 registros con información adicional (permiso de datos personales)', count( $rep['forms']['latest'] ) <= 10 && $rep['forms']['personal'] && isset( $rep['forms']['latest'][0]['extra'] ) );
t( 'Actividad: usuarios, inicios de sesión, cambios', isset( $rep['activity']['admins'], $rep['activity']['logins'], $rep['activity']['changes'], $rep['activity']['recent'] ) );
$r = rest( 'GET', '/dataviewer/items/' . $id . '/report', array( 'from' => '2026-02-30', 'to' => 'x' ) );
t( 'Fechas no válidas: se usa el período por defecto', 200 === $r->get_status() && 30 === count( $r->get_data()['traffic']['daily'] ) );
$ov = rest( 'GET', '/dataviewer/overview', array( 'from' => $from, 'to' => $to ) )->get_data();
t( 'Panel general: indicadores consolidados', $ov['kpis']['sites'] >= 2 && $ov['kpis']['connected'] >= 1 && isset( $ov['kpis']['visitors_delta'], $ov['kpis']['records_total'] ) );
$row = array_values( array_filter( $ov['sites'], static fn( $s ) => $s['id'] === $id ) )[0] ?? null;
t( 'Panel general: fila por sitio con mini serie de 14 días', $row && 14 === count( $row['spark'] ) && $row['sessions'] === (int) $rep['traffic']['totals']['sessions'] );
$sm = bxc_core_service( 'summary' )->module_summary( 'dataviewer' );
t( 'Resumen para el dashboard del núcleo', isset( $sm['metrics'] ) || is_array( $sm ) );

section( '8. Permisos' );
$viewer = get_user_by( 'login', 'bxc_dvview' ) ?: get_user_by( 'id', wp_create_user( 'bxc_dvview', wp_generate_password(), 'dvview@example.com' ) );
$viewer->set_role( 'subscriber' );
foreach ( array( BXC\Core\Security\Capabilities::ACCESS, 'bxc_dataviewer_view', 'bxc_dataviewer_personal' ) as $cap ) {
	$viewer->remove_cap( $cap );
}
wp_set_current_user( $sub_id );
t( 'Sin permiso: el panel no es accesible → 403', 403 === rest( 'GET', '/dataviewer/overview' )->get_status() );
t( 'Sin permiso: el informe no es accesible → 403', 403 === rest( 'GET', '/dataviewer/items/' . $id . '/report' )->get_status() );
$viewer->add_cap( BXC\Core\Security\Capabilities::ACCESS );
$viewer->add_cap( 'bxc_dataviewer_view' );
wp_set_current_user( $viewer->ID );
$r = rest( 'GET', '/dataviewer/items/' . $id . '/report' );
t( 'Solo lectura: ve el informe → 200', 200 === $r->get_status(), (string) $r->get_status() );
t( 'Sin permiso de datos personales: información adicional oculta', false === $r->get_data()['forms']['personal'] && ! isset( $r->get_data()['forms']['latest'][0]['extra'] ) );
t( 'Solo lectura: no puede sincronizar → 403', 403 === rest( 'POST', '/dataviewer/items/' . $id . '/sync' )->get_status() );
t( 'Solo lectura: no puede probar ni revocar → 403', 403 === rest( 'POST', '/dataviewer/items/' . $id . '/test' )->get_status() && 403 === rest( 'POST', '/dataviewer/items/' . $id . '/revoke' )->get_status() );
t( 'Solo lectura: no puede editar ni eliminar → 403', 403 === rest( 'PUT', '/dataviewer/items/' . $id, array(), array( 'name' => 'x' ) )->get_status() && 403 === rest( 'DELETE', '/dataviewer/items/' . $id )->get_status() );
$viewer->add_cap( 'bxc_dataviewer_personal' );
wp_set_current_user( 0 );
wp_set_current_user( $viewer->ID );
$r = rest( 'GET', '/dataviewer/items/' . $id . '/report' );
t( 'Con permiso de datos personales: información adicional visible', true === $r->get_data()['forms']['personal'] );
wp_set_current_user( $dev_id );
t( 'Rol desarrollador: acceso completo', 200 === rest( 'GET', '/dataviewer/overview' )->get_status() );
wp_set_current_user( $admin->ID );

section( '9. Tarea de optimización (TASKS)' );
$r = rest( 'POST', '/dataviewer/items/' . $id . '/task', array(), array( 'title' => "Mejorar conversión $run", 'description' => 'Revisar formulario de contacto', 'priority' => 'high', 'period' => "$from a $to" ) );
$tk = $r->get_data();
t( 'Tarea creada → 201', 201 === $r->get_status(), wp_json_encode( $tk ) );
$task = isset( $tk['id'] ) ? bxc_core_service( 'tasks.service' )->get( (int) $tk['id'] ) : null;
t( 'Con prioridad, sitio y período en la descripción', $task && 'high' === $task['priority'] && false !== strpos( $task['description'], $DL_URL ) && false !== strpos( $task['description'], $from ) );
t( 'Origen DATA-VIEWER (módulo y sitio) para trazabilidad', $task && 'dataviewer' === ( $task['origin_module'] ?? '' ) && $id === (int) ( $task['origin_id'] ?? 0 ) );
if ( $task ) {
	bxc_core_service( 'tasks.service' )->delete( (int) $tk['id'] );
}

section( '10. Revocación, desactivación y eliminación' );
$r = rest( 'POST', '/dataviewer/items/' . $id . '/revoke' );
t( 'Revocar → credencial eliminada del visor', 200 === $r->get_status() && false === $r->get_data()['has_keypass'] && 'revoked' === $r->get_data()['connection'] && '' === get_post_meta( $id, '_bxc_dv_keypass', true ) );
t( 'Tras revocar se conservan los datos sincronizados', $f1 === $cnt( 'forms' ) );
$r = rest( 'POST', '/dataviewer/items/' . $id . '/sync' );
t( 'Sin credencial no se sincroniza → 409', 409 === $r->get_status() );
t( 'La revocación queda auditada', (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}bxc_audit WHERE action = 'credential_revoked' AND object_id = %d", $id ) ) );
rest( 'PUT', '/dataviewer/items/' . $id, array(), array( 'keypass' => $DL_KP, 'status' => 'disabled' ) );
t( 'Instalación desactivada: no se sincroniza → 409', 409 === rest( 'POST', '/dataviewer/items/' . $id . '/sync' )->get_status() );
t( 'Desactivada: no entra en la sincronización horaria', ! in_array( $id, BXC\DataViewer\Service::site_ids( 0, true ), true ) );
rest( 'PUT', '/dataviewer/items/' . $id, array(), array( 'status' => 'active' ) );
$u2 = wp_generate_uuid4();
rest( 'PUT', '/dataviewer/items/' . $id, array(), array( 'site_uid' => $u2 ) );
t( 'Cambiar el identificador vacía la caché (otra instalación)', 0 === $cnt( 'forms' ) && 'pending' === $T->get( $id )['connection'] && '' === get_post_meta( $id, '_bxc_dv_cursor_forms', true ) );
rest( 'PUT', '/dataviewer/items/' . $id, array(), array( 'site_uid' => $DL_UID ) );
rest( 'POST', '/dataviewer/items/' . $id . '/sync' );
t( 'Nueva sincronización completa tras el cambio', $f1 === $cnt( 'forms' ) );
$r = rest( 'DELETE', '/dataviewer/items/' . $id, array( 'force' => true ) );
t( 'Eliminar la conexión borra su caché local', in_array( $r->get_status(), array( 200, 204 ), true ) && 0 === $cnt( 'forms' ) && 0 === $cnt( 'traffic' ) && 0 === $cnt( 'syncs' ) );
$cl = Repository::cleanup();
t( 'Limpieza programada de retención local', isset( $cl['syncs'], $cl['activity'], $cl['forms'] ) );
foreach ( array( BXC\Core\Security\Capabilities::ACCESS, 'bxc_dataviewer_view', 'bxc_dataviewer_personal' ) as $cap ) {
	$viewer->remove_cap( $cap );
}
done();
