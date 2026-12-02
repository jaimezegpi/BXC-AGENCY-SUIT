<?php
/** BXC Agency Suite — pruebas cruzadas entre módulos (se adaptan a los módulos activos). Ejecutar: wp eval-file tests/cross-modules.php */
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
$on   = static fn( string $m ) => bxc_core()->modules()->is_active( $m );
$mkpng = static function ( int $w, int $h ): string {
	$im = imagecreatetruecolor( $w, $h );
	imagefilledrectangle( $im, 0, 0, $w, $h, imagecolorallocate( $im, 30, 90, 200 ) );
	ob_start();
	imagepng( $im );
	imagedestroy( $im );
	return (string) ob_get_clean();
};
echo 'Módulos activos: ' . implode( ', ', array_filter( array( 'url', 'qr', 'qrcard', 'emms', 'timeup', 'stats', 'dataviewer', 'reports' ), $on ) ) . "\n";
$cl = bxc_core_service( 'clients' )->create( array( 'trade_name' => "Cliente X $run" ) );
$cl = is_array( $cl ) ? (int) $cl['id'] : (int) $cl;

section( '1. Módulos retirados en 1.5.0 (CAMPAIGNS, ASSETS, TASKS, DATA-LINK)' );
foreach ( array( 'campaigns', 'assets', 'tasks', 'datalink' ) as $gone ) {
	t( "Módulo $gone no registrado", null === bxc_core()->modules()->get( $gone ) );
}
$reg = new \BXC\Core\Modules\ModuleRegistry( bxc_core()->container() );
$ok  = $reg->register( array( 'id' => 'campaigns', 'name' => 'BXC Agency CAMPAIGNS', 'version' => '1.0.0', 'requires_core' => '1.1.0', 'route' => 'campaigns', 'group' => 'management' ) );
$m   = $reg->get( 'campaigns' );
t( 'Plugin retirado aún activo: no se carga y avisa (incompatible)', false === $ok && $m && 'incompatible' === $m->status && ! $reg->is_active( 'campaigns' ) && str_contains( $m->status_message, 'retiró' ), $m ? $m->status . ' ' . $m->status_message : 'sin registro' );
t( 'Rutas REST de campañas y tareas inexistentes → 404', 404 === rest( 'GET', '/campaigns/items' )->get_status() && 404 === rest( 'GET', '/tasks/items' )->get_status() && 404 === rest( 'GET', '/assets/items' )->get_status() );
if ( $on( 'url' ) ) {
	$u = rest( 'POST', '/url/items', array(), array( 'name' => "URL $run", 'original_url' => 'https://example.com/a', 'campaign_id' => 77, 'utm' => array( 'utm_source' => 'suite', 'utm_campaign' => 'Propia' ) ) )->get_data();
	t( 'URL: UTM propios en la URL final y sin campo de campaña', str_contains( (string) ( $u['final_url'] ?? '' ), 'utm_source=suite' ) && ! array_key_exists( 'campaign_id', $u ), wp_json_encode( $u ) );
	\BXC\Url\Module::type()->delete( (int) $u['id'], array( 'force' => true ) );
}
$evs = \BXC\Core\Events\EventBus::DOCUMENTED;
t( 'Sin eventos campaign.*, task.* ni asset.*', ! array_filter( $evs, static fn( $e ) => (bool) preg_match( '/^(campaign|task|asset)\./', (string) $e ) ) );

section( '2. Imágenes sin la biblioteca ASSETS' );
if ( $on( 'emms' ) ) {
	$e = rest( 'POST', '/emms/items', array(), array( 'name' => "Imagen URL $run", 'design' => array( 'rows' => array( array( 'columns' => array( array( 'width' => 100, 'blocks' => array( array( 'type' => 'image', 'asset_id' => 99999, 'src' => 'https://cdn.example.com/x.png', 'alt' => 'x' ) ) ) ) ) ) ) ) );
	t( 'EMMS usa la URL pública de la imagen (asset_id se ignora)', 201 === $e->get_status() && str_contains( bxc_core_service( 'emms.service' )->html( $e->get_data()['id'] ), 'https://cdn.example.com/x.png' ) );
	\BXC\Emms\Module::type()->delete( (int) $e->get_data()['id'], array( 'force' => true ) );
}
if ( $on( 'qr' ) ) {
	$q = rest( 'POST', '/qr/items', array(), array( 'name' => "QR $run", 'content_type' => 'url', 'destination' => 'https://example.com', 'style' => array( 'logo_asset_id' => 5 ) ) );
	t( 'QR: logo_asset_id retirado se descarta', 201 === $q->get_status() && ! isset( $q->get_data()['style']['logo_asset_id'] ), wp_json_encode( $q->get_data() ) );
	if ( 201 === $q->get_status() ) {
		\BXC\Qr\Module::type()->delete( (int) $q->get_data()['id'], array( 'force' => true ) );
	}
}

