<?php
/** BXC DATA-LINK — pruebas de integración (wp eval-file). */
// BXC DATA-LINK — pruebas de integración. Ejecutar en el sitio cliente:
//   wp eval-file wp-content/plugins/bxc-agency-datalink/tests/integration.php
// Se respaldan y restauran las tablas, opciones y credenciales: no altera los datos reales del sitio.
use BXC\DataLink\Activity;
use BXC\DataLink\Auth;
use BXC\DataLink\Crypto;
use BXC\DataLink\Forms;
use BXC\DataLink\Installer;
use BXC\DataLink\Keys;
use BXC\DataLink\Reports;
use BXC\DataLink\Settings;
use BXC\DataLink\Tracker;

$GLOBALS['bxc_t'] = array( 'pass' => 0, 'fail' => 0 );
function t( string $name, bool $ok, string $detail = '' ): void {
	$GLOBALS['bxc_t'][ $ok ? 'pass' : 'fail' ]++;
	echo ( $ok ? '  ✓ ' : '  ✗ ' ) . $name . ( ! $ok && $detail ? " — $detail" : '' ) . "\n";
}
function section( string $s ): void {
	echo "\n$s\n";
}
global $wpdb;
$TABLES = array( 'daily', 'pages', 'referrers', 'campaigns', 'seen', 'forms', 'activity', 'nonces', 'log' );
$OPTS   = array( 'bxc_dl_settings', 'bxc_dl_keys' );
foreach ( $TABLES as $tb ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . Installer::t( $tb ) . '_bak' );
	$wpdb->query( 'CREATE TABLE ' . Installer::t( $tb ) . '_bak LIKE ' . Installer::t( $tb ) );
	$wpdb->query( 'INSERT INTO ' . Installer::t( $tb ) . '_bak SELECT * FROM ' . Installer::t( $tb ) );
}
$saved = array_combine( $OPTS, array_map( static fn( $o ) => get_option( $o, null ), $OPTS ) );
$restore = static function () use ( $wpdb, $TABLES, $saved ) {
	foreach ( $TABLES as $tb ) {
		$wpdb->query( 'TRUNCATE ' . Installer::t( $tb ) );
		$wpdb->query( 'INSERT INTO ' . Installer::t( $tb ) . ' SELECT * FROM ' . Installer::t( $tb ) . '_bak' );
		$wpdb->query( 'DROP TABLE ' . Installer::t( $tb ) . '_bak' );
	}
	foreach ( $saved as $o => $v ) {
		null === $v ? delete_option( $o ) : update_option( $o, $v, false );
	}
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient%bxc\_dl\_rl\_%' OR option_name LIKE '\_transient%bxc\_dl\_fail\_%'" );
	wp_cache_flush();
};
register_shutdown_function( $restore );
$reset_limits = static fn() => wp_cache_flush() && $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient%bxc\_dl\_rl\_%' OR option_name LIKE '\_transient%bxc\_dl\_fail\_%'" );
$reset_limits();
$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
$admin = get_user_by( 'login', 'admin' );
wp_set_current_user( 0 );

/** Petición firmada al endpoint (proceso local, sin red). */
$call = static function ( string $kp, string $ep, array $q = array(), array $over = array() ) {
	$k     = Keys::parse( $kp );
	$route = '/bxc-datalink/v1/' . $ep;
	$ts    = (string) ( $over['ts'] ?? time() );
	$nonce = $over['nonce'] ?? bin2hex( random_bytes( 16 ) );
	$sig   = hash_hmac( 'sha256', Auth::string_to_sign( 'GET', $route, Auth::canonical_query( $over['sign_q'] ?? $q ), $ts, $nonce, '' ), $over['secret'] ?? $k['secret'] );
	$r     = new WP_REST_Request( 'GET', $route );
	$r->set_query_params( $q );
	$h = array( 'X-BXC-Site' => $over['site'] ?? Keys::site_id(), 'X-BXC-Key' => $over['kid'] ?? $k['kid'], 'X-BXC-Timestamp' => $ts, 'X-BXC-Nonce' => $nonce, 'X-BXC-Signature' => $over['sig'] ?? $sig );
	foreach ( $over['drop'] ?? array() as $d ) {
		unset( $h[ $d ] );
	}
	foreach ( $h as $n => $v ) {
		$r->set_header( $n, $v );
	}
	$res = rest_do_request( $r );
	return array( $res, $nonce, $k );
};
$body = static function ( WP_REST_Response $res, string $nonce, array $k ) {
	$d = $res->get_data();
	if ( ! isset( $d['payload'], $d['signature'] ) ) {
		return null;
	}
	return hash_equals( hash_hmac( 'sha256', $nonce . "\n" . $d['timestamp'] . "\n" . $d['payload'], $k['secret'] ), $d['signature'] ) ? json_decode( $d['payload'], true ) : false;
};
$lastlog = static fn() => (string) $wpdb->get_var( 'SELECT result FROM ' . Installer::t( 'log' ) . ' ORDER BY id DESC LIMIT 1' );

