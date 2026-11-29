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
echo 'Módulos activos: ' . implode( ', ', array_filter( array( 'campaigns', 'assets', 'tasks', 'url', 'qr', 'qrcard', 'emms', 'timeup', 'dataviewer', 'reports' ), $on ) ) . "\n";
$cl = bxc_core_service( 'clients' )->create( array( 'trade_name' => "Cliente X $run" ) );
$cl = is_array( $cl ) ? (int) $cl['id'] : (int) $cl;

section( '1. Campaña como eje: herencia de UTM y agrupación' );
if ( $on( 'campaigns' ) ) {
	$camp = rest( 'POST', '/campaigns/items', array(), array( 'name' => "Cruce $run", 'client_id' => $cl, 'utm_defaults' => array( 'utm_source' => 'suite', 'utm_medium' => 'mixto', 'utm_campaign' => 'cruce' ) ) )->get_data();
	t( 'Campaña creada', ! empty( $camp['id'] ), wp_json_encode( $camp ) );
	$made = array();
	if ( $on( 'url' ) ) {
		$u = rest( 'POST', '/url/items', array(), array( 'name' => "URL $run", 'original_url' => 'https://example.com/a', 'campaign_id' => $camp['id'] ) )->get_data();
		t( 'URL hereda UTM de campaña', str_contains( $u['final_url'], 'utm_source=suite' ) && str_contains( $u['final_url'], 'utm_campaign=cruce' ), $u['final_url'] );
		$made['url'] = $u;
	}
	if ( $on( 'qr' ) ) {
		$q = rest( 'POST', '/qr/items', array(), array( 'name' => "QR $run", 'content_type' => 'url', 'destination' => 'https://example.com/q', 'campaign_id' => $camp['id'], 'utm' => array( 'utm_medium' => 'qr' ) ) )->get_data();
		t( 'QR hereda UTM de campaña (UTM propia prevalece)', str_contains( $q['data'], 'utm_source=suite' ) && str_contains( $q['data'], 'utm_medium=qr' ), $q['data'] ?? '' );
		$made['qr'] = $q;
	}
	if ( $on( 'emms' ) ) {
		$e = rest( 'POST', '/emms/items', array(), array( 'name' => "Mail $run", 'subject' => 's', 'general_url' => 'https://example.com/m', 'campaign_id' => $camp['id'], 'design' => array( 'rows' => array( array( 'columns' => array( array( 'width' => 100, 'blocks' => array( array( 'type' => 'button', 'text' => 'Ir' ) ) ) ) ) ) ) ) )->get_data();
		t( 'Emailing hereda UTM de campaña en URL general y botón', str_contains( $e['final_url'], 'utm_source=suite' ) && str_contains( bxc_core_service( 'emms.service' )->html( $e['id'] ), 'utm_campaign=cruce' ) );
		$made['emms'] = $e;
	}
	$d = rest( 'GET', '/campaigns/items/' . $camp['id'] . '/dashboard' )->get_data();
	foreach ( array_keys( $made ) as $m ) {
		$g = array_values( array_filter( $d['groups'], static fn( $x ) => $m === $x['module'] ) )[0] ?? null;
		t( "Dashboard de campaña agrupa $m", $g && 1 === $g['total'], wp_json_encode( $g ) );
	}
	if ( $on( 'url' ) && $on( 'qr' ) ) {
		$qr2 = rest( 'POST', '/qr/items', array(), array( 'name' => "QR de URL $run", 'content_type' => 'url_record', 'url_id' => $made['url']['id'] ) )->get_data();
		rest( 'PUT', '/url/items/' . $made['url']['id'], array(), array( 'original_url' => 'https://example.com/b' ) );
		$qr2b = rest( 'GET', '/qr/items/' . $qr2['id'] )->get_data();
		t( 'QR ligado a URL se actualiza al cambiar la URL', str_starts_with( $qr2b['data'], 'https://example.com/b?' ) && 'valid' === $qr2b['validation']['state'], $qr2b['data'] );
		rest( 'DELETE', '/url/items/' . $made['url']['id'] );
		$qr2c = rest( 'GET', '/qr/items/' . $qr2['id'] )->get_data();
		t( 'Al eliminar la URL, el QR conserva el destino como URL directa', 'url' === $qr2c['content_type'] && str_starts_with( $qr2c['data'], 'https://example.com/b' ) );
	}
	if ( $on( 'tasks' ) && $on( 'emms' ) ) {
		$tk = rest( 'POST', '/tasks/items', array(), array( 'title' => "Revisar emailing $run", 'origin_module' => 'emms', 'origin_id' => $made['emms']['id'], 'campaign_id' => $camp['id'] ) );
		$tkd = $tk->get_data();
		t( 'Tarea con origen en un emailing', 201 === $tk->get_status() && 'emms' === ( $tkd['origin']['module'] ?? $tkd['origin_module'] ?? '' ), wp_json_encode( $tkd['origin'] ?? $tkd ) );
		$d2 = rest( 'GET', '/campaigns/items/' . $camp['id'] . '/dashboard' )->get_data();
		t( 'Dashboard de campaña cuenta la tarea', ( $d2['tasks']['total'] ?? 0 ) >= 1, wp_json_encode( $d2['tasks'] ?? null ) );
	}
} else {
	echo "  (CAMPAIGNS inactivo: sección omitida)\n";
}