section( '3. Resumen global y menú' );
$sum = rest( 'GET', '/dashboard' );
t( 'Dashboard global → 200', 200 === $sum->get_status() );
$mism = array_filter( $sum->get_data()['indicators'] ?? array(), static fn( $i ) => 'core' !== $i['module'] && $i['available'] !== bxc_core()->modules()->is_active( $i['module'] ) );
t( 'Indicadores coherentes con los módulos activos', ! $mism, wp_json_encode( array_values( $mism ) ) );
$nokey = array();
foreach ( \BXC\Core\Dashboard\SummaryService::INDICATORS + (array) apply_filters( 'bxc_core_indicators', array() ) as $key => [ , $mod ] ) {
	if ( 'core' !== $mod && $on( $mod ) && ! array_key_exists( $key, (array) ( bxc_core_service( 'summary' )->module_summary( $mod )['metrics'] ?? array() ) ) ) {
		$nokey[] = "$mod:$key";
	}
}
t( 'Cada módulo activo entrega la métrica de su indicador global', ! $nokey, implode( ', ', $nokey ) );
$nav = array_column( bxc_core()->modules()->all(), 'id' );
foreach ( array( 'url', 'qr', 'qrcard', 'emms', 'timeup', 'stats', 'dataviewer', 'reports' ) as $m ) {
	if ( $on( $m ) ) {
		t( "Módulo $m registrado con versión y núcleo compatible", in_array( $m, $nav, true ) && version_compare( bxc_core()->modules()->get( $m )->version, '1.0.0', '>=' ) );
	}
}
if ( $on( 'qrcard' ) ) {
	t( 'QR-CARD declara dependencia de QR', in_array( 'qr', (array) bxc_core()->modules()->get( 'qrcard' )->requires_modules, true ) );
}

