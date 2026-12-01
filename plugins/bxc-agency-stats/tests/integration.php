<?php
/**
 * Pruebas funcionales STATS. Ejecutar: wp eval-file wp-content/plugins/bxc-agency-stats/tests/integration.php
 * Requiere: STATS activo y usuario «admin». Funciona con BXC Agency Core 1.3.0+ (modo suite) o sin él (modo independiente):
 * ejecutar en ambos escenarios. Respalda y restaura las tablas y ajustes de STATS.
 */
define( 'BXC_STATS_NOCACHE', true );
define( 'BXC_STATS_TESTING', true );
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
	foreach ( $params as $k => $v ) {
		$r->set_param( $k, $v );
	}
	if ( null !== $json ) {
		$r->set_header( 'content-type', 'application/json' );
		$r->set_body( wp_json_encode( $json ) );
	}
	return rest_do_request( $r );
}

use BXC\Stats\Classify;
use BXC\Stats\Events;
use BXC\Stats\Export;
use BXC\Stats\Funnels;
use BXC\Stats\Host;
use BXC\Stats\Ingest;
use BXC\Stats\Installer;
use BXC\Stats\Leads;
use BXC\Stats\Migration;
use BXC\Stats\Query;
use BXC\Stats\ReportBuilder;
use BXC\Stats\Rollup;
use BXC\Stats\Schedules;
use BXC\Stats\Settings;
use BXC\Stats\Tracker;

global $wpdb;
$admin = get_user_by( 'login', 'admin' );
wp_set_current_user( $admin->ID );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient%bxc_rl_%'" );

// Respaldo de tablas y ajustes.
$tables = array( 'hits', 'sessions', 'daily', 'leads', 'deliveries' );
foreach ( $tables as $tb ) {
	$t = Installer::t( $tb );
	$wpdb->query( "DROP TABLE IF EXISTS {$t}_bak" );
	$wpdb->query( "CREATE TABLE {$t}_bak LIKE $t" );
	$wpdb->query( "INSERT INTO {$t}_bak SELECT * FROM $t" );
	$wpdb->query( "TRUNCATE TABLE $t" );
}
$opt_backup = array();
foreach ( array( 'bxc_stats_settings', 'bxc_stats_rolled', 'bxc_stats_migration', 'bxc_stats_remote' ) as $o ) {
	$opt_backup[ $o ] = get_option( $o, null );
}
delete_option( 'bxc_stats_rolled' );
Settings::update( array( 'tracking' => true, 'exclude_logged_in' => false, 'identity' => 'cookieless', 'leads' => true, 'exclude_ips' => "10.9.9.9\n192.168.50.0/24" ) );
$created = array();
$UA      = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';
$UA_M    = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';
$home    = home_url( '/' );
$sid     = static fn() => bin2hex( random_bytes( 16 ) );