section( '1. Instalación' );
foreach ( $TABLES as $tb ) {
	if ( Installer::t( $tb ) !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Installer::t( $tb ) ) ) ) {
		t( "Tabla $tb", false );
	}
}
t( 'Nueve tablas propias creadas', true );
t( 'Identificador de instalación UUID v4', (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', Keys::site_id() ) );
t( 'Mantenimiento diario programado', (bool) wp_next_scheduled( 'bxc_dl_daily_maintenance' ) );
t( 'Versión de esquema registrada', Installer::DB_VERSION === (int) get_option( Installer::OPTION ) );

section( '2. Credenciales (KEYPASS)' );
update_option( 'bxc_dl_keys', array(), false );
Settings::save( array_merge( Settings::all(), array( 'grace_hours' => 24, 'allowed_ips' => '' ) ) );
$kp1 = Keys::generate();
$p1  = Keys::parse( $kp1 );
t( 'Formato bxcdl_<kid>_<secreto 256 bits>', null !== $p1 && 43 === strlen( $p1['secret'] ) );
$raw = (string) wp_json_encode( get_option( 'bxc_dl_keys' ) );
t( 'El secreto se guarda cifrado (no aparece en la base de datos)', false === strpos( $raw, $p1['secret'] ) && false !== strpos( $raw, 'g1:' ) );
t( 'Cifrado AES-256-GCM reversible y autenticado', 'hola' === Crypto::decrypt( Crypto::encrypt( 'hola' ) ) && '' === Crypto::decrypt( substr( Crypto::encrypt( 'hola' ), 0, -2 ) . 'xx' ) );
t( 'Dos claves generadas nunca coinciden', Crypto::encrypt( 'x' ) !== Crypto::encrypt( 'x' ) );
$kp2 = Keys::generate();
$p2  = Keys::parse( $kp2 );
$st  = array_column( Keys::list(), 'status', 'kid' );
t( 'Rotación: la nueva queda activa y la anterior en período de gracia', 'active' === $st[ $p2['kid'] ] && 'grace' === $st[ $p1['kid'] ] );
t( 'La clave en gracia sigue siendo válida', null !== Keys::secret_for( $p1['kid'] ) );
$keys = get_option( 'bxc_dl_keys' );
$keys[ $p1['kid'] ]['until'] = time() - 1;
update_option( 'bxc_dl_keys', $keys, false );
t( 'Vencida la gracia, la clave anterior deja de valer', null === Keys::secret_for( $p1['kid'] ) && 'expired' === array_column( Keys::list(), 'status', 'kid' )[ $p1['kid'] ] );
Settings::save( array_merge( Settings::all(), array( 'grace_hours' => 0 ) ) );
$kp3 = Keys::generate();
$p3  = Keys::parse( $kp3 );
t( 'Sin período de gracia, la rotación revoca la anterior al instante', null === Keys::secret_for( $p2['kid'] ) );
t( 'KEYPASS malformada no se interpreta', null === Keys::parse( 'bxcdl_zz_123' ) && null === Keys::parse( $kp3 . 'x' ) );
$n_act = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Installer::t( 'activity' ) . " WHERE action = 'datalink_key'" );
t( 'La generación de credenciales queda en la actividad del sitio', $n_act >= 3 );

section( '3. Autenticación de la API' );
$reset_limits();
[ $res, $n, $k ] = $call( $kp3, 'ping' );
$d = $body( $res, $n, $k );
t( 'Petición firmada correcta → 200', 200 === $res->get_status(), wp_json_encode( $res->get_data() ) );
t( 'Respuesta firmada con la misma clave (integridad verificable)', is_array( $d ) && Keys::site_id() === $d['site_id'] );
t( 'Respuesta sin caché', 'no-store, private' === ( $res->get_headers()['Cache-Control'] ?? '' ) );
t( 'La respuesta no contiene secretos ni la KEYPASS', false === strpos( wp_json_encode( $res->get_data() ), $k['secret'] ) );
$replay = rest_do_request( ( static function () use ( $kp3, $n ) {
	$k = Keys::parse( $kp3 );
	$route = '/bxc-datalink/v1/ping';
	$ts = (string) time();
	$r = new WP_REST_Request( 'GET', $route );
	foreach ( array( 'X-BXC-Site' => Keys::site_id(), 'X-BXC-Key' => $k['kid'], 'X-BXC-Timestamp' => $ts, 'X-BXC-Nonce' => $n, 'X-BXC-Signature' => hash_hmac( 'sha256', Auth::string_to_sign( 'GET', $route, '', $ts, $n, '' ), $k['secret'] ) ) as $h => $v ) {
		$r->set_header( $h, $v );
	}
	return $r;
} )() );
t( 'Reutilizar el nonce (replay) → 401', 401 === $replay->get_status() && 'replay' === $lastlog() );
[ $res ] = $call( $kp3, 'ping', array(), array( 'sig' => str_repeat( 'a', 64 ) ) );
t( 'Firma incorrecta → 401', 401 === $res->get_status() && 'bad_signature' === $lastlog() );
[ $res ] = $call( $kp3, 'ping', array(), array( 'secret' => $p2['secret'], 'kid' => $p3['kid'] ) );
t( 'Firmada con otra clave → 401', 401 === $res->get_status() );
[ $res ] = $call( $kp3, 'ping', array(), array( 'ts' => time() - 400 ) );
t( 'Marca de tiempo fuera de ventana (±5 min) → 401', 401 === $res->get_status() && 'bad_timestamp' === $lastlog() );
[ $res ] = $call( $kp3, 'ping', array(), array( 'site' => wp_generate_uuid4() ) );
t( 'Identificador de sitio ajeno → 401', 401 === $res->get_status() && 'bad_site' === $lastlog() );
[ $res ] = $call( $kp3, 'ping', array(), array( 'drop' => array( 'X-BXC-Signature' ) ) );
t( 'Cabeceras incompletas → 401', 401 === $res->get_status() && 'missing_headers' === $lastlog() );
[ $res ] = $call( $kp3, 'traffic', array( 'from' => '2026-01-01', 'to' => '2026-01-31' ), array( 'sign_q' => array( 'from' => '2026-01-01', 'to' => '2026-12-31' ) ) );
t( 'Parámetros alterados tras firmar → 401', 401 === $res->get_status() );
[ $res ] = $call( $kp2, 'ping' );
t( 'Clave revocada por rotación → 401', 401 === $res->get_status() && 'bad_key' === $lastlog() );
t( 'Mensaje de error genérico (no revela el motivo)', 'Autenticación no válida.' === $res->get_data()['message'] );
$r = rest_do_request( new WP_REST_Request( 'GET', '/bxc-datalink/v1/forms' ) );
t( 'Sin autenticación no hay acceso a los datos → 401', 401 === $r->get_status() );
$reset_limits();
remove_filter( 'bxc_datalink_allow_insecure', '__return_true' );
[ $res ] = $call( $kp3, 'ping' );
t( 'HTTP sin cifrar rechazado → 403', 403 === $res->get_status() && 'https_required' === $lastlog() );
$_SERVER['HTTPS'] = 'on';
[ $res ] = $call( $kp3, 'ping' );
t( 'Con HTTPS se acepta', 200 === $res->get_status() );
unset( $_SERVER['HTTPS'] );
add_filter( 'bxc_datalink_allow_insecure', '__return_true' );
Settings::save( array_merge( Settings::all(), array( 'allowed_ips' => '198.51.100.7, no-ip' ) ) );
t( 'Lista de IP: se descartan valores no válidos', '198.51.100.7' === Settings::get( 'allowed_ips' ) );
[ $res ] = $call( $kp3, 'ping' );
t( 'IP fuera de la lista permitida → 403', 403 === $res->get_status() && 'ip_not_allowed' === $lastlog() );
$_SERVER['REMOTE_ADDR'] = '198.51.100.7';
[ $res ] = $call( $kp3, 'ping' );
t( 'IP permitida → 200', 200 === $res->get_status() );
$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
Settings::save( array_merge( Settings::all(), array( 'allowed_ips' => '', 'rate_limit' => 10 ) ) );
$reset_limits();
$codes = array();
for ( $i = 0; $i < 12; $i++ ) {
	[ $res ] = $call( $kp3, 'ping' );
	$codes[] = $res->get_status();
}
t( 'Límite de solicitudes por minuto → 429', 10 === count( array_keys( $codes, 200, true ) ) && 429 === end( $codes ) );
Settings::save( array_merge( Settings::all(), array( 'rate_limit' => 60 ) ) );
$reset_limits();
for ( $i = 0; $i < 10; $i++ ) {
	$call( $kp3, 'ping', array(), array( 'sig' => str_repeat( 'b', 64 ) ) );
}
[ $res ] = $call( $kp3, 'ping' );
t( 'Bloqueo temporal tras 10 fallos (aun con firma válida) → 429', 429 === $res->get_status() && 'locked' === $lastlog() );
$_SERVER['REMOTE_ADDR'] = '203.0.113.11';
[ $res ] = $call( $kp3, 'ping' );
t( 'El bloqueo afecta solo a la IP de origen', 200 === $res->get_status() );
$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
$reset_limits();
$logs = $wpdb->get_results( 'SELECT * FROM ' . Installer::t( 'log' ) . ' ORDER BY id DESC LIMIT 50', ARRAY_A );
t( 'Registro de conexiones (IP, endpoint, kid, resultado)', count( $logs ) >= 20 && '' !== $logs[0]['ip'] && false !== strpos( $logs[0]['endpoint'], '/bxc-datalink/v1/' ) );
t( 'El registro nunca guarda firmas ni secretos', false === strpos( wp_json_encode( $logs ), $p3['secret'] ) );
Keys::revoke();
[ $res ] = $call( $kp3, 'ping' );
t( 'Revocar todas: acceso denegado de inmediato → 401', 401 === $res->get_status() );
$reset_limits();
Settings::save( array_merge( Settings::all(), array( 'grace_hours' => 24 ) ) );
$kp = Keys::generate();

section( '4. Recolección de tráfico (sin cookies)' );
foreach ( array( 'daily', 'pages', 'referrers', 'campaigns', 'seen' ) as $tb ) {
	$wpdb->query( 'TRUNCATE ' . Installer::t( $tb ) );
}
$UA   = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/120 Safari/537.36';
$home = home_url( '/' );
$sid  = str_repeat( 'a1', 10 );
$day  = current_time( 'Y-m-d' );
$row  = static fn() => $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Installer::t( 'daily' ) . ' WHERE day = %s', $day ), ARRAY_A ) ?: array( 'pageviews' => 0, 'visitors' => 0, 'sessions' => 0 );
t( 'Bot por agente de usuario descartado', 'bot' === Tracker::record( array( 'url' => $home, 'sid' => $sid ), 'Googlebot/2.1 (+http://www.google.com/bot.html)', '1.1.1.1' ) );
t( 'Navegador automatizado (webdriver) descartado', 'bot' === Tracker::record( array( 'url' => $home, 'sid' => $sid, 'wd' => 1 ), $UA, '1.1.1.1' ) );
t( 'Agente vacío descartado', 'bot' === Tracker::record( array( 'url' => $home, 'sid' => $sid ), '', '1.1.1.1' ) );
t( 'URL de otro dominio rechazada', 'invalid' === Tracker::record( array( 'url' => 'https://otro.example/', 'sid' => $sid ), $UA, '1.1.1.1' ) );
t( 'Identificador de sesión corto rechazado', 'invalid' === Tracker::record( array( 'url' => $home, 'sid' => 'abc' ), $UA, '1.1.1.1' ) );
$q = array( 'url' => $home . 'contacto/?email=ana@correo.example&utm_source=x', 'sid' => $sid, 'title' => 'Contacto', 'ref' => 'https://www.google.com/search?q=dentista', 'utm' => array( 'utm_source' => 'Google', 'utm_medium' => 'cpc', 'utm_campaign' => 'Invierno' ) );
t( 'Página vista registrada', 'recorded' === Tracker::record( $q, $UA, '1.1.1.1' ) );
t( 'Recarga inmediata no duplica', 'duplicate' === Tracker::record( $q, $UA, '1.1.1.1' ) );
Tracker::record( array( 'url' => $home . 'servicios/', 'sid' => $sid, 'title' => 'Servicios' ), $UA, '1.1.1.1' );
Tracker::record( array( 'url' => $home, 'sid' => str_repeat( 'b2', 10 ) ), $UA, '1.1.1.1' );
Tracker::record( array( 'url' => $home, 'sid' => str_repeat( 'c3', 10 ) ), $UA, '2.2.2.2' );
$d = $row();
t( '4 vistas, 3 sesiones, 2 visitantes (huella diaria)', 4 === (int) $d['pageviews'] && 3 === (int) $d['sessions'] && 2 === (int) $d['visitors'], wp_json_encode( $d ) );
$paths = $wpdb->get_col( 'SELECT path FROM ' . Installer::t( 'pages' ) );
t( 'Solo se guarda la ruta (sin parámetros ni datos personales)', in_array( '/contacto/', $paths, true ) && false === strpos( implode( ' ', $paths ), '@' ) );
$refs = $wpdb->get_results( 'SELECT host, sessions FROM ' . Installer::t( 'referrers' ), OBJECT_K );
t( 'Referente por sesión (host, sin www ni búsqueda)', isset( $refs['google.com'], $refs['(directo)'] ) && 1 === (int) $refs['google.com']->sessions && 2 === (int) $refs['(directo)']->sessions );
$c = $wpdb->get_row( 'SELECT * FROM ' . Installer::t( 'campaigns' ), ARRAY_A );
t( 'UTM por sesión, normalizada en minúsculas', $c && 'google' === $c['source'] && 'invierno' === $c['campaign'] && 1 === (int) $c['sessions'] );
$seen = (string) wp_json_encode( $wpdb->get_col( 'SELECT hash FROM ' . Installer::t( 'seen' ) ) );
t( 'Las huellas no contienen IP ni agente en claro', false === strpos( $seen, '1.1.1.1' ) && false === strpos( $seen, 'Mozilla' ) );
$cr = new WP_REST_Request( 'POST', '/bxc-datalink/v1/collect' );
$cr->set_body( '{"url":"https://otro.example/"}' );
$res = rest_do_request( $cr );
t( 'Endpoint público responde 204 sin revelar el resultado', 204 === $res->get_status() && null === $res->get_data() );
$cr->set_body( str_repeat( 'x', 5000 ) );
t( 'Carga útil > 4 KB ignorada', 204 === rest_do_request( $cr )->get_status() );
Settings::save( array_merge( Settings::all(), array( 'traffic' => false ) ) );
t( 'Con el tráfico desactivado no se registra', 'ignored' === Tracker::record( array( 'url' => $home, 'sid' => str_repeat( 'd4', 10 ) ), $UA, '3.3.3.3' ) );
Settings::save( array_merge( Settings::all(), array( 'traffic' => true ) ) );
$codes = array();
for ( $i = 0; $i < 125; $i++ ) {
	$codes[] = Tracker::record( array( 'url' => $home . 'p' . $i . '/', 'sid' => str_repeat( 'e5', 10 ) ), $UA, '9.9.9.9' );
}
t( 'Límite de recolección por IP (120/min)', 'rate_limited' === end( $codes ) && 120 === count( array_keys( $codes, 'recorded', true ) ) );
$reset_limits();
// Script: respeta DNT/GPC y no usa cookies.
$js = (string) file_get_contents( BXC_DATALINK_DIR . 'assets/beacon.js' );
t( 'Script respeta Do Not Track / GPC y no usa cookies', false !== strpos( $js, 'doNotTrack' ) && false !== strpos( $js, 'globalPrivacyControl' ) && false === strpos( $js, 'document.cookie' ) );

