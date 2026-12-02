<?php
/** Pruebas funcionales REPORTS. Ejecutar: wp eval-file tests/integration.php (siembra y borra sus propios datos). */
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
// Pruebas de BXC REPORTS. Siembra sus propios datos (cliente, piezas, monitor y sitios simulados de DATA-VIEWER) y los borra al final.
use BXC\Reports\Builder;
use BXC\Reports\Installer;
use BXC\Reports\Module;
use BXC\Reports\Period;
use BXC\Reports\Sections;
use BXC\Reports\Sources;
use BXC\Reports\Templates;
use BXC\Reports\Versions;

$on    = static fn( string $m ) => bxc_core()->modules()->is_active( $m );
$T     = Module::type();
$S     = bxc_core_service( 'reports.service' );
$clean = array( 'reports' => array(), 'posts' => array(), 'clients' => array() );
$today = wp_date( 'Y-m-d' );
$day   = static fn( int $n ) => gmdate( 'Y-m-d', strtotime( $today . ' 12:00:00 UTC' ) - $n * DAY_IN_SECONDS );
$mkpng = static function ( int $w, int $h ): string {
	$im = imagecreatetruecolor( $w, $h );
	imagefilledrectangle( $im, 0, 0, $w, $h, imagecolorallocate( $im, 200, 40, 90 ) );
	ob_start();
	imagepng( $im );
	imagedestroy( $im );
	return (string) ob_get_clean();
};
$mkuser = static function ( string $login, array $caps ) {
	$id = username_exists( $login ) ?: wp_create_user( $login, wp_generate_password(), $login . '@example.com' );
	$u  = new WP_User( $id );
	$u->set_role( 'subscriber' );
	foreach ( $caps as $c ) {
		$u->add_cap( $c );
	}
	return (int) $id;
};
$as   = static function ( int $uid ) {
	wp_set_current_user( 0 );
	wp_set_current_user( $uid );
};
$gen  = static function ( int $id, string $mode = 'inline' ) use ( $S, $wpdb ) {
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient%bxc_rl_%'" );
	wp_cache_flush();
	return $S->generate( $id, $mode );
};
register_shutdown_function(
	static function () use ( &$clean, $T, $wpdb ) {
		wp_set_current_user( 1 );
		foreach ( $clean['reports'] as $id ) {
			if ( $T->get( $id ) ) {
				$T->delete( $id, array( 'force' => true ) );
			}
		}
		foreach ( $clean['posts'] as $id ) {
			wp_delete_post( $id, true );
		}
		foreach ( $clean['clients'] as $id ) {
			bxc_core_service( 'clients' )->delete( $id );
		}
		delete_option( Templates::OPTION . '_testbak' );
	}
);
$tpl_backup = get_option( Templates::OPTION, array() );

section( '1. Instalación y registro' );
t( 'Módulo registrado y activo', $on( 'reports' ) );
t( 'Tabla de versiones creada', Installer::t() === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Installer::t() ) ) );
t( 'Versión de esquema registrada', Installer::DB_VERSION === (int) get_option( 'bxc_reports_db_version' ) );
t( 'Versión del módulo registrada', BXC_REPORTS_VERSION === get_option( 'bxc_reports_version' ) );
t( 'Administrador con los 4 permisos', current_user_can( 'bxc_reports_view' ) && current_user_can( 'bxc_reports_edit' ) && current_user_can( 'bxc_reports_delete' ) && current_user_can( 'bxc_reports_publish' ) );
t( 'Requiere Core ≥ 1.5.0', version_compare( BXC_CORE_VERSION, BXC_REPORTS_REQUIRES_CORE, '>=' ) && '1.5.0' === BXC_REPORTS_REQUIRES_CORE );
t( 'Motor PDF disponible (dompdf incluido)', \BXC\Reports\Pdf::available() );
t( 'Dompdf con espacio de nombres propio (sin conflicto con otros plugins)', ! class_exists( 'Dompdf\\Dompdf', false ) );
Sources::reset();
$cat  = Sources::catalog();
$keys = array_column( $cat, 'key' );
$nsrc = 8 + ( $on( 'stats' ) ? 5 : 0 );
t( 'Catálogo: ' . $nsrc . ' fuentes (EMMS, QR, URL, TIMEUP, DATA-VIEWER' . ( $on( 'stats' ) ? ', STATS' : '' ) . ')', $nsrc === count( $cat ) && ( $on( 'stats' ) ? 6 : 5 ) === count( array_unique( array_column( $cat, 'module' ) ) ), implode( ',', $keys ) );
t( 'Sin fuentes de módulos retirados (campañas, tareas, actividad de DATA-LINK)', ! array_filter( $keys, static fn( $k ) => (bool) preg_match( '/^(campaigns|tasks)\.|^dataviewer\.activity$/', $k ) ) );
t( 'Fuentes sin funciones expuestas al catálogo', ! array_filter( $cat, static fn( $c ) => isset( $c['fetch'] ) ) );
$r = rest( 'GET', '/reports/meta' );
t( 'Metadatos REST: tipos, diseños, períodos y fuentes', 200 === $r->get_status() && 10 === count( $r->get_data()['types'] ) && 5 === count( $r->get_data()['designs'] ) && 8 === count( $r->get_data()['presets'] ) && $nsrc === count( $r->get_data()['sources'] ) );