section( '4. Monitoreo y datos de clientes (paso 3)' );
if ( $on( 'timeup' ) ) {
	add_filter( 'bxc_core_http_allowed_private', $tp = static fn( $l ) => array_merge( $l, array( '127.0.0.1:8091' ) ) );
	$mon = rest( 'POST', '/timeup/items', array(), array( 'name' => "Caído $run", 'url' => 'http://127.0.0.1:8091/', 'client_id' => $cl, 'config' => array( 'confirm_after' => 1 ) ) )->get_data();
	t( 'Monitor vinculado a cliente (sin campaña)', $cl === (int) $mon['client_id'] && ! array_key_exists( 'campaign_id', $mon ) );
	bxc_core_service( 'timeup.service' )->run( (int) $mon['id'], true );
	$sm = bxc_core_service( 'summary' )->module_summary( 'timeup' );
	t( 'Sitio caído cuenta en el indicador global', ( $sm['metrics']['monitors_down'] ?? 0 ) >= 1 );
	$inc = rest( 'GET', '/timeup/incidents', array( 'monitor_id' => $mon['id'] ) )->get_data();
	$iid = (int) ( $inc['items'][0]['id'] ?? 0 );
	t( 'Incidente abierto', $iid > 0, wp_json_encode( $inc ) );
	t( 'Acción «tarea» del incidente retirada → 404', ! $iid || 404 === rest( 'POST', '/timeup/incidents/' . $iid . '/task' )->get_status() );
	$d = rest( 'GET', '/dashboard' )->get_data();
	t( 'Indicador "Sitios caídos" en el dashboard global', in_array( 'monitors_down', array_column( $d['indicators'] ?? array(), 'key' ), true ) || isset( ( $d['indicators'] ?? array() )['monitors_down'] ) );
	\BXC\Timeup\Module::type()->delete( (int) $mon['id'], array( 'force' => true ) );
	remove_filter( 'bxc_core_http_allowed_private', $tp );
}
if ( $on( 'dataviewer' ) ) {
	$d = rest( 'GET', '/dashboard' )->get_data();
	t( 'Indicador "Sesiones de sitios conectados" en el dashboard global', in_array( 'dataviewer_sessions_30d', array_column( $d['indicators'] ?? array(), 'key' ), true ) || isset( ( $d['indicators'] ?? array() )['dataviewer_sessions_30d'] ) );
	$ovc = rest( 'GET', '/dataviewer/overview', array( 'client_id' => $cl ) );
	t( 'DATA-VIEWER filtra el panel por cliente', 200 === $ovc->get_status() && 0 === $ovc->get_data()['totals']['sites'] );
	if ( $on( 'stats' ) ) {
		$loc = rest( 'POST', '/dataviewer/items', array(), array( 'name' => "Local $run", 'source' => 'local', 'client_id' => $cl ) );
		t( 'DATA-VIEWER conecta el STATS local', 201 === $loc->get_status(), wp_json_encode( $loc->get_data() ) );
		if ( 201 === $loc->get_status() ) {
			$lid = (int) $loc->get_data()['id'];
			$a   = rest( 'GET', '/stats/overview', array( 'preset' => 'last_7', 'compare' => 'none' ) )->get_data();
			$b   = rest( 'GET', '/dataviewer/items/' . $lid . '/stats/overview', array( 'preset' => 'last_7', 'compare' => 'none' ) )->get_data();
			t( 'Vista de DATA-VIEWER = API de STATS (overview)', ( $a['current'] ?? 1 ) === ( $b['current'] ?? 2 ) );
			$m = rest( 'GET', '/dataviewer/items/' . $lid . '/stats/meta' )->get_data();
			t( 'Metadatos en solo lectura (sin edición ni envíos)', false === $m['caps']['edit'] && false === $m['caps']['reports'] && true === $m['remote'] && $lid === $m['site_id'] );
			$chk = rest( 'POST', '/dataviewer/items/' . $lid . '/check' );
			t( 'Comprobación guarda el resumen de 30 días', 200 === $chk->get_status() && isset( $chk->get_data()['result']['overview']['sessions'] ), wp_json_encode( $chk->get_data() ) );
			t( 'Panel del cliente con 1 sitio conectado', 1 === rest( 'GET', '/dataviewer/overview', array( 'client_id' => $cl ) )->get_data()['totals']['connected'] );
			if ( $on( 'reports' ) ) {
				$res = \BXC\Reports\Sources::fetch( 'dataviewer.traffic', array( 'client_id' => $cl, 'from' => gmdate( 'Y-m-d', time() - 6 * DAY_IN_SECONDS ), 'to' => gmdate( 'Y-m-d' ), 'prev_from' => '', 'prev_to' => '', 'days' => 7, 'compare' => false, 'user_id' => $admin->ID ) );
				t( 'Fuente de REPORTS «dataviewer.traffic» sobre STATS', 'unavailable' !== $res['status'] && 'sessions' === ( $res['kpis'][0]['key'] ?? '' ), wp_json_encode( $res ) );
			}
			\BXC\DataViewer\Module::type()->delete( $lid, array( 'force' => true ) );
		}
	}
}
section( '5. Informes (paso 4)' );
if ( $on( 'reports' ) ) {
	$rp = rest( 'POST', '/reports/items', array(), array( 'title' => "Informe cruce $run", 'report_type' => 'campaign', 'client_id' => $cl ) )->get_data();
	t( 'Informe «Campañas UTM» creado con secciones de varios módulos', ! empty( $rp['id'] ) && count( array_unique( array_map( static fn( $x ) => strtok( (string) ( $x['source'] ?? '' ), '.' ), array_filter( $rp['sections'], static fn( $x ) => 'data' === $x['type'] ) ) ) ) >= 3 );
	$ev = 0;
	add_action( 'bxc_event', $evl = static function ( $name ) use ( &$ev ) { $ev += 'report.generated' === $name ? 1 : 0; } );
	$g = rest( 'POST', '/reports/items/' . $rp['id'] . '/generate', array( 'mode' => 'inline' ) );
	remove_action( 'bxc_event', $evl );
	t( 'Generación con datos de todos los módulos activos → PDF', 201 === $g->get_status() && $g->get_data()['version']['has_pdf'], wp_json_encode( $g->get_data() ) );
	t( 'Evento global report.generated', 1 === $ev );
	$d = rest( 'GET', '/dashboard' )->get_data();
	t( 'Indicador "Informes (30 días)" en el dashboard global', in_array( 'reports_latest', array_column( $d['indicators'] ?? array(), 'key' ), true ) || isset( ( $d['indicators'] ?? array() )['reports_latest'] ) );
	rest( 'DELETE', '/reports/items/' . $rp['id'] );
	t( 'Al eliminar el informe se eliminan sus versiones', 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}bxc_report_versions WHERE report_id = %d", $rp['id'] ) ) );
}
bxc_core_service( 'clients' )->delete( $cl );
done();