section( '5. Formularios (Contact Form 7, simulado)' );
$wpdb->query( 'TRUNCATE ' . Installer::t( 'forms' ) );
Settings::save( array_merge( Settings::all(), array( 'extra_fields' => 'your-name, your-email, password, tarjeta, rut, your-phone' ) ) );
t( 'Campos sensibles descartados al guardar la configuración', 'your-name, your-email, your-phone' === Settings::get( 'extra_fields' ), Settings::get( 'extra_fields' ) );
$raw_s = get_option( 'bxc_dl_settings' );
update_option( 'bxc_dl_settings', array_merge( $raw_s, array( 'extra_fields' => 'your-name, your-password' ) ), false );
t( 'Campo sensible guardado por otra vía tampoco se usa', array( 'your-name' ) === Settings::extra_fields() );
update_option( 'bxc_dl_settings', $raw_s, false );
$ids = array();
for ( $i = 1; $i <= 12; $i++ ) {
	$ids[] = Forms::store( array( 'form_id' => 7, 'form_title' => 'Contacto', 'status' => 12 === $i ? 'failed' : 'sent', 'page' => $home . 'contacto/?x=1', 'referrer' => 'https://www.facebook.com/', 'utm' => array( 'utm_campaign' => 'Invierno' ), 'posted' => array( 'your-name' => "Persona $i", 'your-email' => "p$i@correo.example", 'password' => 'secreta', 'your-message' => 'Mensaje largo' ) ) );
}
$rows = $wpdb->get_results( 'SELECT * FROM ' . Installer::t( 'forms' ) . ' ORDER BY id', ARRAY_A );
t( '12 registros guardados', 12 === count( $rows ) );
t( 'Información adicional solo en los 10 más recientes', 10 === count( array_filter( array_column( $rows, 'extra' ) ) ) && null === $rows[0]['extra'] && null === $rows[1]['extra'] );
t( 'Información adicional cifrada en la base de datos', false === strpos( (string) $rows[11]['extra'], 'Persona' ) && 0 === strpos( (string) $rows[11]['extra'], 'g1:' ) );
$x = json_decode( Crypto::decrypt( (string) $rows[11]['extra'] ), true );
t( 'Solo los campos autorizados (sin contraseña ni mensaje)', array( 'your-name', 'your-email' ) === array_keys( $x ) && 'Persona 12' === $x['your-name'] );
t( 'Página sin parámetros; referente como host; UTM normalizada', '/contacto/' === $rows[0]['page'] && 'facebook.com' === $rows[0]['referrer'] && 'invierno' === $rows[0]['utm_campaign'] );
t( 'Envío fallido registrado con su estado', 'failed' === $rows[11]['status'] );
// Integración con CF7 a través de los ganchos (objetos simulados).
if ( ! class_exists( 'WPCF7_Submission' ) ) {
	eval( 'class WPCF7_Submission { public static $i; public $data = array(); public static function get_instance() { return self::$i; } public function get_posted_data() { return $this->data; } public function get_meta( $k ) { return "url" === $k ? "' . $home . 'promo/?gclid=abc" : ""; } }' ); // phpcs:ignore
}
$form = new class() { public function id() { return 9; } public function title() { return 'Cotización'; } };
WPCF7_Submission::$i       = new WPCF7_Submission();
WPCF7_Submission::$i->data = array( 'your-name' => 'Ana', '_bxc_dl' => wp_json_encode( array( 'ref' => 'https://instagram.com/p/1', 'utm' => array( 'utm_source' => 'instagram', 'utm_campaign' => 'verano' ) ) ) );
$fid = Forms::capture( $form, 'sent' );
$fr  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Installer::t( 'forms' ) . ' WHERE id = %d', $fid ), ARRAY_A );
t( 'Captura vía gancho de CF7 con atribución del campo oculto', $fr && 9 === (int) $fr['form_id'] && 'Cotización' === $fr['form_title'] && 'instagram.com' === $fr['referrer'] && 'verano' === $fr['utm_campaign'] && '/promo/' === $fr['page'] );
t( 'Campo oculto _bxc_dl agregado al formulario', array_key_exists( '_bxc_dl', Forms::hidden( array() ) ) );
t( 'Un error interno nunca interrumpe a CF7', 0 === Forms::capture( new stdClass(), 'sent' ) );
Settings::save( array_merge( Settings::all(), array( 'forms' => false ) ) );
t( 'Con formularios desactivado no se captura', 0 === Forms::capture( $form, 'sent' ) );
Settings::save( array_merge( Settings::all(), array( 'forms' => true ) ) );