section( '2. Datos de prueba' );
$cid = bxc_core_service( 'clients' )->create( array( 'trade_name' => "Cliente Informe $run" ) );
$cid = is_array( $cid ) ? (int) $cid['id'] : (int) $cid;
$clean['clients'][] = $cid;
t( 'Cliente creado', $cid > 0 );
$u  = rest( 'POST', '/url/items', array(), array( 'name' => "URL <b>negrita</b> $run", 'original_url' => 'https://example.com/landing', 'client_id' => $cid, 'utm' => array( 'utm_source' => 'Google', 'utm_medium' => 'cpc', 'utm_campaign' => 'Verano' ) ) )->get_data();
$q  = rest( 'POST', '/qr/items', array(), array( 'name' => "QR $run", 'content_type' => 'url', 'destination' => 'https://example.com/qr', 'client_id' => $cid ) )->get_data();
$e  = rest( 'POST', '/emms/items', array(), array( 'name' => "Mail $run", 'subject' => 'Ofertas', 'general_url' => 'https://example.com/m', 'client_id' => $cid, 'send_date' => $day( 5 ) ) )->get_data();
$clean['posts'] = array_merge( $clean['posts'], array( (int) $u['id'], (int) $q['id'], (int) $e['id'] ) );
\BXC\Emms\Module::type()->update( (int) $e['id'], array( 'status' => 'sent' ) );
t( 'URL, QR y emailing del cliente', $u['id'] && $q['id'] && $e['id'] );
// Monitor con 30 días de agregados: 96 inspecciones/día, 1 caída/día los primeros 10 días.
$mon = \BXC\Timeup\Module::type()->create( array( 'name' => "Monitor $run", 'url' => 'https://example.com', 'client_id' => $cid, 'frequency' => '15m' ) );
$clean['posts'][] = $mon;
for ( $i = 0; $i < 30; $i++ ) {
	$down = $i < 10 ? 1 : 0;
	$wpdb->replace( $wpdb->prefix . 'bxc_timeup_daily', array( 'monitor_id' => $mon, 'day' => $day( $i ), 'checks' => 96, 'up' => 96 - $down, 'degraded' => 0, 'down' => $down, 'sum_ms' => 96 * 200, 'timed' => 96, 'min_ms' => 150, 'max_ms' => 300 ) );
}
$wpdb->insert( $wpdb->prefix . 'bxc_timeup_incidents', array( 'monitor_id' => $mon, 'check_key' => 'http', 'severity' => 'critical', 'status' => 'resolved', 'title' => 'Caída <script>x</script>', 'message' => 'm', 'started_at' => $day( 6 ) . ' 10:00:00', 'last_seen_at' => $day( 6 ) . ' 10:30:00', 'resolved_at' => $day( 6 ) . ' 10:30:00' ) );
$wpdb->insert( $wpdb->prefix . 'bxc_timeup_checks', array( 'monitor_id' => $mon, 'checked_at' => current_time( 'mysql', true ), 'state' => 'up', 'status_code' => 200, 'response_ms' => 200 ) );
t( 'Monitor con 30 días de historial e incidente crítico', $mon > 0 );
// Sitio DATA-VIEWER conectado a STATS, con respuestas simuladas (filtro bxc_dataviewer_pre_fetch; sin red).
$mksite = static function ( string $name ) use ( $cid, &$clean ) {
	$id = \BXC\DataViewer\Module::type()->create( array( 'name' => $name, 'source' => 'remote', 'url' => 'https://example.com', 'site_uid' => 'st-' . bin2hex( random_bytes( 8 ) ), 'keypass' => 'bxcst_0123abcd_' . str_repeat( 'A', 43 ), 'client_id' => $cid ) );
	$clean['posts'][] = (int) $id;
	update_post_meta( (int) $id, '_bxc_dv_conn', 'connected' );
	return (int) $id;
};
$site     = $mksite( "Sitio $run" );
$sim_days = 30;
add_filter(
	'bxc_dataviewer_pre_fetch',
	$sim = static function ( $pre, $id, $op, $params ) use ( &$sim_days ) {
		if ( null !== $pre ) {
			return $pre;
		}
		if ( 'overview' === $op ) {
			return array( 'status' => 200, 'data' => array( 'current' => array( 'sessions' => 360, 'visitors' => 300, 'pageviews' => 900, 'conversions' => 9, 'value' => 45000, 'conv_rate' => 2.5 ), 'previous' => 'none' === ( $params['compare'] ?? '' ) ? null : array( 'sessions' => 300, 'visitors' => 250, 'pageviews' => 750, 'conversions' => 6, 'value' => 30000 ), 'leads' => 4 ) );
		}
		if ( 'timeseries' === $op ) {
			$pts = array();
			for ( $t = strtotime( $params['from'] . ' 12:00 UTC' ), $e = strtotime( $params['to'] . ' 12:00 UTC' ); $t <= $e; $t += DAY_IN_SECONDS ) {
				$pts[] = array( 'x' => gmdate( 'Y-m-d', $t ), 'sessions' => 12, 'visitors' => 10 );
			}
			return array( 'status' => 200, 'data' => array( 'interval' => 'day', 'points' => $pts ) );
		}
		if ( 'breakdown' === $op && 'channel' === ( $params['dim'] ?? '' ) ) {
			return array( 'status' => 200, 'data' => array( 'items' => array( array( 'k' => 'organic', 'label' => 'Orgánico', 'sessions' => 200, 'conversions' => 5 ), array( 'k' => 'direct', 'label' => 'Directo', 'sessions' => 160, 'conversions' => 4 ) ) ) );
		}
		if ( 'breakdown' === $op && 'campaign' === ( $params['dim'] ?? '' ) && 'google' === ( $params['utm_source'] ?? '' ) ) {
			return array( 'status' => 200, 'data' => array( 'items' => array( array( 'k' => 'verano', 'label' => 'verano', 'sessions' => 11, 'conversions' => 1 ) ) ) );
		}
		if ( 'breakdown' === $op && 'campaign' === ( $params['dim'] ?? '' ) ) {
			return array( 'status' => 200, 'data' => array( 'items' => array( array( 'k' => 'verano', 'label' => 'verano', 'sessions' => 25, 'conversions' => 3 ), array( 'k' => 'ajena', 'label' => 'ajena', 'sessions' => 7, 'conversions' => 0 ) ) ) );
		}
		return $pre;
	},
	10,
	4
);
t( 'Sitio conectado a STATS (respuestas simuladas)', $site > 0 );
// Logotipo e imagen subidos a REPORTS (sin la biblioteca ASSETS).
$logo_mid = (int) bxc_core_service( 'media' )->store_contents( $mkpng( 300, 120 ), "logo-$run.png", array( 'module' => 'reports', 'client_id' => $cid, 'visibility' => 'private' ) );
$photo    = (int) bxc_core_service( 'media' )->store_contents( $mkpng( 2400, 900 ), "foto-$run.png", array( 'module' => 'reports', 'visibility' => 'private' ) );
t( 'Logotipo y foto grande subidos a REPORTS', $logo_mid > 0 && $photo > 0 );
$up = new WP_REST_Request( 'POST', '/bxc/v1/reports/image' );
$tmp = wp_tempnam( 'bxc' );
file_put_contents( $tmp, $mkpng( 40, 40 ) );
$up->set_file_params( array( 'file' => array( 'name' => "sub-$run.png", 'type' => 'image/png', 'tmp_name' => $tmp, 'error' => 0, 'size' => filesize( $tmp ) ) ) );
add_filter( 'bxc_reports_allow_local_upload', '__return_true' );
$upr = rest_do_request( $up );
remove_filter( 'bxc_reports_allow_local_upload', '__return_true' );
$up_mid = (int) ( $upr->get_data()['media_id'] ?? 0 );
t( 'Subida de imagen por REST (reports/image) → media_id', in_array( $upr->get_status(), array( 200, 201 ), true ) && ! empty( $upr->get_data()['media_id'] ), wp_json_encode( $upr->get_data() ) );