section( '2. Recursos compartidos (ASSETS)' );
if ( $on( 'assets' ) ) {
	$as  = bxc_core_service( 'assets.service' );
	$aid = $as->import_contents( $mkpng( 300, 150 ), "compartido-$run.png", array( 'shared' => true ) );
	$users = array();
	if ( $on( 'emms' ) ) {
		$users['emms'] = rest( 'POST', '/emms/items', array(), array( 'name' => "Con imagen $run", 'design' => array( 'rows' => array( array( 'columns' => array( array( 'width' => 100, 'blocks' => array( array( 'type' => 'image', 'asset_id' => $aid, 'alt' => 'x' ) ) ) ) ) ) ) ) )->get_data()['id'];
	}
	if ( $on( 'qr' ) ) {
		$users['qr'] = rest( 'POST', '/qr/items', array(), array( 'name' => "QR logo $run", 'destination' => 'https://example.com', 'style' => array( 'logo_asset_id' => $aid ) ) )->get_data()['id'];
	}
	if ( $on( 'tasks' ) ) {
		$tid           = rest( 'POST', '/tasks/items', array(), array( 'title' => "Tarea recurso $run" ) )->get_data()['id'];
		$users['tasks'] = $tid;
		rest( 'POST', '/tasks/items/' . $tid . '/attachments', array( 'asset_id' => $aid ) );
	}
	$usage = array_column( (array) ( rest( 'GET', '/assets/items/' . $aid . '/usage' )->get_data()['usage'] ?? array() ), 'module' );
	t( 'Un recurso registra el uso de cada módulo', ! array_diff( array_keys( $users ), $usage ), wp_json_encode( $usage ) );
	if ( $users ) {
		$del = rest( 'DELETE', '/assets/items/' . $aid );
		t( 'Eliminar recurso en uso → 409 con detalle', 409 === $del->get_status() );
	}
	foreach ( $users as $m => $id ) {
		rest( 'DELETE', "/$m/items/$id" );
	}
	t( 'Eliminar los registros libera todos los usos', array() === (array) ( rest( 'GET', '/assets/items/' . $aid . '/usage' )->get_data()['usage'] ?? array() ) );
	t( 'Recurso sin uso se elimina → 200', 200 === rest( 'DELETE', '/assets/items/' . $aid )->get_status() );
} else {
	echo "  (ASSETS inactivo: comprobando alternativas sin biblioteca)\n";
	if ( $on( 'tasks' ) ) {
		$tid = rest( 'POST', '/tasks/items', array(), array( 'title' => "Adjunto sin ASSETS $run" ) )->get_data()['id'];
		t( 'Adjuntar recurso sin ASSETS → 400', 400 === rest( 'POST', '/tasks/items/' . $tid . '/attachments', array( 'asset_id' => 5 ) )->get_status() );
		$tmp = wp_tempnam( 'a.txt' );
		file_put_contents( $tmp, 'contenido del adjunto' );
		add_filter( 'bxc_tasks_allow_local_upload', '__return_true' );
		$req = new WP_REST_Request( 'POST', '/bxc/v1/tasks/items/' . $tid . '/attachments' );
		$req->set_file_params( array( 'file' => array( 'name' => 'nota.txt', 'tmp_name' => $tmp, 'error' => 0, 'size' => 21 ) ) );
		$res = rest_do_request( $req );
		remove_filter( 'bxc_tasks_allow_local_upload', '__return_true' );
		$att = $res->get_data();
		t( 'Adjunto sin ASSETS: se guarda en el Media Manager privado', 201 === $res->get_status() && 'media' === ( $att[0]['type'] ?? '' ), wp_json_encode( $att ) );
		$mid  = (int) ( $att[0]['id'] ?? 0 );
		$path = bxc_core_service( 'media' )->path( $mid );
		t( 'Archivo privado (carpeta bxc-agency con acceso denegado)', $path && is_readable( $path ) && str_contains( $path, '/bxc-agency/' ) && file_exists( wp_upload_dir( null, false )['basedir'] . '/bxc-agency/.htaccess' ), (string) $path );
		$after = rest( 'DELETE', '/tasks/items/' . $tid . '/attachments/media/' . $mid )->get_data();
		t( 'Quitar adjunto elimina el archivo', array() === $after && ! bxc_core_service( 'media' )->get( $mid ) );
	}
	if ( $on( 'emms' ) ) {
		$e = rest( 'POST', '/emms/items', array(), array( 'name' => "Sin ASSETS $run", 'design' => array( 'rows' => array( array( 'columns' => array( array( 'width' => 100, 'blocks' => array( array( 'type' => 'image', 'asset_id' => 99999, 'src' => 'https://cdn.example.com/x.png', 'alt' => 'x' ) ) ) ) ) ) ) ) );
		t( 'EMMS sin ASSETS usa la URL de imagen indicada', 201 === $e->get_status() && str_contains( bxc_core_service( 'emms.service' )->html( $e->get_data()['id'] ), 'https://cdn.example.com/x.png' ) );
	}
	if ( $on( 'qr' ) ) {
		t( 'QR sin ASSETS: logotipo de biblioteca → 400', 400 === rest( 'POST', '/qr/items', array(), array( 'name' => 'x', 'destination' => 'https://example.com', 'style' => array( 'logo_asset_id' => 5 ) ) )->get_status() );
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
foreach ( array( 'campaigns', 'assets', 'tasks', 'url', 'qr', 'qrcard', 'emms', 'timeup', 'dataviewer', 'reports' ) as $m ) {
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
	$camp2 = $on( 'campaigns' ) ? (int) rest( 'POST', '/campaigns/items', array(), array( 'name' => "Mon $run", 'client_id' => $cl ) )->get_data()['id'] : 0;
	$mon   = rest( 'POST', '/timeup/items', array(), array( 'name' => "Caído $run", 'url' => 'http://127.0.0.1:8091/', 'client_id' => $cl, 'campaign_id' => $camp2, 'config' => array( 'confirm_after' => 1 ) ) )->get_data();
	t( 'Monitor vinculado a cliente y campaña', $cl === (int) $mon['client_id'] && $camp2 === (int) $mon['campaign_id'] );
	bxc_core_service( 'timeup.service' )->run( (int) $mon['id'], true );
	$sm = bxc_core_service( 'summary' )->module_summary( 'timeup' );
	t( 'Sitio caído cuenta en el indicador global', ( $sm['metrics']['monitors_down'] ?? 0 ) >= 1 );
	$inc = rest( 'GET', '/timeup/incidents', array( 'monitor_id' => $mon['id'] ) )->get_data();
	$iid = (int) ( $inc['items'][0]['id'] ?? 0 );
	t( 'Incidente abierto', $iid > 0, wp_json_encode( $inc ) );
	if ( $on( 'tasks' ) && $iid ) {
		$tk = rest( 'POST', '/timeup/incidents/' . $iid . '/task' )->get_data();
		$task = bxc_core_service( 'tasks.service' )->get( (int) ( $tk['task_id'] ?? 0 ) );
		t( 'Incidente → tarea en TASKS con cliente, campaña y origen', $task && $cl === (int) $task['client_id'] && $camp2 === (int) $task['campaign_id'] && 'timeup' === $task['origin_module'], wp_json_encode( $tk ) );
		if ( $task ) {
			bxc_core_service( 'tasks.service' )->delete( (int) $task['id'] );
		}
	}
	$d = rest( 'GET', '/dashboard' )->get_data();
	t( 'Indicador "Sitios caídos" en el dashboard global', in_array( 'monitors_down', array_column( $d['indicators'] ?? array(), 'key' ), true ) || isset( ( $d['indicators'] ?? array() )['monitors_down'] ) );
	\BXC\Timeup\Module::type()->delete( (int) $mon['id'], array( 'force' => true ) );
	if ( $camp2 ) {
		rest( 'DELETE', '/campaigns/items/' . $camp2, array( 'force' => true ) );
	}
	remove_filter( 'bxc_core_http_allowed_private', $tp );
}
if ( $on( 'dataviewer' ) ) {
	$d = rest( 'GET', '/dashboard' )->get_data();
	t( 'Indicador "Formularios (30 d)" en el dashboard global', in_array( 'dataviewer_forms_30d', array_column( $d['indicators'] ?? array(), 'key' ), true ) || isset( ( $d['indicators'] ?? array() )['dataviewer_forms_30d'] ) );
	t( 'DATA-VIEWER filtra el panel por cliente', 200 === rest( 'GET', '/dataviewer/overview', array( 'client_id' => $cl ) )->get_status() && 0 === rest( 'GET', '/dataviewer/overview', array( 'client_id' => $cl ) )->get_data()['kpis']['sites'] );
}
section( '5. Informes (paso 4)' );
if ( $on( 'reports' ) ) {
	$camp3 = $on( 'campaigns' ) ? (int) rest( 'POST', '/campaigns/items', array(), array( 'name' => "Informe cruce $run", 'client_id' => $cl ) )->get_data()['id'] : 0;
	$rp    = rest( 'POST', '/reports/items', array(), array( 'title' => "Informe cruce $run", 'report_type' => 'campaign', 'client_id' => $cl, 'campaign_id' => $camp3 ) )->get_data();
	t( 'Informe de campaña creado con secciones de varios módulos', ! empty( $rp['id'] ) && count( array_unique( array_map( static fn( $x ) => strtok( (string) ( $x['source'] ?? '' ), '.' ), array_filter( $rp['sections'], static fn( $x ) => 'data' === $x['type'] ) ) ) ) >= 3 );
	$ev = 0;
	add_action( 'bxc_event', $evl = static function ( $name ) use ( &$ev ) { $ev += 'report.generated' === $name ? 1 : 0; } );
	$g = rest( 'POST', '/reports/items/' . $rp['id'] . '/generate', array( 'mode' => 'inline' ) );
	remove_action( 'bxc_event', $evl );
	t( 'Generación con datos de todos los módulos activos → PDF', 201 === $g->get_status() && $g->get_data()['version']['has_pdf'], wp_json_encode( $g->get_data() ) );
	t( 'Evento global report.generated', 1 === $ev );
	if ( $camp3 ) {
		$dg = rest( 'GET', '/campaigns/items/' . $camp3 . '/dashboard' )->get_data();
		t( 'El panel de la campaña lista el informe', (bool) array_filter( $dg['groups'], static fn( $g ) => 'reports' === $g['module'] && $g['total'] >= 1 ) );
	}
	$d = rest( 'GET', '/dashboard' )->get_data();
	t( 'Indicador "Informes (30 días)" en el dashboard global', in_array( 'reports_latest', array_column( $d['indicators'] ?? array(), 'key' ), true ) || isset( ( $d['indicators'] ?? array() )['reports_latest'] ) );
	rest( 'DELETE', '/reports/items/' . $rp['id'] );
	t( 'Al eliminar el informe se eliminan sus versiones', 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}bxc_report_versions WHERE report_id = %d", $rp['id'] ) ) );
	if ( $camp3 ) {
		rest( 'DELETE', '/campaigns/items/' . $camp3, array( 'force' => true ) );
	}
}
bxc_core_service( 'clients' )->delete( $cl );
done();