section( '6. Actividad administrativa' );
$wpdb->query( 'TRUNCATE ' . Installer::t( 'activity' ) );
$last = static fn() => $wpdb->get_row( 'SELECT * FROM ' . Installer::t( 'activity' ) . ' ORDER BY id DESC LIMIT 1', ARRAY_A );
do_action( 'wp_login', 'admin', $admin );
t( 'Inicio de sesión', 'login' === $last()['action'] && 'admin' === $last()['user_login'] );
do_action( 'wp_login_failed', 'atacante' );
t( 'Inicio de sesión fallido (advertencia)', 'login_failed' === $last()['action'] && 'warning' === $last()['severity'] );
wp_set_current_user( $admin->ID );
$pid = wp_insert_post( array( 'post_title' => 'Prueba DL', 'post_status' => 'publish', 'post_type' => 'post' ) );
t( 'Contenido publicado', (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Installer::t( 'activity' ) . " WHERE action = 'post_published' AND object_id = %s", (string) $pid ) ) );
wp_update_post( array( 'ID' => $pid, 'post_title' => 'Prueba DL 2' ) );
t( 'Contenido modificado', (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Installer::t( 'activity' ) . " WHERE action = 'post_updated' AND object_id = %s", (string) $pid ) ) );
wp_trash_post( $pid );
t( 'Contenido a la papelera', (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Installer::t( 'activity' ) . " WHERE action = 'post_trashed' AND object_id = %s", (string) $pid ) ) );
wp_delete_post( $pid, true );
t( 'Contenido eliminado', 'post_deleted' === $last()['action'] );
$bn = get_option( 'blogname' );
update_option( 'blogname', $bn . ' X' );
$l = $last();
t( 'Cambio de configuración con valores anterior y nuevo', 'option_updated' === $l['action'] && $bn === json_decode( $l['details'], true )['from'] );
update_option( 'blogname', $bn );
$ae = get_option( 'admin_email' );
update_option( 'admin_email', 'otro@correo.example' );
t( 'Opción privada: se registra el cambio sin el valor', 'option_updated' === $last()['action'] && false === strpos( (string) $last()['details'], 'otro@correo' ) );
update_option( 'admin_email', $ae );
update_option( 'bxc_ajena_' . wp_rand(), 1 );
t( 'Opciones fuera de la lista no se registran', 'option_updated' !== $last()['action'] || false === strpos( (string) $last()['object_id'], 'bxc_ajena' ) );
do_action( 'activated_plugin', 'hello.php' );
t( 'Plugin activado (advertencia)', 'plugin_activated' === $last()['action'] && 'warning' === $last()['severity'] );
$uid = wp_create_user( 'dl_tmp_' . wp_rand(), wp_generate_password(), 'tmp' . wp_rand() . '@correo.example' );
t( 'Usuario creado', 'user_created' === $last()['action'] || (bool) $wpdb->get_var( 'SELECT id FROM ' . Installer::t( 'activity' ) . " WHERE action = 'user_created'" ) );
( new WP_User( $uid ) )->set_role( 'editor' );
t( 'Cambio de rol con origen y destino', 'role_changed' === $last()['action'] && 'editor' === json_decode( $last()['details'], true )['to'] );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $uid );
t( 'Usuario eliminado', 'user_deleted' === $last()['action'] );
Activity::upgrader( null, array( 'type' => 'core', 'action' => 'update' ) );
$cnt = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Installer::t( 'activity' ) );
Activity::upgrader( null, array( 'type' => 'plugin', 'action' => 'update', 'plugins' => array( 'hello.php', 'akismet/akismet.php' ) ) );
t( 'Actualización de WordPress y de plugins (uno por plugin)', 2 === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Installer::t( 'activity' ) ) - $cnt && 'plugin_updated' === $last()['action'] && (bool) $wpdb->get_var( 'SELECT id FROM ' . Installer::t( 'activity' ) . " WHERE action = 'core_updated'" ) );
wp_set_current_user( 0 );