try {
	section( '1. Clasificación' );
	t( 'Bot detectado', Classify::is_bot( 'Googlebot/2.1 (+http://www.google.com/bot.html)' ) );
	t( 'Navegador real no es bot', ! Classify::is_bot( $UA ) );
	t( 'Dispositivo móvil', 'mobile' === Classify::agent( $UA_M )['device'] && 'iOS' === Classify::agent( $UA_M )['os'] );
	t( 'Canal orgánico por referente', 'organic' === Classify::channel( array(), 'google.cl', '' ) );
	t( 'Canal pagado por gclid', 'paid' === Classify::channel( array(), '', 'gclid' ) );
	t( 'Canal email por utm_medium', 'email' === Classify::channel( array( 'utm_source' => 'newsletter', 'utm_medium' => 'email' ), '', '' ) );
	t( 'Canal social pagado', 'paid_social' === Classify::channel( array( 'utm_source' => 'facebook', 'utm_medium' => 'cpc' ), '', '' ) );
	t( 'Ruta sin parámetros', '/contacto/' === Classify::path( $home . 'contacto/?email=a@b.cl' ) );

	section( '2. Recolección y validación' );
	$base = static fn( string $s, string $url, array $extra = array() ) => array( 't' => 'pv', 'sid' => $s, 'pv' => substr( md5( uniqid( '', true ) ), 0, 16 ), 'url' => $url ) + $extra;
	t( 'Bot descartado', 'bot' === Tracker::accept( $base( $sid(), $home ), 'curl/8.0', '1.2.3.4' ) );
	t( 'Host ajeno descartado', 'invalid' === Tracker::accept( $base( $sid(), 'https://otro-sitio.example/' ), $UA, '1.2.3.4' ) );
	t( 'Sesión inválida descartada', 'invalid' === Tracker::accept( $base( 'zz', $home ), $UA, '1.2.3.4' ) );
	t( 'IP excluida', 'excluded' === Tracker::accept( $base( $sid(), $home ), $UA, '10.9.9.9' ) );
	t( 'IP excluida por CIDR', 'excluded' === Tracker::accept( $base( $sid(), $home ), $UA, '192.168.50.77' ) );
	$s1 = $sid();
	$p1 = $base( $s1, $home . 'servicios/', array( 'utm' => array( 'utm_source' => 'Google', 'utm_medium' => 'cpc', 'utm_campaign' => 'Verano' ), 'ref' => 'https://www.google.com/', 'title' => 'Servicios' ) );
	t( 'Página vista registrada', 'recorded' === Tracker::accept( $p1, $UA, '1.2.3.4' ) );
	t( 'Misma página vista (pv) deduplicada', 'duplicate' === Tracker::accept( $p1, $UA, '1.2.3.4' ) );
	t( 'Segunda página en la sesión', 'recorded' === Tracker::accept( $base( $s1, $home . 'contacto/' ), $UA, '1.2.3.4' ) );
	$row = Ingest::session_row( Ingest::session_hash( $s1 ) );
	t( 'Sesión con 2 páginas y atribución de la entrada', $row && 2 === (int) $row['pageviews'] && 'verano' === $row['utm_campaign'] && 'paid' === $row['channel'] && '/servicios/' === $row['entry_path'] && '/contacto/' === $row['exit_path'], wp_json_encode( $row ) );
	t( 'Sin IP ni UA guardados', ! str_contains( wp_json_encode( $row ), '1.2.3.4' ) && ! str_contains( wp_json_encode( $row ), 'Chrome/130' ) );
	t( 'Interacción registrada', 'recorded' === Tracker::accept( array( 't' => 'eng', 'sid' => $s1, 'pv' => $p1['pv'], 'url' => $p1['url'], 'ms' => 15000 ), $UA, '1.2.3.4' ) );
	t( 'Interacción no retrocede', 'duplicate' === Tracker::accept( array( 't' => 'eng', 'sid' => $s1, 'pv' => $p1['pv'], 'url' => $p1['url'], 'ms' => 9000 ), $UA, '1.2.3.4' ) );
	t( 'Evento automático aceptado', 'recorded' === Tracker::accept( array( 't' => 'ev', 'sid' => $s1, 'url' => $home . 'contacto/', 'ev' => array( 'k' => 'outbound_click', 'l' => 'wa.me/569', 'p' => array( 'host' => 'wa.me', 'email' => 'x@y.cl' ) ) ), $UA, '1.2.3.4' ) );
	$props = $wpdb->get_var( 'SELECT props FROM ' . Installer::t( 'hits' ) . " WHERE event_key = 'outbound_click' LIMIT 1" );
	t( 'Propiedades sensibles descartadas', str_contains( (string) $props, 'wa.me' ) && ! str_contains( (string) $props, 'x@y.cl' ), (string) $props );
	t( 'Evento no declarado ignorado', 'ignored' === Tracker::accept( array( 't' => 'ev', 'sid' => $s1, 'url' => $home, 'ev' => array( 'k' => 'inventado' ) ), $UA, '1.2.3.4' ) );
	// Sesión móvil orgánica, sin conversión (rebote).
	$s2 = $sid();
	Tracker::accept( $base( $s2, $home, array( 'ref' => 'https://www.bing.com/' ) ), $UA_M, '5.6.7.8' );

	section( '3. Eventos configurables (REST)' );
	$r = rest( 'POST', '/stats/events/items', array(), array( 'name' => 'Clic cotizar', 'key' => 'Cotizar Click', 'trigger' => 'click', 'selector' => '#cotizar', 'conversion' => true, 'value' => 15000, 'once' => 'session' ) );
	t( 'Evento creado', 201 === $r->get_status() || 200 === $r->get_status(), wp_json_encode( $r->get_data() ) );
	$ev = $r->get_data();
	$created[] = (int) ( $ev['id'] ?? 0 );
	t( 'Clave normalizada', 'cotizar_click' === ( $ev['key'] ?? '' ) );
	t( 'Clave reservada rechazada', 400 === rest( 'POST', '/stats/events/items', array(), array( 'name' => 'x', 'key' => 'pageview', 'trigger' => 'js' ) )->get_status() );
	t( 'Clave duplicada rechazada', 400 === rest( 'POST', '/stats/events/items', array(), array( 'name' => 'y', 'key' => 'cotizar_click', 'trigger' => 'js' ) )->get_status() );
	t( 'Selector obligatorio', 400 === rest( 'POST', '/stats/events/items', array(), array( 'name' => 'z', 'key' => 'zz_sel', 'trigger' => 'click' ) )->get_status() );
	t( 'Regex inválida rechazada', 400 === rest( 'POST', '/stats/events/items', array(), array( 'name' => 'r', 'key' => 'rx_bad', 'trigger' => 'pageview', 'match_type' => 'regex', 'match_value' => '([a-z' ) )->get_status() );
	t( 'Hook de alta frecuencia rechazado', 400 === rest( 'POST', '/stats/events/items', array(), array( 'name' => 'h', 'key' => 'hk_init', 'trigger' => 'server', 'hook' => 'init' ) )->get_status() );
	$srv = rest( 'POST', '/stats/events/items', array(), array( 'name' => 'Registro', 'key' => 'registro_usuario', 'trigger' => 'server', 'hook' => 'bxc_stats_test_hook_x', 'conversion' => true ) );
	t( 'Hook «bxc_*» bloqueado', 400 === $srv->get_status() );
	$srv = rest( 'POST', '/stats/events/items', array(), array( 'name' => 'Registro', 'key' => 'registro_usuario', 'trigger' => 'server', 'hook' => 'user_register', 'conversion' => true ) );
	$created[] = (int) ( $srv->get_data()['id'] ?? 0 );
	Events::reset();
	$cfg = Events::js_config();
	t( 'Configuración JS sin eventos de servidor', 1 === count( array_filter( $cfg, static fn( $e ) => 'cotizar_click' === $e['k'] ) ) && ! array_filter( $cfg, static fn( $e ) => 'registro_usuario' === $e['k'] ) );
	t( 'Conversión registrada', 'recorded' === Tracker::accept( array( 't' => 'ev', 'sid' => $s1, 'url' => $home . 'contacto/', 'ev' => array( 'k' => 'cotizar_click', 'l' => 'Cotizar ahora' ) ), $UA, '1.2.3.4' ) );
	t( 'Una vez por sesión (servidor)', 'duplicate' === Tracker::accept( array( 't' => 'ev', 'sid' => $s1, 'url' => $home . 'contacto/', 'ev' => array( 'k' => 'cotizar_click' ) ), $UA, '1.2.3.4' ) );
	$row = Ingest::session_row( Ingest::session_hash( $s1 ) );
	t( 'Sesión con conversión y valor', 1 === (int) $row['conversions'] && 15000.0 === (float) $row['value'], wp_json_encode( $row ) );
	$fired = 0;
	$lst   = static function () use ( &$fired ) {
		++$fired;
	};
	add_action( 'bxc_event_stats_conversion', $lst );
	$_SERVER['REMOTE_ADDR']     = '1.2.3.4';
	$_SERVER['HTTP_USER_AGENT'] = $UA;
	t( 'Evento de servidor atribuido por huella', Ingest::server_event( 'registro_usuario', array( 'label' => 'nuevo' ) ) );
	$last = $wpdb->get_row( 'SELECT * FROM ' . Installer::t( 'hits' ) . " WHERE event_key = 'registro_usuario'", ARRAY_A );
	t( 'Hit de servidor en la sesión del visitante', $last && $last['session'] === Ingest::session_hash( $s1 ) );
	t( 'Bus de eventos: stats.conversion emitido', 1 === $fired );
	remove_action( 'bxc_event_stats_conversion', $lst );

	section( '4. Leads' );
	$_POST['_bxc_stats'] = wp_json_encode( array( 'sid' => $s1 ) );
	$lid                 = \BXC\Stats\Integrations::submission( 'cf7', 'cf7:12', 'Contacto', \BXC\Stats\Integrations::normalize( array( 'your-name' => 'Ana Pérez', 'your-email' => 'ana@example.com', 'telefono' => '+56 9 1111 2222', 'tarjeta' => '4111 1111 1111 1111', '_wpcf7' => '12' ) ) );
	unset( $_POST['_bxc_stats'] );
	t( 'Lead guardado', $lid > 0 );
	$raw = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Installer::t( 'leads' ) . ' WHERE id = %d', $lid ), ARRAY_A );
	t( 'Datos personales cifrados en la base', $raw && ! str_contains( (string) $raw['data'], 'ana@example.com' ) && ! str_contains( (string) $raw['data'], 'Ana' ) );
	t( 'Atribución del lead (campaña de la sesión)', $raw && 'verano' === $raw['utm_campaign'] && 'paid' === $raw['channel'] );
	$l = Leads::get( $lid );
	t( 'Lead descifrado con mapeo de campos', 'Ana Pérez' === $l['name'] && 'ana@example.com' === $l['email'] && str_contains( $l['phone'], '1111' ) );
	t( 'Campo sensible nunca guardado', ! str_contains( wp_json_encode( $l ), '4111' ) );
	t( 'Búsqueda por correo exacto (hash)', 1 === Leads::query( array( 'search' => 'ANA@example.com' ), 10, 0 )[1] );
	$sub = username_exists( 'bxc_sub' ) ?: wp_create_user( 'bxc_sub', wp_generate_password(), 'sub@example.com' );
	wp_set_current_user( $sub );
	t( 'Sin permiso no se listan leads', in_array( rest( 'GET', '/stats/leads' )->get_status(), array( 401, 403 ), true ) );
	wp_set_current_user( $admin->ID );
	t( 'Leads por REST con permiso', 200 === rest( 'GET', '/stats/leads' )->get_status() );
	t( 'Cambio de estado', 'qualified' === ( rest( 'PUT', '/stats/leads/' . $lid, array( 'status' => 'qualified' ) )->get_data()['status'] ?? '' ) );

	section( '5. Consultas e informes' );
	$q  = Query::normalize( array( 'preset' => 'today' ) );
	$ov = Query::overview( $q );
	t( 'Sesiones de hoy = 2', 2 === $ov['current']['sessions'], wp_json_encode( $ov['current'] ) );
	t( 'Páginas vistas = 3', 3 === $ov['current']['pageviews'] );
	t( 'Conversiones (cotizar + registro + lead) = 3', 3 === $ov['current']['conversions'], (string) $ov['current']['conversions'] );
	t( 'Tasa de rebote 50 %', 50.0 === (float) $ov['current']['bounce_rate'] );
	t( 'Leads en el resumen', 1 === $ov['leads'] );
	$ch = Query::breakdown( $q, 'channel', 10 );
	t( 'Desglose por canal', 2 === $ch['total'] && in_array( 'paid', array_column( $ch['rows'], 'k' ), true ) && in_array( 'organic', array_column( $ch['rows'], 'k' ), true ) );
	$seg = Query::overview( Query::normalize( array( 'preset' => 'today', 'filters' => array( 'device' => 'mobile' ) ) ) );
	t( 'Segmento por dispositivo', 1 === $seg['current']['sessions'] );
	$seg = Query::overview( Query::normalize( array( 'preset' => 'today', 'filters' => array( 'path' => '/contacto/' ) ) ) );
	t( 'Segmento por página vista', 1 === $seg['current']['sessions'] );
	$seg = Query::overview( Query::normalize( array( 'preset' => 'today', 'filters' => array( 'event' => 'cotizar_click' ) ) ) );
	t( 'Segmento por evento', 1 === $seg['current']['sessions'] );
	$pg = Query::breakdown( $q, 'page', 10 );
	t( 'Páginas con título', 'Servicios' === ( array_column( $pg['rows'], 'title', 'k' )['/servicios/'] ?? '' ) );
	$ts = Query::timeseries( Query::normalize( array( 'preset' => 'last_7' ) ) );
	t( 'Serie con 7 días rellenados', 7 === count( $ts['points'] ) && 2 === end( $ts['points'] )['sessions'] );
	$ex = Query::explore( $q, '', 50, 0 );
	t( 'Explorador de registros', $ex[1] >= 6 && 'pageview' === end( $ex[0] )['type'] );
	$secs = ReportBuilder::build( $q, array_keys( ReportBuilder::SECTIONS ) );
	t( 'Informe con todas las secciones disponibles', count( $secs ) >= 17, (string) count( $secs ) );
	$html = ReportBuilder::html( $secs, array( 'title' => 'Prueba <script>', 'period' => $q['period'] ) );
	t( 'HTML del informe escapado', str_contains( $html, 'Prueba &lt;script&gt;' ) && ! str_contains( $html, '<script>' ) );
	$csv = Export::csv( ReportBuilder::sheets( $secs ) );
	t( 'CSV con BOM y secciones', str_starts_with( $csv, "\xEF\xBB\xBF" ) && str_contains( $csv, 'Canales de adquisición' ) );
	t( 'CSV protegido contra fórmulas', "'=1+1" === Export::safe( '=1+1' ) && '-5' === Export::safe( '-5' ) );
	if ( Export::xlsx_available() ) {
		$x = Export::xlsx( ReportBuilder::sheets( $secs ) );
		t( 'XLSX válido (zip)', is_string( $x ) && str_starts_with( $x, 'PK' ) );
	}
	if ( Host::core() ) {
		$rs = apply_filters( 'bxc_reports_sources', array() );
		t( 'Fuentes registradas para REPORTS', isset( $rs['stats.traffic'], $rs['stats.campaigns'], $rs['stats.events'] ) );
	}
	if ( Host::module_active( 'reports' ) ) {
		$res = \BXC\Stats\ReportsSource::traffic( array( 'from' => $q['period']['from'], 'to' => $q['period']['to'], 'compare' => false, 'client_id' => 0, 'user_id' => $admin->ID ) );
		t( 'Fuente REPORTS devuelve KPIs reales', 'real' === $res['status'] && 2 === $res['kpis'][0]['value'] );
	}

	section( '6. Embudos' );
	$fid       = Funnels::type()->create( array( 'name' => 'Servicios → Contacto → Cotizar', 'steps' => array( array( 'type' => 'pageview', 'match' => 'starts', 'value' => '/servicios' ), array( 'type' => 'pageview', 'match' => 'equals', 'value' => '/contacto/' ), array( 'type' => 'event', 'value' => 'cotizar_click' ) ) ) );
	$created[] = (int) $fid;
	t( 'Embudo creado', is_int( $fid ) && $fid > 0 );
	t( 'Embudo de 1 paso rechazado', is_wp_error( Funnels::type()->create( array( 'name' => 'x', 'steps' => array( array( 'type' => 'pageview', 'value' => '/' ) ) ) ) ) );
	$res = Funnels::compute( Funnels::type()->get( $fid ), $q );
	t( 'Embudo: 1 → 1 → 1 (100 %)', array( 1, 1, 1 ) === array_column( $res['steps'], 'sessions' ) && 100.0 === (float) $res['conversion'], wp_json_encode( $res ) );

	section( '7. Consolidación y retención' );
	update_option( 'bxc_stats_rolled', '0000-00-00', false );
	$yesterday = wp_date( 'Y-m-d', time() - DAY_IN_SECONDS );
	$wpdb->query( $wpdb->prepare( 'UPDATE ' . Installer::t( 'sessions' ) . ' SET day = %s', $yesterday ) );
	$wpdb->query( $wpdb->prepare( 'UPDATE ' . Installer::t( 'hits' ) . ' SET day = %s', $yesterday ) );
	Rollup::run();
	t( 'Consolidado hasta ayer', $yesterday === Query::rolled_until() );
	$tot = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Installer::t( 'daily' ) . " WHERE day = %s AND dim = 'total'", $yesterday ), ARRAY_A );
	t( 'Agregado total coherente', $tot && 2 === (int) $tot['sessions'] && 3 === (int) $tot['pageviews'] && 3 === (int) $tot['conversions'], wp_json_encode( $tot ) );
	Rollup::roll_day( $yesterday );
	t( 'Consolidación idempotente', 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Installer::t( 'daily' ) . " WHERE day = %s AND dim = 'total'", $yesterday ) ) );
	$rawq = Query::normalize( array( 'preset' => 'yesterday' ) );
	$ra   = Query::overview( $rawq )['current'];
	Settings::update( array( 'raw_retention_days' => 30 ) );
	// Período anterior a la retención → modo agregado; mismas cifras.
	$old = Query::normalize( array( 'preset' => 'custom', 'from' => wp_date( 'Y-m-d', time() - 60 * DAY_IN_SECONDS ), 'to' => $yesterday ) );
	$da  = Query::overview( $old );
	t( 'Modo agregado para períodos antiguos', 'daily' === $da['mode'] );
	t( 'Agregados = detalle', $da['current']['sessions'] === $ra['sessions'] && $da['current']['pageviews'] === $ra['pageviews'] && $da['current']['conversions'] === $ra['conversions'] );
	t( 'Desglose desde agregados', 2 === Query::breakdown( $old, 'channel', 10 )['total'] );
	Settings::update( array( 'raw_retention_days' => 395 ) );

	section( '8. Envíos programados' );
	$sc        = Schedules::type()->create( array( 'name' => 'Semanal cliente', 'frequency' => 'weekly', 'weekday' => 1, 'hour' => 8, 'recipients' => "uno@example.com, dos@example.com\nmalo@", 'sections' => array( 'overview', 'channels', 'campaigns' ), 'formats' => array( 'csv', 'xlsx' ), 'skip_empty' => false, 'preset' => 'last_7' ) );
	$created[] = (int) $sc;
	t( 'Envío creado', is_int( $sc ) && $sc > 0, is_wp_error( $sc ) ? $sc->get_error_message() : '' );
	$rec = Schedules::type()->get( $sc );
	t( 'Destinatarios saneados (inválidos fuera)', 'uno@example.com, dos@example.com' === $rec['recipients'] );
	t( 'Sin destinatarios rechazado', is_wp_error( Schedules::type()->create( array( 'name' => 'x', 'recipients' => 'nadie' ) ) ) );
	$next = (int) get_post_meta( $sc, '_bxc_stats_next', true );
	$dt   = ( new DateTimeImmutable( '@' . $next ) )->setTimezone( wp_timezone() );
	t( 'Próxima ejecución: lunes 08:00 futuro', $next > time() && '1' === $dt->format( 'N' ) && '08:00' === $dt->format( 'H:i' ) );
	$mo = Schedules::next_run( array( 'frequency' => 'monthly', 'monthday' => 5, 'hour' => 9 ) );
	t( 'Mensual: día 5 a las 09:00', '05 09' === ( new DateTimeImmutable( '@' . $mo ) )->setTimezone( wp_timezone() )->format( 'd H' ) );
	$mails = array();
	$cap   = static function ( $ret, $atts ) use ( &$mails ) {
		$mails[] = $atts;
		return true;
	};
	add_filter( 'pre_wp_mail', $cap, 10, 2 );
	$res = Schedules::send( $sc, 'manual' );
	remove_filter( 'pre_wp_mail', $cap, 10 );
	t( 'Envío correcto', 'sent' === $res['status'], wp_json_encode( $res ) );
	t( 'Un correo por destinatario', 2 === count( $mails ) && 'uno@example.com' === $mails[0]['to'] );
	t( 'Correo HTML con adjuntos', $mails && str_contains( $mails[0]['message'], 'Canales de adquisición' ) && count( (array) $mails[0]['attachments'] ) >= 1 );
	t( 'Adjuntos temporales eliminados', $mails && ! file_exists( (string) ( $mails[0]['attachments'][0] ?? '' ) ) );
	t( 'Entrega registrada', 1 === Schedules::deliveries( $sc, 10, 0 )[1] );
	update_post_meta( $sc, '_bxc_stats_next', time() - 10 );
	t( 'Despachador encola y reprograma', Schedules::dispatch() >= 1 && (int) get_post_meta( $sc, '_bxc_stats_next', true ) > time() );
	t( 'Correo de prueba inválido rechazado (no envía a los destinatarios)', 400 === rest( 'POST', '/stats/schedules/items/' . $sc . '/send', array(), array( 'test_email' => 'no-es-correo' ) )->get_status() );

	section( '9. Migración desde 1.x' );
	$legacy = Migration::legacy_table();
	$had    = Migration::exists();
	if ( ! $had ) {
		$wpdb->query( "CREATE TABLE $legacy (id mediumint(9) NOT NULL AUTO_INCREMENT, ip varchar(20) NOT NULL, session_id text NOT NULL, post_id int(10) NOT NULL, form_id int(10) NOT NULL, user_id int(10) NOT NULL, interaction int(5), http_referer varchar(100), redirect_url text, query_string text, utm_campaign varchar(100), utm_source varchar(100), utm_medium varchar(100), utm_content varchar(100), utm_term varchar(100), utm_origin varchar(100), gclid varchar(100), name varchar(100), email varchar(100), phone varchar(100), url text, data text, time datetime DEFAULT '0000-00-00 00:00:00' NOT NULL, UNIQUE KEY id (id))" );
		$d = wp_date( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ) . ' 10:00:00';
		foreach ( array( array( 1, '/a/' ), array( 1, '/b/' ), array( 99, '/b/' ) ) as [ $in, $u ] ) {
			$wpdb->insert( $legacy, array( 'ip' => '9.9.9.9', 'session_id' => 'legacysess1', 'post_id' => 0, 'form_id' => 7, 'user_id' => 0, 'interaction' => $in, 'http_referer' => 'https://www.facebook.com/', 'utm_campaign' => 'viejo', 'utm_source' => 'fb', 'utm_medium' => 'social', 'gclid' => '', 'name' => 99 === $in ? 'Luis' : '', 'email' => 99 === $in ? 'luis@example.com' : '', 'phone' => '', 'url' => $u, 'time' => $d ) );
		}
		delete_option( Migration::OPTION );
		t( 'Importación iniciada', ! is_wp_error( Migration::start( true ) ) );
		Migration::run();
		$st = Migration::status();
		t( 'Importación completa', 'done' === $st['status'] && 3 === (int) $st['imported'] && 1 === (int) $st['leads'], wp_json_encode( $st ) );
		$ls = Ingest::session_row( Ingest::h( 'legacy', 'legacysess1' ) );
		t( 'Sesión importada (2 páginas + 1 conversión, canal social)', $ls && 2 === (int) $ls['pageviews'] && 1 === (int) $ls['conversions'] && 'social' === $ls['channel'], wp_json_encode( $ls ) );
		t( 'Lead importado y cifrado', 1 === Leads::query( array( 'search' => 'luis@example.com' ), 5, 0 )[1] );
		$wpdb->query( "DROP TABLE $legacy" );
	} else {
		echo "  (tabla de 1.x existente: se omite la prueba de importación para no alterarla)\n";
	}

	section( '10. Permisos REST' );
	wp_set_current_user( $sub );
	t( 'Suscriptor sin acceso al resumen', in_array( rest( 'GET', '/stats/overview' )->get_status(), array( 401, 403 ), true ) );
	t( 'Suscriptor sin acceso a ajustes', in_array( rest( 'GET', '/stats/settings' )->get_status(), array( 401, 403 ), true ) );
	wp_set_current_user( $admin->ID );
	t( 'Resumen REST', 200 === rest( 'GET', '/stats/overview', array( 'preset' => 'last_7' ) )->get_status() );
	t( 'Desglose REST paginado', isset( rest( 'GET', '/stats/breakdown', array( 'dim' => 'channel', 'preset' => 'last_7' ) )->get_data()['total_pages'] ) );
	t( 'Exportación CSV REST', 200 === rest( 'GET', '/stats/export', array( 'preset' => 'last_7', 'format' => 'csv' ) )->get_status() );
	$set = rest( 'PUT', '/stats/settings', array(), array( 'identity' => 'malicioso', 'session_timeout' => 99999, 'exclude_paths' => "/privado\n<script>" ) )->get_data();
	t( 'Ajustes saneados', 'cookieless' === $set['identity'] && 240 === $set['session_timeout'] && ! str_contains( $set['exclude_paths'], '<script>' ) );

	section( '11. Modo de funcionamiento (' . ( Host::core() ? 'suite, con BXC Agency Core' : 'independiente, sin Core' ) . ')' );
	t( 'Modo registrado coincide con el detectado', get_option( 'bxc_stats_mode' ) === ( Host::core() ? 'core' : 'standalone' ) );
	$meta = rest( 'GET', '/stats/meta' )->get_data();
	t( 'meta.core refleja el modo', Host::core() === $meta['core'] );
	t( 'Sin Core no se ofrecen PDF ni REPORTS', Host::core() || ( false === $meta['pdf'] && ! isset( $meta['campaigns'] ) && array() === $meta['reports'] ) );
	t( 'URL del panel', Host::core() ? str_contains( Host::url( 'stats' ), '/stats' ) : str_contains( Host::url( 'stats' ), 'admin.php?page=bxc-stats' ) );
	$enc = \BXC\Stats\Lib\Crypto::encrypt( 'secreto-ñ' );
	t( 'Cifrado propio: ida y vuelta', 'secreto-ñ' === \BXC\Stats\Lib\Crypto::decrypt( $enc ) );
	if ( class_exists( '\BXC\Core\Security\Crypto' ) ) {
		t( 'Cifrado compatible con el Core (en ambos sentidos)', 'x1' === \BXC\Core\Security\Crypto::decrypt( \BXC\Stats\Lib\Crypto::encrypt( 'x1' ) ) && 'x2' === \BXC\Stats\Lib\Crypto::decrypt( \BXC\Core\Security\Crypto::encrypt( 'x2' ) ) );
	}
	$raw = \BXC\Stats\Lib\Http::raw( 'a;b', 'text/csv', 'x.csv' );
	t( 'Respuesta binaria con cabeceras', '1' === $raw->get_headers()['X-BXC-Raw'] && str_contains( $raw->get_headers()['Content-Disposition'], 'x.csv' ) );
	// Almacén de registros del modo independiente (se prueba siempre, con un CPT temporal).
	$store = new \BXC\Stats\Lib\RecordStore( array( 'module' => 'stats', 'post_type' => 'bxc_stats_ztest', 'label' => 'Prueba', 'fields' => array( 'name' => array( 'type' => 'string', 'required' => true ), 'n' => array( 'type' => 'int', 'min' => 0, 'max' => 5 ), 'tags' => array( 'type' => 'tags' ) ), 'search_fields' => array( 'name' ) ) );
	$store->register_post_type();
	t( 'RecordStore: campo obligatorio', is_wp_error( $store->create( array( 'name' => '' ) ) ) );
	$rid       = $store->create( array( 'name' => 'Uno <b>', 'n' => 99, 'tags' => 'a, b, a' ) );
	$created[] = is_int( $rid ) ? $rid : 0;
	$rec       = is_int( $rid ) ? $store->get( $rid ) : null;
	t( 'RecordStore: crea y sanea', $rec && 'Uno' === trim( $rec['name'] ) && 5 === $rec['n'] && array( 'a', 'b' ) === $rec['tags'] && 'active' === $rec['status'], wp_json_encode( $rec ) );
	$store->update( (int) $rid, array( 'status' => 'archived' ) );
	[ $items ] = $store->query( array(), 10, 0 );
	t( 'RecordStore: archivados fuera del listado', ! in_array( (int) $rid, array_column( $items, 'id' ), true ) );
	t( 'RecordStore: estado no válido', is_wp_error( $store->update( (int) $rid, array( 'status' => 'xx' ) ) ) );
	t( 'RecordStore: elimina', true === $store->delete( (int) $rid ) && null === $store->get( (int) $rid ) );
	if ( ! Host::core() ) {
		t( 'Capacidades concedidas a administradores', user_can( $admin, 'bxc_stats_view' ) && user_can( $admin, 'bxc_stats_leads' ) );
		$fired = 0;
		$cb    = static function () use ( &$fired ) {
			$fired++;
		};
		add_action( 'bxc_event_stats_ztest', $cb );
		Host::emit( 'stats.ztest', array( 'a' => 1 ) );
		remove_action( 'bxc_event_stats_ztest', $cb );
		t( 'Eventos: mismos hooks bxc_event_* sin el Core', 1 === $fired );
		Host::audit( 'stats', 'ztest', 'Prueba de auditoría' );
		[ $act ] = \BXC\Stats\Activity::query( 'audit', 5, 0 );
		t( 'Registro de actividad', ! empty( $act ) && 'Prueba de auditoría' === $act[0]['message'] );
		t( 'Ruta REST de actividad', 200 === rest( 'GET', '/stats/activity' )->get_status() );
		t( 'Rutas que espera el panel (avisos, preferencias)', 200 === rest( 'GET', '/notifications', array( 'per_page' => 1 ) )->get_status() && 200 === rest( 'PUT', '/me/preferences', array(), array( 'theme' => 'dark' ) )->get_status() );
		delete_user_meta( $admin->ID, 'bxc_theme' );
		delete_transient( 'bxc_stats_cron_ok' );
		\BXC\Stats\Jobs::ensure_cron();
		t( 'Tareas recurrentes en WP-Cron', false !== wp_next_scheduled( \BXC\Stats\Jobs::HOOK, array( array( 'job' => 'stats.dispatch', 'args' => array() ) ) ) );
		t( 'Panel dentro del escritorio (admin.php?page=bxc-stats)', str_contains( Host::url( 'stats/settings' ), 'wp-admin/admin.php?page=bxc-stats&r=stats/settings' ) && str_ends_with( Host::url( 'stats' ), 'admin.php?page=bxc-stats' ) );
		t( 'Sin reglas de reescritura propias', ! array_filter( array_keys( (array) get_option( 'rewrite_rules' ) ), static fn( $k ) => str_contains( (string) $k, 'bxc\-stats' ) ) );
		$css = \BXC\Stats\App::css();
		$out = array();
		preg_match_all( '/(?:^|})\s*([^@{}][^{}]*)\{/', preg_replace( '/@(media|supports)[^{]*\{/', '}', $css ), $out );
		$sel = (string) preg_replace( '/\([^()]*\)/', '()', implode( ',', $out[1] ) ); // Sin las comas internas de :is(…).
		$bad = array_filter( array_map( 'trim', explode( ',', $sel ) ), static fn( $s ) => '' !== $s && ! str_starts_with( $s, '#bxc-stats-root' ) && ! preg_match( '/^(from|to|\d+%)$/', $s ) );
		t( 'Estilos del panel aislados en #bxc-stats-root', strlen( $css ) > 5000 && ! $bad, implode( ' | ', array_slice( $bad, 0, 5 ) ) );
		t( 'Sin estilos globales sobre body/html', ! preg_match( '/(^|[},])\s*(html|body|:root)\b/', $css ) );
		wp_set_current_user( $sub );
		t( 'Suscriptor sin acceso a la actividad', in_array( rest( 'GET', '/stats/activity' )->get_status(), array( 401, 403 ), true ) );
		wp_set_current_user( $admin->ID );
	}

	section( '11b. Conexión remota con DATA-VIEWER (2.2.0)' );
	add_filter( 'bxc_stats_remote_allow_http', '__return_true' );
	delete_option( 'bxc_stats_remote' );
	$st0 = rest( 'GET', '/stats/remote' )->get_data();
	t( 'Estado inicial: sin clave ni conexión', false === $st0['enabled'] && false === $st0['has_key'] && 0 === strpos( $st0['uid'], 'st-' ) );
	$kr  = rest( 'POST', '/stats/remote/key' )->get_data();
	t( 'Clave generada con formato bxcst_<kid>_<secreto> y conexión activa', (bool) preg_match( '/^bxcst_([0-9a-f]{8})_([A-Za-z0-9\-_]{43})$/', $kr['key'], $km ) && true === $kr['enabled'] );
	$rawopt = get_option( 'bxc_stats_remote' );
	t( 'El secreto se guarda cifrado', 0 === strpos( $rawopt['secret'], 'bxc1:' ) && false === strpos( wp_json_encode( $rawopt ), $km[2] ) );
	t( 'El estado nunca devuelve el secreto', false === strpos( wp_json_encode( rest( 'GET', '/stats/remote' )->get_data() ), $km[2] ) );
	$call = static function ( array $q, array $over = array() ) use ( $km, $kr ) {
		$ts    = (string) ( $over['ts'] ?? time() );
		$nonce = $over['nonce'] ?? bin2hex( random_bytes( 16 ) );
		$sig   = hash_hmac( 'sha256', \BXC\Stats\Remote::string_to_sign( 'GET', \BXC\Stats\Remote::ROUTE, \BXC\Stats\Remote::canonical_query( $q ), $ts, $nonce, '' ), $over['secret'] ?? $km[2] );
		$r     = new WP_REST_Request( 'GET', \BXC\Stats\Remote::ROUTE );
		$r->set_query_params( $q );
		foreach ( array( 'x_bxc_site' => $over['site'] ?? $kr['uid'], 'x_bxc_key' => $km[1], 'x_bxc_timestamp' => $ts, 'x_bxc_nonce' => $nonce, 'x_bxc_signature' => $sig ) as $h => $v ) {
			$r->set_header( $h, $v );
		}
		wp_set_current_user( 0 );
		$res = rest_do_request( $r );
		$body = $res->get_data();
		$ok   = is_array( $body ) && isset( $body['payload'] ) && hash_equals( hash_hmac( 'sha256', $nonce . "\n" . $body['timestamp'] . "\n" . $body['payload'], $km[2] ), $body['signature'] );
		return array( $res->get_status(), $ok ? json_decode( $body['payload'], true ) : $body, $ok, $nonce );
	};
	[ $code, $p, $okp ] = $call( array( 'op' => 'ping' ) );
	t( 'ping firmado (respuesta con firma válida)', 200 === $code && $okp && 200 === $p['status'] && BXC_STATS_VERSION === $p['data']['version'], wp_json_encode( $p ) );
	wp_set_current_user( $admin->ID );
	$lov = rest( 'GET', '/stats/overview', array( 'preset' => 'last_30', 'compare' => 'none' ) )->get_data();
	[ $code, $p, $okp ] = $call( array( 'op' => 'overview', 'preset' => 'last_30', 'compare' => 'none' ) );
	t( 'overview remoto: mismos datos que la API local', $okp && 200 === $p['status'] && isset( $p['data']['current']['sessions'] ) && $p['data']['current']['sessions'] === $lov['current']['sessions'], wp_json_encode( $p['data']['current'] ?? $p ) );
	[ , $p ] = $call( array( 'op' => 'breakdown', 'dim' => 'channel', 'preset' => 'last_30' ) );
	t( 'breakdown remoto', 200 === $p['status'] && ! empty( $p['data']['items'] ) );
	[ , $p ] = $call( array( 'op' => 'events/items' ) );
	t( 'Lista de eventos configurados remota', 200 === $p['status'] && isset( $p['data']['items'] ), wp_json_encode( $p ) );
	[ , $p ] = $call( array( 'op' => 'export', 'dataset' => 'report', 'format' => 'csv', 'preset' => 'last_30' ) );
	t( 'Exportación remota (binario en base64 con tipo y nombre)', 200 === $p['status'] && isset( $p['raw']['b64'] ) && false !== strpos( (string) $p['raw']['mime'], 'csv' ) && '' !== $p['raw']['filename'] && strlen( base64_decode( $p['raw']['b64'] ) ) > 20, wp_json_encode( array_diff_key( $p['raw'] ?? $p, array( 'b64' => 1 ) ) ) );
	[ , $p ] = $call( array( 'op' => 'settings' ) );
	t( 'Operación fuera de la lista blanca (ajustes) → 404', 404 === $p['status'] );
	[ , $p ] = $call( array( 'op' => 'leads' ) );
	t( 'Leads no compartidos → 403', 403 === $p['status'] && 'bxc_stats_leads_private' === $p['error']['code'] );
	wp_set_current_user( $admin->ID );
	rest( 'PUT', '/stats/remote', array(), array( 'leads' => true ) );
	[ , $p ] = $call( array( 'op' => 'leads' ) );
	t( 'Leads compartidos → lista', 200 === $p['status'] && isset( $p['data']['items'] ), wp_json_encode( $p ) );
	[ $code ] = $call( array( 'op' => 'ping' ), array( 'secret' => str_repeat( 'x', 43 ) ) );
	t( 'Firma incorrecta → 401', 401 === $code );
	[ $code ] = $call( array( 'op' => 'ping' ), array( 'ts' => time() - 900 ) );
	t( 'Marca de tiempo fuera de ventana → 401', 401 === $code );
	[ $code ] = $call( array( 'op' => 'ping' ), array( 'site' => 'st-otro' ) );
	t( 'UID de sitio incorrecto → 401', 401 === $code );
	[ $code, , , $n1 ] = $call( array( 'op' => 'ping' ) );
	[ $code2 ] = $call( array( 'op' => 'ping' ), array( 'nonce' => $n1 ) );
	t( 'Nonce reutilizado (replay) → 401', 200 === $code && 401 === $code2 );
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient%bxc_stats_rfail_%'" );
	wp_set_current_user( $admin->ID );
	rest( 'PUT', '/stats/remote', array(), array( 'allowed_ips' => '203.0.113.9' ) );
	[ $code ] = $call( array( 'op' => 'ping' ) );
	t( 'IP no autorizada → 403', 403 === $code );
	wp_set_current_user( $admin->ID );
	rest( 'PUT', '/stats/remote', array(), array( 'allowed_ips' => '' ) );
	$old = $km;
	$kr2 = rest( 'POST', '/stats/remote/key' )->get_data();
	[ $code ] = $call( array( 'op' => 'ping' ) );
	t( 'Clave rotada: la anterior deja de funcionar', 401 === $code && $kr2['key'] !== $kr['key'] );
	wp_set_current_user( $admin->ID );
	rest( 'DELETE', '/stats/remote/key' );
	t( 'Revocar desactiva la conexión', false === \BXC\Stats\Remote::status()['enabled'] && false === \BXC\Stats\Remote::status()['has_key'] );
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient%bxc_stats_rfail_%' OR option_name LIKE '_transient%bxc_stats_rrl_%'" );
	remove_filter( 'bxc_stats_remote_allow_http', '__return_true' );
	wp_set_current_user( $admin->ID );

	section( '12. Limpieza' );
	$wpdb->query( $wpdb->prepare( 'UPDATE ' . Installer::t( 'hits' ) . ' SET day = %s', wp_date( 'Y-m-d', time() - 500 * DAY_IN_SECONDS ) ) );
	$wpdb->query( $wpdb->prepare( 'UPDATE ' . Installer::t( 'sessions' ) . ' SET day = %s', wp_date( 'Y-m-d', time() - 500 * DAY_IN_SECONDS ) ) );
	// La importación (sección 9) reinicia la marca de consolidación: sin consolidar, la limpieza no borra detalle.
	delete_option( 'bxc_stats_rolled' );
	$out = Rollup::cleanup();
	t( 'Detalle sin consolidar se conserva', 0 === $out['hits'] && 0 === $out['sessions'], wp_json_encode( $out ) );
	update_option( 'bxc_stats_rolled', wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ), false );
	$out = Rollup::cleanup();
	t( 'Detalle antiguo eliminado tras consolidar', $out['hits'] > 0 && $out['sessions'] > 0, wp_json_encode( $out ) );
} catch ( \Throwable $e ) {
	t( 'Excepción no controlada', false, $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() );
} finally {
	foreach ( array_filter( $created ) as $pid ) {
		wp_delete_post( $pid, true );
	}
	foreach ( $tables as $tb ) {
		$t = Installer::t( $tb );
		$wpdb->query( "TRUNCATE TABLE $t" );
		$wpdb->query( "INSERT INTO $t SELECT * FROM {$t}_bak" );
		$wpdb->query( "DROP TABLE {$t}_bak" );
	}
	foreach ( $opt_backup as $o => $v ) {
		null === $v ? delete_option( $o ) : update_option( $o, $v, false );
	}
	Tracker::flush_config();
	Query::bust();
	$tot = $GLOBALS['bxc_t'];
	printf( "\nResultado: %d correctas, %d fallidas\n", $tot['pass'], $tot['fail'] );
}