section( '3. Períodos' );
$p = Period::resolve( array( 'preset' => 'last_30', 'compare' => true ), '2026-03-15' );
t( 'Últimos 30 días: 30 días hasta hoy', '2026-02-14' === $p['from'] && '2026-03-15' === $p['to'] && 30 === $p['days'] );
t( 'Período anterior de igual duración, contiguo', '2026-01-15' === $p['prev_from'] && '2026-02-13' === $p['prev_to'] );
$p = Period::resolve( array( 'preset' => 'prev_month' ), '2026-03-15' );
t( 'Mes anterior (febrero, 28 días)', '2026-02-01' === $p['from'] && '2026-02-28' === $p['to'] && 28 === $p['days'] );
$p = Period::resolve( array( 'preset' => 'prev_quarter' ), '2026-05-10' );
t( 'Trimestre anterior', '2026-01-01' === $p['from'] && '2026-03-31' === $p['to'] );
$p = Period::resolve( array( 'preset' => 'custom', 'from' => '2026-02-30', 'to' => '2026-03-05' ), '2026-03-15' );
t( 'Fecha imposible en personalizado se descarta (vuelve a 30 días)', '2026-02-30' !== $p['from'] );
$p = Period::resolve( array( 'preset' => 'custom', 'from' => '2020-01-01', 'to' => '2026-03-01' ), '2026-03-15' );
t( 'Máximo 730 días', $p['days'] <= 730 );
$p = Period::resolve( array( 'preset' => 'campaign' ), '2026-03-15' );
t( 'Preajuste «campaña» retirado → últimos 30 días', 'last_30' === $p['preset'] && '2026-02-14' === $p['from'] );
t( 'Etiqueta en español', str_contains( Period::label( '2026-02-01', '2026-02-28' ), '1 de febrero de 2026' ) );

section( '4. Alta, estructura y validación' );
$r   = rest( 'POST', '/reports/items', array(), array( 'title' => "Ejecutivo $run", 'report_type' => 'executive', 'client_id' => $cid ) );
$rep = $r->get_data();
$clean['reports'][] = (int) $rep['id'];
t( 'Informe creado → 201', 201 === $r->get_status(), wp_json_encode( $rep ) );
t( 'Secciones por defecto del tipo', count( $rep['sections'] ) === count( Templates::default_sections( 'executive' ) ) && 'summary' === $rep['sections'][0]['type'] );
t( 'Estado inicial: borrador; período por defecto 30 días con comparación', 'draft' === $rep['status'] && 'last_30' === $rep['period']['preset'] && true === $rep['period']['compare'] );
t( 'Ruta y nombre de cliente en la respuesta', 'reports/' . $rep['id'] === $rep['route'] && "Cliente Informe $run" === $rep['client_name'] );
foreach ( array_keys( Module::TYPES ) as $ty ) {
	$okt = (bool) Sections::sanitize( Templates::default_sections( $ty ) );
	if ( ! $okt ) {
		break;
	}
}
t( 'Los 10 tipos tienen estructura válida (sin «actividad»)', $okt && ! isset( Module::TYPES['activity'] ) );
$r = rest( 'POST', '/reports/items', array(), array( 'title' => "Diseño raro $run", 'template' => 'inexistente' ) );
$clean['reports'][] = (int) ( $r->get_data()['id'] ?? 0 );
t( 'Diseño desconocido → se usa el diseño por defecto', 201 === $r->get_status() && 'executive' === $r->get_data()['template'] );
$r = rest( 'POST', '/reports/items', array(), array( 'title' => '' ) );
t( 'Título obligatorio → 400', 400 === $r->get_status() );
$secs = Sections::sanitize(
	array(
		array( 'type' => 'data', 'source' => 'dataviewer.traffic', 'display' => 'raro', 'indicators' => array( 'sessions', '<x>' ) ),
		array( 'type' => 'data', 'source' => '../../etc' ),
		array( 'type' => 'script' ),
		array( 'type' => 'text', 'content' => '<p onclick="x()">Hola <script>alert(1)</script><a href="javascript:alert(1)">y</a> <strong>ok</strong></p>' ),
		'no-es-array',
	)
);
t( 'Secciones inválidas descartadas (tipo, fuente)', 2 === count( $secs ) );
t( 'Visualización no válida → «all»; indicadores saneados', 'all' === $secs[0]['display'] && array( 'sessions', 'x' ) === $secs[0]['indicators'] );
t( 'Texto libre: sin script, sin eventos, sin javascript:', ! str_contains( $secs[1]['content'], '<script' ) && ! str_contains( $secs[1]['content'], 'onclick' ) && ! str_contains( $secs[1]['content'], 'javascript:' ) && str_contains( $secs[1]['content'], '<strong>ok</strong>' ) );
t( 'Máximo 40 secciones', 40 === count( Sections::sanitize( array_fill( 0, 60, array( 'type' => 'pagebreak' ) ) ) ) );
$b = Sections::sanitize_branding( array( 'primary' => 'red;background:url(x)', 'accent' => '#00AA11', 'agency_name' => '<b>Ag</b>' ) );
t( 'Marca: colores solo #rrggbb; textos sin HTML', '' === $b['primary'] && '#00aa11' === $b['accent'] && 'Ag' === $b['agency_name'] );
$r = rest( 'PUT', '/reports/items/' . $rep['id'], array(), array( 'sections' => array( array( 'type' => 'summary' ), array( 'type' => 'data', 'source' => 'dataviewer.traffic', 'display' => 'kpis' ) ) ) );
t( 'Edición de estructura', 200 === $r->get_status() && 2 === count( $r->get_data()['sections'] ) );
$r = rest( 'GET', '/reports/items', array( 'report_type' => 'executive', 'search' => $run ) );
t( 'Listado filtrado por tipo', 200 === $r->get_status() && in_array( (int) $rep['id'], array_map( 'intval', array_column( $r->get_data()['items'], 'id' ) ), true ) );
$r = rest( 'GET', '/reports/items', array( 'report_type' => 'monitoring', 'search' => $run ) );
t( 'Filtro por otro tipo lo excluye', ! in_array( (int) $rep['id'], array_map( 'intval', array_column( $r->get_data()['items'], 'id' ) ), true ) );