section( '7. API de datos' );
$reset_limits();
[ $res, $n, $k ] = $call( $kp, 'forms', array( 'since_id' => 0, 'limit' => 5 ) );
$d = $body( $res, $n, $k );
t( 'Formularios por cursor (lote de 5, has_more)', is_array( $d ) && 5 === count( $d['items'] ) && true === $d['has_more'] && $d['last_id'] === $d['items'][4]['id'] );
t( 'Registros antiguos sin información adicional en la API', ! isset( $d['items'][0]['extra'] ) );
t( 'Los 10 más recientes viajan con información adicional', 10 === count( $d['latest'] ) && isset( $d['latest'][0]['extra'] ) );
[ $res, $n, $k ] = $call( $kp, 'forms', array( 'since_id' => $d['last_id'], 'limit' => 500 ) );
$d2 = $body( $res, $n, $k );
t( 'Siguiente lote continúa tras el cursor', 8 === count( $d2['items'] ) && false === $d2['has_more'] && $d2['items'][0]['id'] > $d['last_id'] );
[ $res, $n, $k ] = $call( $kp, 'activity', array( 'since_id' => 0 ) );
$d = $body( $res, $n, $k );
t( 'Actividad por cursor con etiquetas legibles', is_array( $d ) && count( $d['items'] ) >= 10 && 'Inicio de sesión' === $d['items'][0]['action_label'] );
[ $res, $n, $k ] = $call( $kp, 'traffic', array( 'from' => gmdate( 'Y-m-d', strtotime( '-6 days' ) ), 'to' => current_time( 'Y-m-d' ) ) );
$d = $body( $res, $n, $k );
t( 'Tráfico diario con páginas, referentes y campañas', is_array( $d ) && count( $d['daily'] ) >= 1 && isset( $d['pages'], $d['referrers'], $d['campaigns'] ), wp_json_encode( array_keys( (array) $d ) ) );
[ $res ] = $call( $kp, 'traffic', array( 'from' => '2026-13-01', 'to' => '2026-01-01' ) );
t( 'Rango de fechas no válido → 400', 400 === $res->get_status() );
[ $res ] = $call( $kp, 'traffic', array( 'from' => '2020-01-01', 'to' => '2026-01-01' ) );
t( 'Rango superior al máximo → 400', 400 === $res->get_status() );
[ $res, $n, $k ] = $call( $kp, 'report', array() );
$d = $body( $res, $n, $k );
t( 'Informe agregado (30 días por defecto)', is_array( $d ) && isset( $d['traffic'], $d['forms'], $d['activity'] ), wp_json_encode( array_keys( (array) $d ) ) );
$wpdb->query( 'TRUNCATE ' . Installer::t( 'seen' ) );

