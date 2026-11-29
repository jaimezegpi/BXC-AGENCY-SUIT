<?php
/** Pruebas de integración de BXC CAMPAIGNS. Ejecutar: wp eval-file wp-content/plugins/bxc-agency-campaigns/tests/integration.php (requiere el mu-plugin de prueba del Core). */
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

section( '1. Registro del módulo' );
$reg = bxc_core()->modules();
t( 'Módulo campaigns activo', $reg->is_active( 'campaigns' ) );
t( 'Capacidades concedidas a administrator y developer', get_role( 'administrator' )->has_cap( 'bxc_campaigns_edit' ) && get_role( 'developer' )->has_cap( 'bxc_campaigns_view' ) );
t( 'Servicio campaigns.service disponible', bxc_core_service( 'campaigns.service' ) instanceof BXC\Campaigns\Service );

section( '2. Crear y validar campañas' );
$cl = rest( 'POST', '/clients', array(), array( 'trade_name' => "Cliente Camp $run" ) )->get_data()['id'];
$r  = rest( 'POST', '/campaigns/items', array(), array( 'name' => "Lanzamiento $run", 'client_id' => $cl, 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'budget' => 1500000, 'currency' => 'clp', 'tags' => 'verano, ventas', 'objectives' => "Ventas\nLeads", 'utm_defaults' => array( 'utm_source' => 'Newsletter', 'utm_medium' => 'Email' ) ) );
$c  = $r->get_data();
t( 'Crear campaña → 201', 201 === $r->get_status(), wp_json_encode( $c ) );
t( 'Identificador automático CMP-AAAA-NNNN', (bool) preg_match( '/^CMP-\d{4}-\d{4}$/', $c['code'] ?? '' ) );
t( 'Estado por defecto planificada', 'planned' === $c['status'] );
t( 'Moneda normalizada', 'CLP' === $c['currency'] );
t( 'UTM normalizada y utm_campaign derivada del nombre', 'newsletter' === $c['utm_defaults']['utm_source'] && 'email' === $c['utm_defaults']['utm_medium'] && str_starts_with( $c['utm_defaults']['utm_campaign'], 'lanzamiento' ) );
t( 'Asociada al cliente (relación)', (bool) bxc_core_service( 'relations' )->find( 'campaigns', $c['id'], 'clients', $cl, 'client' ) );
t( 'Fin antes de inicio rechazado', 400 === rest( 'POST', '/campaigns/items', array(), array( 'name' => 'x', 'start_date' => '2026-12-10', 'end_date' => '2026-12-01' ) )->get_status() );
t( 'Presupuesto negativo rechazado', 400 === rest( 'POST', '/campaigns/items', array(), array( 'name' => 'x', 'budget' => -1 ) )->get_status() );
t( 'Responsable sin acceso rechazado', 400 === rest( 'POST', '/campaigns/items', array(), array( 'name' => 'x', 'owner_id' => $sub_id ) )->get_status() );
t( 'Identificador duplicado rechazado', 400 === rest( 'POST', '/campaigns/items', array(), array( 'name' => 'x', 'code' => $c['code'] ) )->get_status() );
$c2 = rest( 'POST', '/campaigns/items', array(), array( 'name' => "Otra $run", 'code' => "my code-$run" ) )->get_data();
t( 'Identificador manual saneado', strtoupper( "MYCODE-$run" ) === $c2['code'] );
t( 'Nombre obligatorio', 400 === rest( 'POST', '/campaigns/items', array(), array( 'name' => '' ) )->get_status() );