section( '5. Fuentes de datos con datos reales' );
$ctx = static function ( array $over = array() ) use ( $cid, $today ) {
	$p = Period::resolve( array( 'preset' => 'last_30', 'compare' => true ), $today );
	return array_merge( array( 'client_id' => $cid, 'from' => $p['from'], 'to' => $p['to'], 'prev_from' => $p['prev_from'], 'prev_to' => $p['prev_to'], 'days' => 30, 'compare' => true, 'user_id' => get_current_user_id() ), $over );
};
$kp = static fn( array $res, string $k ) => array_values( array_filter( $res['kpis'], static fn( $x ) => $x['key'] === $k ) )[0] ?? null;
$tr = Sources::fetch( 'dataviewer.traffic', $ctx() );
t( 'Tráfico: datos reales con fecha de actualización', 'real' === $tr['status'] && ! empty( $tr['as_of'] ) );
t( 'Sesiones = suma exacta (30 × 12 = 360)', 360 === (int) $kp( $tr, 'sessions' )['value'] );
t( 'Variación vs. anterior (+20 %)', 20.0 === (float) $kp( $tr, 'sessions' )['delta'] );
t( 'Visitantes marcados como estimación', 'estimate' === $kp( $tr, 'visitors' )['status'] );
t( 'Páginas por sesión (900/360 = 2,5)', 2.5 === (float) $kp( $tr, 'pps' )['value'] );
t( 'Serie diaria completa (30 puntos, sesiones y visitantes)', 30 === count( $tr['chart']['labels'] ) && 2 === count( $tr['chart']['series'] ) && 12 === $tr['chart']['series'][0]['values'][0] );
t( 'Tabla por sitio', 1 === count( $tr['table']['rows'] ) && "Sitio $run" === $tr['table']['rows'][0]['site'] );
$fo = Sources::fetch( 'dataviewer.forms', $ctx() );
t( 'Conversiones: 9 (+50 %); tasa 9/360 = 2,5 %', 9 === (int) $kp( $fo, 'conversions' )['value'] && 50.0 === (float) $kp( $fo, 'conversions' )['delta'] && 2.5 === (float) $kp( $fo, 'conv_rate' )['value'] );
t( 'Leads compartidos: 4 (solo el conteo)', 4 === (int) $kp( $fo, 'leads' )['value'] );
$so = Sources::fetch( 'dataviewer.sources', $ctx() );
t( 'Canales y campañas UTM (25 + 7 = 32 sesiones)', 32 === (int) $kp( $so, 'campaign_sessions' )['value'] && 2 === (int) $kp( $so, 'campaigns' )['value'] && 'Orgánico' === $so['chart']['labels'][0] );
add_filter( 'bxc_dataviewer_pre_fetch', $fail = static fn( $pre, $id ) => (int) $id === (int) $GLOBALS['bxc_fail_site'] ? new WP_Error( 'bxc_dv_unreachable', 'sin respuesta' ) : $pre, 5, 2 );
$GLOBALS['bxc_fail_site'] = $mksite( "Caído $run" );
$x = Sources::fetch( 'dataviewer.traffic', $ctx() );
$dbg = wp_json_encode( array( $x['status'] ?? null, $x['notes'] ?? null, \BXC\DataViewer\Service::site_ids( $cid, true ) ) );
t( 'Un sitio sin respuesta → datos parciales con nota', 'partial' === ( $x['status'] ?? '' ) && str_contains( implode( ' ', $x['notes'] ), "Caído $run" ) && 360 === (int) $kp( $x, 'sessions' )['value'], $dbg );
remove_filter( 'bxc_dataviewer_pre_fetch', $fail, 5 );
wp_delete_post( (int) $GLOBALS['bxc_fail_site'], true );
$au = Sources::fetch( 'timeup.availability', $ctx() );
t( 'Disponibilidad ponderada exacta ((2880-10)/2880 = 99,65 %)', 99.65 === (float) $kp( $au, 'availability' )['value'], wp_json_encode( $kp( $au, 'availability' ) ) );
t( 'Tiempo medio exacto (200 ms)', 200 === (int) $kp( $au, 'avg_ms' )['value'] );
t( 'Caída estimada: 10 × 15 min = 150 min (marcada estimación)', 150 === (int) $kp( $au, 'downtime' )['value'] && 'estimate' === $kp( $au, 'downtime' )['status'] );
t( 'Detalle por monitor', 1 === count( $au['table']['rows'] ) && "Monitor $run" === $au['table']['rows'][0]['name'] );
$in = Sources::fetch( 'timeup.incidents', $ctx() );
t( 'Incidentes: 1 crítico resuelto en 30 min', 1 === (int) $kp( $in, 'critical' )['value'] && 30 === (int) $kp( $in, 'mttr' )['value'] );
$em = Sources::fetch( 'emms.summary', $ctx() );
t( 'Emailing enviado en el período: 1', 1 === (int) $kp( $em, 'sent' )['value'] );
t( 'Aperturas y clics: «No disponible» con motivo (nunca inventados)', 'unavailable' === $kp( $em, 'opens' )['status'] && null === $kp( $em, 'opens' )['value'] && '' !== $kp( $em, 'opens' )['note'] );
$qq = Sources::fetch( 'qr.summary', $ctx() );
t( 'QR: escaneos no disponibles; datos parciales', 'unavailable' === $kp( $qq, 'scans' )['status'] && 'partial' === $qq['status'] );
$uu = Sources::fetch( 'url.summary', $ctx() );
t( 'URL: inventario y clics no disponibles', 1 === (int) $kp( $uu, 'total' )['value'] && 'unavailable' === $kp( $uu, 'clicks' )['status'] );
t( 'URL: sesiones atribuidas por fuente y campaña UTM en los sitios (google/verano = 11)', 11 === (int) $kp( $uu, 'sessions' )['value'] && 'real' === $kp( $uu, 'sessions' )['status'], wp_json_encode( $kp( $uu, 'sessions' ) ) );
$x = Sources::fetch( 'nada.desconocida', $ctx() );
t( 'Fuente desconocida → no disponible', 'unavailable' === $x['status'] );
$x = Sources::fetch( 'campaigns.overview', $ctx() );
t( 'Fuente de CAMPAIGNS (retirado) → desconocida', 'unavailable' === $x['status'] );
$x = Sources::fetch( 'dataviewer.traffic', $ctx( array( 'client_id' => 999999 ) ) );
t( 'Cliente sin sitios → no disponible', 'unavailable' === $x['status'] );
$x = Sources::fetch( 'timeup.availability', $ctx( array( 'from' => '2001-01-01', 'to' => '2001-01-31', 'prev_from' => '2000-12-01', 'prev_to' => '2000-12-31' ) ) );
t( 'Sin inspecciones en el período → no disponible (no 0 %)', 'unavailable' === $x['status'] );
$viewer = $mkuser( "bxc_rep_view_$run", array( 'bxc_access_suite', 'bxc_reports_view' ) );
$x = Sources::fetch( 'dataviewer.traffic', $ctx( array( 'user_id' => $viewer ) ) );
t( 'Usuario sin permiso del módulo de origen → no disponible', 'unavailable' === $x['status'] && str_contains( $x['note'], 'permiso' ) );
add_filter( 'bxc_reports_sources', $boom = static fn( $s ) => $s + array( 'test.boom' => array( 'module' => 'reports', 'label' => 'Boom', 'fetch' => static function () { throw new RuntimeException( 'falla interna' ); } ) ) );
Sources::reset();
$x = Sources::fetch( 'test.boom', $ctx() );
t( 'Error en una fuente queda aislado y registrado', 'unavailable' === $x['status'] && ! str_contains( $x['note'], 'falla interna' ) );
remove_filter( 'bxc_reports_sources', $boom );
add_filter( 'bxc_reports_sources', $bad = static fn( $s ) => $s + array( 'MAL KEY' => array( 'module' => 'x', 'fetch' => 'strlen' ), 'x.sinfetch' => array( 'module' => 'x' ) ) );
Sources::reset();
t( 'Fuentes de terceros mal formadas se ignoran', null === Sources::get( 'MAL KEY' ) && null === Sources::get( 'x.sinfetch' ) );
remove_filter( 'bxc_reports_sources', $bad );
Sources::reset();