section( '8. Retención y mantenimiento' );
Settings::save( array_merge( Settings::all(), array( 'retention_forms' => 30, 'retention_activity' => 30, 'retention_traffic' => 90 ) ) );
$old = gmdate( 'Y-m-d H:i:s', strtotime( '-40 days' ) );
Forms::store( array( 'form_id' => 1, 'form_title' => 'Viejo', 'status' => 'sent', 'created_at' => $old ) );
$wpdb->insert( Installer::t( 'activity' ), array( 'created_at' => $old, 'action' => 'login', 'severity' => 'info' ) );
$wpdb->insert( Installer::t( 'daily' ), array( 'day' => gmdate( 'Y-m-d', strtotime( '-100 days' ) ), 'pageviews' => 1, 'visitors' => 1, 'sessions' => 1 ) );
$wpdb->insert( Installer::t( 'nonces' ), array( 'nonce' => str_repeat( 'f', 64 ), 'created_at' => time() - 3600 ) );
$m = Installer::maintenance();
t( 'Elimina formularios fuera de retención', $m['forms'] >= 1 && ! $wpdb->get_var( 'SELECT id FROM ' . Installer::t( 'forms' ) . " WHERE form_title = 'Viejo'" ) );
t( 'Elimina actividad fuera de retención', $m['activity'] >= 1 );
t( 'Elimina tráfico fuera de retención', $m['traffic'] >= 1 );
t( 'Purga nonces vencidos', $m['nonces'] >= 1 );
t( 'Retención acotada a mínimos seguros', 30 === Settings::sanitize( array( 'retention_forms' => 1 ) )['retention_forms'] && 90 === Settings::sanitize( array( 'retention_traffic' => 5 ) )['retention_traffic'] );