section( '3. Editar, estados y notificaciones' );
$nc_before = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}bxc_notifications WHERE user_id = %d AND module = 'campaigns'", $dev_id ) );
$u = rest( 'PUT', '/campaigns/items/' . $c['id'], array(), array( 'owner_id' => $dev_id, 'status' => 'active' ) );
t( 'Asignar responsable y activar', 200 === $u->get_status() && 'active' === $u->get_data()['status'] );
t( 'Responsable notificado', (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}bxc_notifications WHERE user_id = %d AND module = 'campaigns'", $dev_id ) ) > $nc_before );
$fin = 0;
bxc_core_service( 'events' )->on( 'campaign.finished', function () use ( &$fin ) { $fin++; } );
rest( 'PUT', '/campaigns/items/' . $c['id'], array(), array( 'status' => 'finished' ) );
rest( 'PUT', '/campaigns/items/' . $c['id'], array(), array( 'notes' => 'cerrada' ) );
t( 'Evento campaign.finished emitido una sola vez', 1 === $fin, "fin=$fin" );
rest( 'PUT', '/campaigns/items/' . $c['id'], array(), array( 'status' => 'active' ) );
t( 'Código se conserva al editar', $c['code'] === rest( 'GET', '/campaigns/items/' . $c['id'] )->get_data()['code'] );
t( 'Filtro por cliente', 1 === (int) rest( 'GET', '/campaigns/items', array( 'client_id' => $cl ) )->get_data()['total'] );
t( 'Búsqueda por identificador', 1 === (int) rest( 'GET', '/campaigns/items', array( 'search' => $c['code'] ) )->get_data()['total'] );
t( 'Búsqueda por etiqueta', rest( 'GET', '/campaigns/items', array( 'search' => 'verano' ) )->get_data()['total'] >= 1 );

section( '4. Asociación de recursos y dashboard' );
$l1 = rest( 'POST', '/campaigns/items/' . $c['id'] . '/links', array(), array( 'module' => 'testmod', 'record_id' => 501 ) );
t( 'Asociar registro de otro módulo → 201', 201 === $l1->get_status(), wp_json_encode( $l1->get_data() ) );
rest( 'POST', '/campaigns/items/' . $c['id'] . '/links', array(), array( 'module' => 'testmod', 'record_id' => 502 ) );
t( 'Asociación repetida no duplica', $l1->get_data()['relation_id'] === rest( 'POST', '/campaigns/items/' . $c['id'] . '/links', array(), array( 'module' => 'testmod', 'record_id' => 501 ) )->get_data()['relation_id'] );
t( 'Módulo inexistente rechazado', 403 === rest( 'POST', '/campaigns/items/' . $c['id'] . '/links', array(), array( 'module' => 'nomodule', 'record_id' => 1 ) )->get_status() );
t( 'Módulo con dependencia ausente rechazado', 403 === rest( 'POST', '/campaigns/items/' . $c['id'] . '/links', array(), array( 'module' => 'testorphan', 'record_id' => 1 ) )->get_status() );
$d = rest( 'GET', '/campaigns/items/' . $c['id'] . '/dashboard' )->get_data();
$g = array_values( array_filter( $d['groups'], fn( $x ) => 'testmod' === $x['module'] ) )[0] ?? null;
t( 'Dashboard agrupa por módulo con conteo', $g && 2 === $g['total'] && 2 === count( $g['items'] ) );
t( 'Registros hidratados por el resolver del módulo', $g && str_starts_with( $g['items'][0]['record']['title'], 'Registro de prueba #' ) );
t( 'Clientes no aparecen como grupo', ! array_filter( $d['groups'], fn( $x ) => 'clients' === $x['module'] ) );
t( 'Módulos no instalados omitidos', ! array_filter( $d['groups'], fn( $x ) => ! bxc_core()->modules()->is_active( $x['module'] ) ) );
t( 'Timeline con hitos, cambios y recursos', (bool) array_filter( $d['timeline'], fn( $x ) => 'milestone' === $x['type'] ) && (bool) array_filter( $d['timeline'], fn( $x ) => 'change' === $x['type'] ) && (bool) array_filter( $d['timeline'], fn( $x ) => 'resource' === $x['type'] ) );
t( 'Timeline ordenado descendente', $d['timeline'] === ( function ( $tl ) { usort( $tl, fn( $a, $b ) => strcmp( $b['date'], $a['date'] ) ); return $tl; } )( $d['timeline'] ) );
t( 'Dashboard incluye responsable y cliente', '' !== $d['campaign']['owner_name'] && "Cliente Camp $run" === $d['campaign']['client_name'] );
t( 'Tareas: null sin módulo TASKS', $reg->is_active( 'tasks' ) || null === $d['tasks'] );
t( 'Cliente ve la campaña entre sus recursos', (bool) array_filter( rest( 'GET', '/clients/' . $cl . '/resources' )->get_data()['items'] ?? array(), fn( $x ) => 'campaigns' === $x['module'] ) );
t( 'Quitar asociación ajena → 404', 404 === rest( 'DELETE', '/campaigns/items/' . $c2['id'] . '/links/' . $l1->get_data()['relation_id'] )->get_status() );
t( 'Quitar asociación', 200 === rest( 'DELETE', '/campaigns/items/' . $c['id'] . '/links/' . $l1->get_data()['relation_id'] )->get_status() );
t( 'Conteo actualizado tras quitar', 1 === (int) ( bxc_core_service( 'relations' )->count_by_module( 'campaigns', $c['id'] )['testmod'] ?? 0 ) );

section( '5. Herencia UTM (servicio)' );
$svc = bxc_core_service( 'campaigns.service' );
$utm = rest( 'GET', '/campaigns/items/' . $c['id'] . '/utm' )->get_data();
t( 'UTM por defecto expuestas', 'newsletter' === $utm['utm_source'] );
t( 'Servicio attach() idempotente', $svc->attach( $c['id'], 'testmod', 777, 'campaign' ) === $svc->attach( $c['id'], 'testmod', 777, 'campaign' ) );
t( 'Registro con campaign_id se vincula a la campaña (Core RecordType)', ( function () use ( $c, $run ) {
	$id = BXC_Test_Records::type()->create( array( 'name' => "RC $run", 'campaign_id' => $c['id'] ) );
	$ok = is_int( $id ) && (bool) bxc_core_service( 'relations' )->find( 'testdep', $id, 'campaigns', $c['id'], 'campaign' );
	is_int( $id ) && wp_delete_post( $id, true );
	return $ok;
} )() );
t( 'campaign_id inexistente rechazado en otros módulos', is_wp_error( BXC_Test_Records::type()->create( array( 'name' => 'x', 'campaign_id' => $cl ) ) ) );

section( '6. Duplicar, permisos, dashboard global y eliminación' );
$dup = rest( 'POST', '/campaigns/items/' . $c['id'] . '/duplicate' )->get_data();
t( 'Duplicado con nuevo identificador', $dup['id'] !== $c['id'] && $dup['code'] !== $c['code'] && (bool) preg_match( '/^CMP-/', $dup['code'] ) );
t( 'Historial disponible', rest( 'GET', '/campaigns/items/' . $c['id'] . '/history' )->get_data()['total'] >= 3 );
$sum = rest( 'GET', '/dashboard' )->get_data();
$ca  = array_values( array_filter( $sum['indicators'], fn( $i ) => 'campaigns_active' === $i['key'] ) )[0] ?? array();
t( 'Indicador global "campañas activas" disponible', ! empty( $ca['available'] ) && (int) $ca['value'] >= 1 );
wp_set_current_user( $sub_id );
t( 'Suscriptor → 403', 403 === rest( 'GET', '/campaigns/items' )->get_status() );
wp_set_current_user( $dev_id );
t( 'Developer puede listar', 200 === rest( 'GET', '/campaigns/items' )->get_status() );
$dev = new WP_User( $dev_id );
$dev->add_cap( 'bxc_campaigns_delete', false );
wp_set_current_user( 0 );
wp_set_current_user( $dev_id );
t( 'Sin capacidad de eliminar → 403', 403 === rest( 'DELETE', '/campaigns/items/' . $dup['id'] )->get_status() );
$dev->remove_cap( 'bxc_campaigns_delete' );
wp_set_current_user( $admin->ID );
t( 'Eliminar campaña', 200 === rest( 'DELETE', '/campaigns/items/' . $dup['id'] )->get_status() );
t( 'Relaciones de la campaña eliminada limpiadas', array() === bxc_core_service( 'relations' )->count_by_module( 'campaigns', $dup['id'] ) );

foreach ( array( $c['id'], $c2['id'] ) as $x ) {
	rest( 'DELETE', '/campaigns/items/' . $x );
}
wp_delete_post( $cl, true );
done();