section( '6. Generación (inmediata)' );
$rid  = (int) rest( 'POST', '/reports/items', array(), array( 'title' => "Campaña <script>alert(1)</script> $run", 'subtitle' => '<img src=x onerror=alert(1)>', 'report_type' => 'campaign', 'template' => 'marketing', 'client_id' => $cid, 'period' => array( 'preset' => 'last_30' ), 'branding' => array( 'show_toc' => true, 'confidential' => true, 'footer' => 'Pie <b>x</b>', 'logo_media_id' => $logo_mid ) ) )->get_data()['id'];
$clean['reports'][] = $rid;
$secs = $T->get( $rid )['sections'];
$secs[] = array( 'type' => 'text', 'title' => 'Notas', 'content' => '<p>Texto <strong>propio</strong><script>alert(2)</script></p>' );
$secs[] = array( 'type' => 'data', 'source' => 'timeup.availability' );
$secs[] = array( 'type' => 'data', 'source' => 'timeup.incidents' );
$secs[] = array( 'type' => 'image', 'media_id' => $photo, 'caption' => 'Foto' );
$T->update( $rid, array( 'sections' => $secs ) );
$heard = array();
add_action( 'bxc_event_report_generated', $lis = static function ( $p ) use ( &$heard ) { $heard[] = $p; } );
$t0  = microtime( true );
$r   = rest( 'POST', '/reports/items/' . $rid . '/generate', array( 'mode' => 'inline' ) );
$sec = microtime( true ) - $t0;
$v   = $r->get_data()['version'] ?? array();
t( 'Generación inmediata → 201 y versión 1 lista', 201 === $r->get_status() && 1 === ( $v['version'] ?? 0 ) && 'done' === $v['status'], wp_json_encode( $r->get_data() ) );
t( 'PDF con páginas y tamaño', $v['has_pdf'] && $v['pdf_pages'] >= 2 && $v['pdf_size'] > 5000 );
t( 'Tiempo de generación razonable (< 10 s)', $sec < 10, round( $sec, 2 ) . ' s' );
$raw  = Versions::raw( $v['id'] );
$pdf  = (string) file_get_contents( bxc_core_service( 'media' )->path( (int) $raw['pdf_media_id'] ) );
$html = (string) file_get_contents( bxc_core_service( 'media' )->path( (int) $raw['html_media_id'] ) );
t( 'Archivo PDF válido', str_starts_with( $pdf, '%PDF-' ) );
t( 'Archivos guardados como privados', 'private' === $wpdb->get_var( $wpdb->prepare( "SELECT visibility FROM {$wpdb->prefix}bxc_media WHERE id = %d", $raw['pdf_media_id'] ) ) );
t( 'HTML sin scripts ni manejadores de eventos', ! preg_match( '/<script|onerror=|onclick=|javascript:/i', $html ) );
t( 'Título y subtítulo guardados sin etiquetas', ! str_contains( $T->get( $rid )['title'], '<' ) && ! str_contains( $T->get( $rid )['subtitle'], '<' ) );
[ $sx ] = Builder::snapshot( Builder::definition( array( 'title' => 'x', 'sections' => array() ) ), $admin->ID );
$sx['report']['title'] = '<b>T</b>';
$sx['client'] = array( 'id' => 1, 'name' => '<i>C</i>' );
$hx = \BXC\Reports\Renderer::html( $sx );
t( 'Renderizador escapa todo texto de datos', str_contains( $hx, '&lt;b&gt;T&lt;/b&gt;' ) && str_contains( $hx, '&lt;i&gt;C&lt;/i&gt;' ) && ! str_contains( $hx, '<b>T</b>' ) );
t( 'Texto libre conserva formato permitido', str_contains( $html, '<strong>propio</strong>' ) );
t( 'Valores de fuentes escapados (nombre de URL e incidente)', str_contains( $html, 'URL &lt;b&gt;negrita&lt;/b&gt;' ) || ! str_contains( $html, '<b>negrita</b>' ) );
t( 'Marca de datos: «No disponible» y leyenda', str_contains( $html, 'No disponible' ) && str_contains( $html, 'nunca se reemplaza por valores inventados' ) );
t( 'Fecha de actualización de los datos visible', str_contains( $html, 'Datos actualizados al' ) );
t( 'Logotipo subido incrustado', str_contains( $html, 'alt="Logotipo"' ) );
t( 'Imagen grande reducida e incrustada (≤ 1600 px)', ( preg_match( '/<img src="(data:image\/png;base64,[^"]+)" alt="Foto"/', $html, $mm ) && ( $sz = getimagesizefromstring( base64_decode( substr( $mm[1], 22 ) ) ) ) && $sz[0] <= 1600 ) );
t( 'Gráficos SVG incrustados', substr_count( $html, 'data:image/svg+xml;base64,' ) >= 2 );
t( 'Índice y marca «Confidencial»', str_contains( $html, 'Contenido' ) && str_contains( $html, 'Confidencial' ) );
$snap = json_decode( (string) $raw['snapshot'], true );
t( 'Instantánea de datos congelada (sin imágenes embebidas)', is_array( $snap ) && 1 === $snap['schema'] && true === $snap['branding']['logo'] || false === $snap['branding']['logo'] );
t( 'Instantánea: período y cliente', $day( 29 ) === $snap['period']['from'] && $cid === (int) $snap['client']['id'] );
t( 'Fecha de datos registrada en la versión', ! empty( $raw['data_as_of'] ) );
t( 'Informe pasa a «Generado»', 'ready' === $T->get( $rid )['status'] );
t( 'Evento report.generated emitido (sin campaña)', 1 === count( $heard ) && $rid === $heard[0]['id'] && $cid === $heard[0]['client_id'] && ! isset( $heard[0]['campaign_id'] ) );
remove_action( 'bxc_event_report_generated', $lis );
t( 'Auditoría de la generación', (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}bxc_audit WHERE module = 'reports' AND action = 'generated' AND object_id = %s", (string) $rid ) ) );
t( 'Notificación al usuario que generó', (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}bxc_notifications WHERE group_key = %s AND user_id = %d", 'reports:' . $rid, $admin->ID ) ) );
$r2 = $gen( $rid );
t( 'Nueva generación → versión 2 (las anteriores se conservan)', ! is_wp_error( $r2 ) && 2 === $r2['version']['version'] && 2 === Versions::count( $rid ) );
$fmt = $T->get( $rid );
t( 'Registro informa última versión y conteo', 2 === $fmt['last_version']['version'] && 2 === $fmt['versions_count'] );
$vid_busy = Versions::create( $rid, Builder::definition( $fmt ), $admin->ID, 'async', $cid, 'x', array( 'from' => $today, 'to' => $today ) );
$r = rest( 'POST', '/reports/items/' . $rid . '/generate' );
t( 'Generación en curso → 409 (no duplica)', 409 === $r->get_status() );
Versions::update( $vid_busy, array( 'status' => 'running', 'created_at' => gmdate( 'Y-m-d H:i:s', time() - 3600 ) ) );
t( 'Versión atascada > 30 min pasa a error y libera', null === $S->pending( $rid ) && 'error' === Versions::get( $vid_busy )['status'] );
Versions::delete( $vid_busy );

section( '7. Generación en segundo plano' );
$r = rest( 'POST', '/reports/items/' . $rid . '/generate', array( 'mode' => 'async' ) );
$d = $r->get_data();
t( 'Modo segundo plano → 202 en cola', 202 === $r->get_status() && 'queued' === $d['version']['status'] && true === $d['async'] );
$r = rest( 'GET', '/reports/items/' . $rid . '/versions' );
t( 'Listado de versiones muestra la pendiente', ! empty( $r->get_data()['pending'] ) );
bxc_core_service( 'scheduler' )->run( array( 'job' => 'reports.generate', 'args' => array( 'version_id' => $d['version']['id'] ), 'attempt' => 1 ) );
$vv = Versions::get( $d['version']['id'] );
t( 'Tarea programada genera la versión', 'done' === $vv['status'] && $vv['has_pdf'] && 'async' === $vv['mode'] );
add_filter( 'bxc_reports_async_threshold', $thr = static fn() => 1 );
$r = $gen( $rid, 'auto' );
t( 'Modo automático: volumen alto → segundo plano', ! is_wp_error( $r ) && true === $r['async'] );
bxc_core_service( 'scheduler' )->run( array( 'job' => 'reports.generate', 'args' => array( 'version_id' => $r['version']['id'] ), 'attempt' => 1 ) );
remove_filter( 'bxc_reports_async_threshold', $thr );
$as( $viewer );
$vid_q = Versions::create( $rid, Builder::definition( $T->get( $rid ) ), $viewer, 'async', $cid, 'x', array( 'from' => $today, 'to' => $today ) );
$as( $admin->ID );
bxc_core_service( 'scheduler' )->run( array( 'job' => 'reports.generate', 'args' => array( 'version_id' => $vid_q ), 'attempt' => 1 ) );
$snapq = json_decode( (string) Versions::raw( $vid_q )['snapshot'], true );
$trq   = array_values( array_filter( $snapq['sections'] ?? array(), static fn( $s ) => 'data' === $s['type'] && 'dataviewer.sources' === $s['source'] ) )[0]['result'] ?? array();
t( 'En segundo plano se aplican los permisos de quien lo pidió', 'unavailable' === ( $trq['status'] ?? '' ) );
t( 'Tras la tarea se restaura el usuario actual', get_current_user_id() === $admin->ID );
Versions::delete( $vid_q );
$r = Builder::weight( Builder::definition( array( 'sections' => Templates::default_sections( 'campaign' ), 'period' => array( 'preset' => 'this_year' ) ) ) );
t( 'Peso estimado crece con secciones y duración', $r > Builder::weight( Builder::definition( array( 'sections' => array( array( 'type' => 'summary' ) ) ) ) ) );

section( '8. Descargas y permisos' );
$last = Versions::latest( $rid, true );
$r    = rest( 'GET', '/reports/versions/' . $last['id'] . '/pdf' );
t( 'Descarga PDF: tipo y adjunto', 200 === $r->get_status() && 'application/pdf' === $r->get_headers()['Content-Type'] && str_starts_with( $r->get_headers()['Content-Disposition'], 'attachment' ) );
$r = rest( 'GET', '/reports/versions/' . $last['id'] . '/html' );
t( 'Versión web en línea con CSP estricta', 200 === $r->get_status() && str_contains( $r->get_headers()['Content-Security-Policy'], "default-src 'none'" ) );
t( 'Descarga auditada', (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}bxc_audit WHERE module = 'reports' AND action = 'downloaded' AND object_id = %s", (string) $rid ) ) );
$r = rest( 'GET', '/reports/versions/' . $last['id'], array( 'snapshot' => 1 ) );
t( 'Detalle de versión con instantánea', 200 === $r->get_status() && is_array( $r->get_data()['snapshot'] ) );
$r = rest( 'GET', '/reports/versions/99999999/pdf' );
t( 'Versión inexistente → 404', 404 === $r->get_status() );
$as( $viewer );
t( 'Solo lectura: ve y descarga', 200 === rest( 'GET', '/reports/items/' . $rid )->get_status() && 200 === rest( 'GET', '/reports/versions/' . $last['id'] . '/pdf' )->get_status() );
t( 'Solo lectura: no genera ni previsualiza', 403 === rest( 'POST', '/reports/items/' . $rid . '/generate' )->get_status() && 403 === rest( 'POST', '/reports/preview', array(), array( 'report_id' => $rid ) )->get_status() );
t( 'Solo lectura: no elimina versiones ni crea plantillas', 403 === rest( 'DELETE', '/reports/versions/' . $last['id'] )->get_status() && 403 === rest( 'POST', '/reports/templates', array(), array( 'name' => 'x' ) )->get_status() );
t( 'Solo lectura: no publica enlace', 403 === rest( 'POST', '/reports/items/' . $rid . '/public' )->get_status() );
$editor = $mkuser( "bxc_rep_edit_$run", array( 'bxc_access_suite', 'bxc_reports_view', 'bxc_reports_edit' ) );
$as( $editor );
t( 'Editor sin permiso de publicación → 403 al publicar', 403 === rest( 'POST', '/reports/items/' . $rid . '/public' )->get_status() );
t( 'Editor puede previsualizar', 200 === rest( 'POST', '/reports/preview', array(), array( 'report_id' => $rid ) )->get_status() );
$sub = $mkuser( "bxc_rep_sub_$run", array() );
$as( $sub );
t( 'Sin acceso a la suite → 403 en todo', 403 === rest( 'GET', '/reports/items' )->get_status() && 403 === rest( 'GET', '/reports/versions/' . $last['id'] . '/pdf' )->get_status() && 403 === rest( 'GET', '/reports/meta' )->get_status() );
$as( 0 );
t( 'Anónimo → 401', 401 === rest( 'GET', '/reports/versions/' . $last['id'] . '/pdf' )->get_status() );
$as( $admin->ID );

section( '9. Vista previa' );
$r = rest( 'POST', '/reports/preview', array(), array( 'title' => 'Borrador <em>x</em>', 'report_type' => 'traffic', 'client_id' => $cid ) );
$ph = (string) $r->get_data();
t( 'Vista previa sin guardar (HTML) con datos actuales', 200 === $r->get_status() && str_contains( $ph, 'Tráfico web' ) && str_contains( $ph, '<!DOCTYPE html>' ) );
t( 'Vista previa escapa el título', str_contains( $ph, 'Borrador &lt;em&gt;x&lt;/em&gt;' ) );
t( 'Vista previa no crea versiones', 0 === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Installer::t() . ' WHERE report_id = 0' ) );
$r = rest( 'POST', '/reports/preview', array(), array( 'report_id' => $rid, 'title' => 'Otro título' ) );
t( 'Vista previa de un informe con cambios sin guardar', str_contains( (string) $r->get_data(), 'Otro título' ) && $T->get( $rid )['title'] !== 'Otro título' );
$r = rest( 'POST', '/reports/preview', array(), array( 'report_id' => 99999999 ) );
t( 'Vista previa de informe inexistente → 404', 404 === $r->get_status() );

section( '10. Enlace público' );
$r   = rest( 'POST', '/reports/items/' . $rid . '/public' );
$url = (string) ( $r->get_data()['public_url'] ?? '' );
t( 'Enlace público creado (publicación)', 200 === $r->get_status() && str_contains( $url, '/p/reports/' ), wp_json_encode( $r->get_data() ) );
$tok = basename( wp_parse_url( $url, PHP_URL_PATH ) );
ob_start();
$ok = \BXC\Reports\PublicView::render( $tok, '' );
$pub = (string) ob_get_clean();
t( 'Muestra la última versión generada', $ok && str_contains( $pub, 'Datos actualizados al' ) && ! preg_match( '/<script/i', $pub ) );
ob_start();
$okp = \BXC\Reports\PublicView::render( $tok, 'pdf' );
$pp  = (string) ob_get_clean();
t( 'Variante /pdf entrega el PDF', $okp && str_starts_with( $pp, '%PDF-' ) );
t( 'Token inválido o variante desconocida → no se sirve', ! \BXC\Reports\PublicView::render( 'x' . $tok, '' ) && ! \BXC\Reports\PublicView::render( $tok, 'zip' ) );
rest( 'DELETE', '/reports/items/' . $rid . '/public' );
t( 'Enlace revocado deja de funcionar', ! \BXC\Reports\PublicView::render( $tok, '' ) );
$r = rest( 'POST', '/reports/items/' . $rid . '/public' );
$tok2 = basename( wp_parse_url( (string) $r->get_data()['public_url'], PHP_URL_PATH ) );
$T->update( $rid, array( 'status' => 'archived' ) );
t( 'Informe archivado no se sirve públicamente', ! \BXC\Reports\PublicView::render( $tok2, '' ) );
$r = rest( 'POST', '/reports/items/' . $rid . '/generate' );
t( 'Informe archivado no se genera → 409', 409 === $r->get_status() );
$T->update( $rid, array( 'status' => 'ready' ) );
rest( 'DELETE', '/reports/items/' . $rid . '/public' );

section( '11. Versiones y retención' );
add_filter( 'bxc_reports_keep_versions', $keep = static fn() => 3 );
$before = Versions::count( $rid );
for ( $i = 0; $i < 2; $i++ ) {
	$gen( $rid );
}
$mids = $wpdb->get_col( $wpdb->prepare( 'SELECT pdf_media_id FROM ' . Installer::t() . ' WHERE report_id = %d', $rid ) );
t( 'Retención: solo las últimas 3 versiones', 3 === Versions::count( $rid ), $before . ' → ' . Versions::count( $rid ) );
remove_filter( 'bxc_reports_keep_versions', $keep );
t( 'Numeración continua tras la retención', Versions::latest( $rid )['version'] === $before + 2 );
$orph = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}bxc_media WHERE module = 'reports' AND id NOT IN (" . (int) $logo_mid . ',' . (int) $photo . ',' . (int) $up_mid . ") AND id NOT IN (SELECT html_media_id FROM " . Installer::t() . ') AND id NOT IN (SELECT pdf_media_id FROM ' . Installer::t() . ')' );
t( 'Archivos de versiones borradas eliminados (sin huérfanos)', 0 === $orph, (string) $orph );
$lv = Versions::latest( $rid, true );
$lvm = (int) Versions::raw( $lv['id'] )['pdf_media_id'];
$r  = rest( 'DELETE', '/reports/versions/' . $lv['id'] );
t( 'Eliminar una versión', 200 === $r->get_status() && null === Versions::get( $lv['id'] ) );
t( 'Versión eliminada: sus archivos ya no existen', $lvm > 0 && null === bxc_core_service( 'media' )->get( $lvm ) );

section( '12. Plantillas' );
$r   = rest( 'POST', '/reports/templates', array(), array( 'name' => "Plantilla $run", 'report_type' => 'monitoring', 'design' => 'monitoring', 'sections' => Templates::default_sections( 'monitoring' ), 'branding' => array( 'primary' => '#112233' ) ) );
$tpl = $r->get_data();
t( 'Plantilla personalizada creada', 201 === $r->get_status() && str_starts_with( $tpl['id'], 'tpl_' ) && '#112233' === $tpl['branding']['primary'] );
$r = rest( 'POST', '/reports/templates', array(), array( 'name' => '' ) );
t( 'Plantilla sin nombre → 400', 400 === $r->get_status() );
$r = rest( 'PUT', '/reports/templates/' . $tpl['id'], array(), array( 'name' => "Plantilla 2 $run", 'design' => 'technical' ) );
t( 'Plantilla editada', 200 === $r->get_status() && 'technical' === $r->get_data()['design'] );
$r = rest( 'POST', '/reports/items/' . $rid . '/template', array(), array( 'name' => "Desde informe $run" ) );
t( 'Guardar informe como plantilla (estructura y marca, sin cliente)', 201 === $r->get_status() && 'campaign' === $r->get_data()['report_type'] && ! isset( $r->get_data()['client_id'] ) );
$tpl2 = $r->get_data()['id'];
$r = rest( 'GET', '/reports/templates' );
t( 'Catálogo con diseños, tipos y plantillas propias', 5 === count( $r->get_data()['designs'] ) && 10 === count( $r->get_data()['types'] ) && count( $r->get_data()['custom'] ) >= 2 );
t( 'Eliminar plantilla', 200 === rest( 'DELETE', '/reports/templates/' . $tpl['id'] )->get_status() && 404 === rest( 'DELETE', '/reports/templates/' . $tpl['id'] )->get_status() );
rest( 'DELETE', '/reports/templates/' . $tpl2 );
t( 'Diseño «custom» usa colores de marca', '#abcdef' === Templates::design( 'custom', array( 'primary' => '#abcdef' ) )['primary'] );

section( '13. Integraciones con otros módulos' );
$rel = bxc_core_service( 'relations' );
t( 'Relación informe ↔ cliente', (bool) $rel->find( 'reports', $rid, 'clients', $cid, 'client' ) || in_array( 'reports', array_keys( $rel->count_by_module( 'clients', $cid ) ), true ) );
$r = rest( 'GET', '/reports/recent', array( 'client_id' => $cid ) );
t( 'Informes generados recientes por cliente', 200 === $r->get_status() && count( $r->get_data()['items'] ) >= 1 && str_contains( $r->get_data()['items'][0]['report_title'], 'Campaña' ) );
t( 'Acción «tarea de seguimiento» retirada → 404', 404 === rest( 'POST', '/reports/items/' . $rid . '/task', array(), array( 'title' => 'x' ) )->get_status() );
t( 'Indicador global «Informes (30 días)» del Core', isset( \BXC\Core\Dashboard\SummaryService::INDICATORS['reports_latest'] ) );
$ind = Module::summary();
$n30 = (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->prefix}bxc_report_versions WHERE status = 'done' AND finished_at >= UTC_TIMESTAMP() - INTERVAL 30 DAY" );
t( 'Resumen del módulo cuenta versiones de 30 días', $n30 >= 1 && $ind['metrics']['reports_latest'] === $n30 );
$dup = rest( 'POST', '/reports/items/' . $rid . '/duplicate' );
$clean['reports'][] = (int) ( $dup->get_data()['id'] ?? 0 );
t( 'Duplicar informe (sin versiones)', 201 === $dup->get_status() && 0 === Versions::count( (int) $dup->get_data()['id'] ) );

section( '14. Rendimiento y volumen' );
// 3 sitios × 365 días de tráfico (simulados).
$sites = array( $site, $mksite( "Sitio V0 $run" ), $mksite( "Sitio V1 $run" ) );
$big = (int) rest( 'POST', '/reports/items', array(), array( 'title' => "Anual $run", 'report_type' => 'traffic', 'template' => 'technical', 'client_id' => $cid, 'period' => array( 'preset' => 'custom', 'from' => $day( 364 ), 'to' => $day( 0 ) ) ) )->get_data()['id'];
$clean['reports'][] = $big;
$bs = $T->get( $big )['sections'];
foreach ( array( 'dataviewer.forms', 'dataviewer.sources', 'timeup.availability', 'timeup.incidents', 'emms.summary', 'url.summary' ) as $src ) {
	$bs[] = array( 'type' => 'data', 'source' => $src );
}
$T->update( $big, array( 'sections' => $bs ) );
t( 'Informe anual con muchas secciones de datos → segundo plano automático', Builder::weight( Builder::definition( $T->get( $big ) ) ) > \BXC\Reports\Service::async_threshold() );
$m0 = memory_get_peak_usage( true );
$t0 = microtime( true );
$r  = $gen( $big, 'inline' );
$el = microtime( true ) - $t0;
t( 'Generación anual (3 sitios × 365 días) correcta', ! is_wp_error( $r ) && 'done' === $r['version']['status'], is_wp_error( $r ) ? $r->get_error_message() : '' );
t( 'Tiempo < 20 s', $el < 20, round( $el, 2 ) . ' s, ' . ( $r['version']['pdf_pages'] ?? 0 ) . ' páginas' );
t( 'Memoria pico < 256 MB', memory_get_peak_usage( true ) < 256 * 1048576, round( memory_get_peak_usage( true ) / 1048576 ) . ' MB' );
echo '    · ' . round( $el, 2 ) . ' s · ' . ( $r['version']['pdf_pages'] ?? 0 ) . ' páginas · ' . round( ( $r['version']['pdf_size'] ?? 0 ) / 1024 ) . " KB\n";
$snapb = json_decode( (string) Versions::raw( $r['version']['id'] )['snapshot'], true );
$trb   = $snapb['sections'][1]['result'];
t( 'Gráfico anual con 365 puntos', 365 === count( $trb['chart']['labels'] ) );
t( 'Tabla con los 3 sitios', 3 === count( $trb['table']['rows'] ) );

section( '15. Eliminación' );
$vids = $wpdb->get_col( $wpdb->prepare( 'SELECT pdf_media_id FROM ' . Installer::t() . ' WHERE report_id = %d', $rid ) );
$r    = rest( 'DELETE', '/reports/items/' . $rid );
t( 'Eliminar informe', 200 === $r->get_status() && ! $T->get( $rid ) );
t( 'Sus versiones y archivos se eliminan', 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Installer::t() . ' WHERE report_id = %d', $rid ) ) && ! array_filter( array_map( static fn( $m ) => bxc_core_service( 'media' )->get( (int) $m ), $vids ) ) );
$wpdb->delete( $wpdb->prefix . 'bxc_timeup_daily', array( 'monitor_id' => $mon ) );
$wpdb->delete( $wpdb->prefix . 'bxc_timeup_incidents', array( 'monitor_id' => $mon ) );
$wpdb->delete( $wpdb->prefix . 'bxc_timeup_checks', array( 'monitor_id' => $mon ) );
remove_filter( 'bxc_dataviewer_pre_fetch', $sim, 10 );
foreach ( array( $logo_mid, $photo, $up_mid ) as $m ) {
	bxc_core_service( 'media' )->delete( $m );
}
update_option( Templates::OPTION, $tpl_backup, false );
foreach ( array( $viewer, $editor, $sub ) as $uid ) {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $uid );
}
done();