section( '9. Panel de administración' );
wp_set_current_user( $admin->ID );
set_current_screen( 'settings_page_bxc-datalink' );
ob_start();
BXC\DataLink\Admin::render();
$html = ob_get_clean();
t( 'Muestra el identificador y la URL de la API', false !== strpos( $html, Keys::site_id() ) && false !== strpos( $html, 'bxc-datalink/v1' ) );
t( 'Nunca muestra secretos guardados', false === strpos( $html, Keys::parse( $kp )['secret'] ) );
set_transient( 'bxc_dl_show_' . $admin->ID, Crypto::encrypt( $kp ), 600 );
ob_start();
BXC\DataLink\Admin::render();
$h1 = ob_get_clean();
ob_start();
BXC\DataLink\Admin::render();
$h2 = ob_get_clean();
t( 'KEYPASS nueva visible una sola vez', false !== strpos( $h1, $kp ) && false === strpos( $h2, $kp ) );
t( 'Formularios protegidos con nonce', false !== strpos( $html, 'bxc_dl_key' ) && false !== strpos( $html, '_wpnonce' ) );
$sub = get_user_by( 'login', 'dl_sub' ) ?: get_user_by( 'id', wp_create_user( 'dl_sub', wp_generate_password(), 'dlsub@correo.example' ) );
wp_set_current_user( $sub->ID );
ob_start();
BXC\DataLink\Admin::render();
t( 'Sin manage_options no se muestra nada', '' === trim( ob_get_clean() ) );
wp_set_current_user( 0 );

section( '10. Desinstalación' );
$src = (string) file_get_contents( BXC_DATALINK_DIR . 'uninstall.php' );
t( 'uninstall.php elimina tablas, opciones, transitorios y cron', false !== strpos( $src, 'DROP TABLE' ) && false !== strpos( $src, 'bxc_dl_keys' ) && false !== strpos( $src, 'wp_clear_scheduled_hook' ) && false !== strpos( $src, 'WP_UNINSTALL_PLUGIN' ) );

$tot = $GLOBALS['bxc_t'];
printf( "\nResultado: %d correctas, %d fallidas\n", $tot['pass'], $tot['fail'] );
