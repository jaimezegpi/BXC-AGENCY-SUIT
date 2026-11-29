<?php
/** Pruebas de integración de BXC TASKS. Ejecutar: wp eval-file wp-content/plugins/bxc-agency-tasks/tests/integration.php (requiere el mu-plugin de prueba del Core). */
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

section( '1. Instalación y registro' );
$reg = bxc_core()->modules();
t( 'Módulo tasks activo', $reg->is_active( 'tasks' ) );
foreach ( array( 'bxc_tasks', 'bxc_task_users', 'bxc_task_deps', 'bxc_task_comments' ) as $tb ) {
	t( "Tabla {$wpdb->prefix}$tb", $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . $tb ) ) === $wpdb->prefix . $tb );
}
t( 'Migración idempotente', ( function () { BXC\Tasks\Installer::install(); return 1 === (int) get_option( 'bxc_tasks_db_version' ); } )() );
t( 'Capacidades concedidas', get_role( 'developer' )->has_cap( 'bxc_tasks_edit' ) );
$svc = bxc_core_service( 'tasks.service' );
t( 'Servicio tasks.service', $svc instanceof BXC\Tasks\Service );
t( 'Tarea recurrente de recordatorios programada', ! function_exists( 'as_has_scheduled_action' ) || as_has_scheduled_action( 'bxc_core_job', array( array( 'job' => 'tasks.reminders', 'args' => array(), 'attempt' => 1 ) ), 'bxc-agency' ) || ( do_action( 'action_scheduler_init' ) || as_has_scheduled_action( 'bxc_core_job', array( array( 'job' => 'tasks.reminders', 'args' => array(), 'attempt' => 1 ) ), 'bxc-agency' ) ) );

section( '2. Crear y validar' );
$cl    = rest( 'POST', '/clients', array(), array( 'trade_name' => "Cliente Tareas $run" ) )->get_data()['id'];
$camp  = $reg->is_active( 'campaigns' ) ? rest( 'POST', '/campaigns/items', array(), array( 'name' => "Camp Tareas $run" ) )->get_data()['id'] : 0;
$nb    = fn( $uid ) => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}bxc_notifications WHERE user_id = %d AND module = 'tasks'", $uid ) );
$n0    = $nb( $dev_id );
$today = BXC\Tasks\Service::today();
$r     = rest( 'POST', '/tasks/items', array(), array( 'title' => "Diseñar banner $run", 'description' => '<script>x</script>Detalle <strong>importante</strong>', 'priority' => 'high', 'owner_id' => $dev_id, 'collaborators' => array( $admin->ID, $sub_id ), 'client_id' => $cl, 'campaign_id' => $camp, 'start_date' => $today, 'due_date' => gmdate( 'Y-m-d', strtotime( $today . ' +3 days' ) ), 'tags' => 'diseño, urgente, diseño', 'project' => 'Web' ) );
$T     = $r->get_data();
t( 'Crear tarea → 201', 201 === $r->get_status(), wp_json_encode( $T ) );
t( 'Descripción saneada (sin script, conserva formato)', ! str_contains( $T['description'], '<script' ) && str_contains( $T['description'], '<strong>' ) );
t( 'Etiquetas deduplicadas', array( 'diseño', 'urgente' ) === $T['tags'] );
t( 'Colaborador sin acceso descartado', array( $admin->ID ) === $T['collaborators'] );
t( 'Responsable notificado de la asignación', $nb( $dev_id ) > $n0 );
t( 'Relaciones con cliente' . ( $camp ? ' y campaña' : '' ), (bool) bxc_core_service( 'relations' )->find( 'tasks', $T['id'], 'clients', $cl, 'client' ) && ( ! $camp || bxc_core_service( 'relations' )->find( 'tasks', $T['id'], 'campaigns', $camp, 'campaign' ) ) );
t( 'Nombre obligatorio', 400 === rest( 'POST', '/tasks/items', array(), array( 'title' => '' ) )->get_status() );
t( 'Estado inválido', 400 === rest( 'POST', '/tasks/items', array(), array( 'title' => 'x', 'status' => 'nope' ) )->get_status() );
t( 'Prioridad inválida', 400 === rest( 'POST', '/tasks/items', array(), array( 'title' => 'x', 'priority' => 'max' ) )->get_status() );
t( 'Vencimiento antes del inicio', 400 === rest( 'POST', '/tasks/items', array(), array( 'title' => 'x', 'start_date' => '2026-12-10', 'due_date' => '2026-12-01' ) )->get_status() );
t( 'Fecha imposible descartada', null === rest( 'POST', '/tasks/items', array(), array( 'title' => "Fecha $run", 'due_date' => '2026-02-31' ) )->get_data()['due_date'] );
t( 'Responsable sin acceso rechazado', 400 === rest( 'POST', '/tasks/items', array(), array( 'title' => 'x', 'owner_id' => $sub_id ) )->get_status() );
t( 'Cliente inexistente rechazado', 400 === rest( 'POST', '/tasks/items', array(), array( 'title' => 'x', 'client_id' => 999999 ) )->get_status() );
t( 'Módulo de origen no registrado', 400 === rest( 'POST', '/tasks/items', array(), array( 'title' => 'x', 'origin_module' => 'nomodule', 'origin_id' => 1 ) )->get_status() );

section( '3. Subtareas y dependencias' );
$s1 = rest( 'POST', '/tasks/items', array(), array( 'title' => "Boceto $run", 'parent_id' => $T['id'] ) )->get_data();
$s2 = rest( 'POST', '/tasks/items', array(), array( 'title' => "Revisión $run", 'parent_id' => $T['id'] ) )->get_data();
t( 'Subtarea hereda cliente de la principal', $cl === $s1['client_id'] );
t( 'Solo un nivel de subtareas', 400 === rest( 'POST', '/tasks/items', array(), array( 'title' => 'x', 'parent_id' => $s1['id'] ) )->get_status() );
t( 'Ficha incluye subtareas', 2 === count( rest( 'GET', '/tasks/items/' . $T['id'] )->get_data()['subtasks'] ) );
t( 'Listado raíz excluye subtareas', ! in_array( $s1['id'], wp_list_pluck( rest( 'GET', '/tasks/items', array( 'search' => '' , 'client_id' => $cl ) )->get_data()['items'], 'id' ), true ) );
$fin = rest( 'PUT', '/tasks/items/' . $T['id'], array(), array( 'status' => 'done' ) );
t( 'No se finaliza con subtareas abiertas (409)', 409 === $fin->get_status() && 'bxc_open_subtasks' === $fin->get_data()['code'] );
$A = rest( 'POST', '/tasks/items', array(), array( 'title' => "Brief $run", 'owner_id' => $dev_id ) )->get_data();
$Bt = rest( 'POST', '/tasks/items', array(), array( 'title' => "Producción $run", 'owner_id' => $dev_id, 'depends_on' => array( $A['id'] ) ) )->get_data();
t( 'Dependencia al crear', array( $A['id'] ) === wp_list_pluck( $Bt['dependencies'], 'id' ) && 1 === $Bt['blocked_by'] );
t( 'Ciclo de dependencias rechazado', 400 === rest( 'POST', '/tasks/items/' . $A['id'] . '/dependencies', array(), array( 'depends_on' => $Bt['id'] ) )->get_status() );
t( 'Auto-dependencia rechazada', 400 === rest( 'POST', '/tasks/items/' . $A['id'] . '/dependencies', array(), array( 'depends_on' => $A['id'] ) )->get_status() );
$bl = rest( 'PUT', '/tasks/items/' . $Bt['id'], array(), array( 'status' => 'done' ) );
t( 'No se finaliza con dependencias abiertas (409)', 409 === $bl->get_status() && 'bxc_blocked' === $bl->get_data()['code'] );
t( 'Se puede avanzar (en proceso) aunque esté bloqueada', 200 === rest( 'PUT', '/tasks/items/' . $Bt['id'], array(), array( 'status' => 'in_progress' ) )->get_status() );
wp_set_current_user( $admin->ID );
$nd = $nb( $dev_id );
rest( 'PUT', '/tasks/items/' . $A['id'], array(), array( 'status' => 'done' ) );
t( 'Al completar dependencia se notifica desbloqueo', $nb( $dev_id ) > $nd );
t( 'Dependencia satisfecha → se puede finalizar', 200 === rest( 'PUT', '/tasks/items/' . $Bt['id'], array(), array( 'status' => 'done' ) )->get_status() );
$Bd = rest( 'GET', '/tasks/items/' . $Bt['id'] )->get_data();
t( 'Finalizar fija avance 100% y fecha de cierre', 100 === $Bd['progress'] && null !== $Bd['completed_at'] );
t( 'Reabrir limpia fecha de cierre', null === rest( 'PUT', '/tasks/items/' . $Bt['id'], array(), array( 'status' => 'review' ) )->get_data()['completed_at'] );
t( 'Quitar dependencia', array() === rest( 'DELETE', '/tasks/items/' . $Bt['id'] . '/dependencies/' . $A['id'] )->get_data()['dependencies'] );

section( '4. Comentarios, avances, adjuntos' );
$c = rest( 'POST', '/tasks/items/' . $T['id'] . '/comments', array(), array( 'body' => 'Primer comentario @bxc_dev' ) );
t( 'Comentar → 201', 201 === $c->get_status() && 1 === count( $c->get_data() ) );
t( 'Comentario vacío rechazado', 400 === rest( 'POST', '/tasks/items/' . $T['id'] . '/comments', array(), array( 'body' => '  ' ) )->get_status() );
$p = rest( 'POST', '/tasks/items/' . $T['id'] . '/comments', array(), array( 'body' => 'Medio camino', 'kind' => 'progress', 'progress' => 55 ) )->get_data();
$Tp = rest( 'GET', '/tasks/items/' . $T['id'] )->get_data();
t( 'Registro de avance actualiza % y pasa a "en proceso"', 55 === $Tp['progress'] && 'in_progress' === $Tp['status'] );
$cid = $c->get_data()[0]['id'];
wp_set_current_user( $dev_id );
t( 'Otro usuario no edita comentario ajeno', 403 === rest( 'PUT', '/tasks/comments/' . $cid, array(), array( 'body' => 'hack' ) )->get_status() );
wp_set_current_user( $admin->ID );
t( 'Autor edita su comentario', rest( 'PUT', '/tasks/comments/' . $cid, array(), array( 'body' => 'Editado' ) )->get_data()[0]['edited'] );
t( 'Eliminar comentario', 1 === count( rest( 'DELETE', '/tasks/comments/' . $cid )->get_data() ) );
add_filter( 'bxc_tasks_allow_local_upload', '__return_true' );
$tmp = wp_tempnam( 'brief.pdf' ); file_put_contents( $tmp, "%PDF-1.4\n%%EOF" );
$req = new WP_REST_Request( 'POST', '/bxc/v1/tasks/items/' . $T['id'] . '/attachments' );
$req->set_file_params( array( 'file' => array( 'name' => "brief-$run.pdf", 'tmp_name' => $tmp, 'error' => 0, 'size' => 14 ) ) );
$at = rest_do_request( $req );
t( 'Adjuntar archivo (a ASSETS si está activo)', 201 === $at->get_status() && 1 === count( $at->get_data() ) && ( ! $reg->is_active( 'assets' ) || 'asset' === $at->get_data()[0]['type'] ), wp_json_encode( $at->get_data() ) );
$req2 = new WP_REST_Request( 'POST', '/bxc/v1/tasks/items/' . $T['id'] . '/attachments' );
$tmp2 = wp_tempnam( 'x.php' ); file_put_contents( $tmp2, '<?php' );
$req2->set_file_params( array( 'file' => array( 'name' => 'x.php', 'tmp_name' => $tmp2, 'error' => 0, 'size' => 5 ) ) );
t( 'Adjunto ejecutable rechazado', 400 === rest_do_request( $req2 )->get_status() );
remove_filter( 'bxc_tasks_allow_local_upload', '__return_true' );
if ( $reg->is_active( 'assets' ) ) {
	$aid = $at->get_data()[0]['id'];
	$u   = bxc_core_service( 'assets.service' )->usage( $aid );
	t( 'Recurso adjunto registra uso por la tarea', 'tasks' === ( $u[0]['module'] ?? '' ) && $T['id'] === $u[0]['record_id'] && str_contains( $u[0]['title'], 'Diseñar banner' ) );
	t( 'Quitar adjunto libera el recurso', array() === rest( 'DELETE', '/tasks/items/' . $T['id'] . '/attachments/asset/' . $aid )->get_data() && ! bxc_core_service( 'assets.service' )->usage( $aid ) );
	rest( 'DELETE', '/assets/items/' . $aid );
}

section( '5. Origen en otros módulos' );
$o = rest( 'POST', '/tasks/items', array(), array( 'title' => "Revisar registro $run", 'origin_module' => 'testmod', 'origin_id' => 321 ) )->get_data();
t( 'Tarea con origen resuelto por el módulo (sin duplicar datos)', 'testmod' === $o['origin']['module'] && 'Registro de prueba #321' === $o['origin']['title'] && $o['origin']['available'] );
t( 'Relación de origen trazable', (bool) bxc_core_service( 'relations' )->find( 'tasks', $o['id'], 'testmod', 321, 'origin' ) );
t( 'Filtro por origen', 1 === (int) rest( 'GET', '/tasks/items', array( 'origin_module' => 'testmod', 'origin_id' => 321 ) )->get_data()['total'] );
t( 'Stats por origen', 1 === $svc->stats( array( 'origin_module' => 'testmod', 'origin_id' => 321 ) )['pending'] );
$oc = rest( 'POST', '/tasks/items', array(), array( 'title' => "Llamar cliente $run", 'origin_module' => 'clients', 'origin_id' => $cl ) )->get_data();
t( 'Origen cliente', 'clients' === $oc['origin']['module'] && "Cliente Tareas $run" === $oc['origin']['title'] );
if ( $camp ) {
	$cd = rest( 'GET', '/campaigns/items/' . $camp . '/dashboard' )->get_data();
	t( 'Dashboard de campaña muestra estadísticas de tareas', is_array( $cd['tasks'] ) && $cd['tasks']['pending'] >= 1 && (bool) array_filter( $cd['timeline'], fn( $x ) => 'task' === $x['type'] ) );
}

section( '6. Vistas: Kanban, lista, calendario, cronograma' );
$board = rest( 'GET', '/tasks/board', array( 'client_id' => $cl ) )->get_data();
t( 'Kanban: 6 columnas por estado (sin archivadas)', 6 === count( $board['columns'] ) && 'pending' === $board['columns'][0]['key'] );
$col = array_values( array_filter( $board['columns'], fn( $c ) => 'in_progress' === $c['key'] ) )[0];
t( 'Kanban: tarjeta en su columna', in_array( $T['id'], wp_list_pluck( $col['items'], 'id' ), true ) );
$x1 = rest( 'POST', '/tasks/items', array(), array( 'title' => "K1 $run", 'client_id' => $cl ) )->get_data()['id'];
$x2 = rest( 'POST', '/tasks/items', array(), array( 'title' => "K2 $run", 'client_id' => $cl ) )->get_data()['id'];
rest( 'POST', '/tasks/items/' . $x2 . '/move', array(), array( 'status' => 'review', 'order' => array( $x2 ) ) );
rest( 'POST', '/tasks/items/' . $x1 . '/move', array(), array( 'status' => 'review', 'order' => array( $x1, $x2 ) ) );
$rv = array_values( array_filter( rest( 'GET', '/tasks/board', array( 'client_id' => $cl ) )->get_data()['columns'], fn( $c ) => 'review' === $c['key'] ) )[0];
t( 'Kanban: mover entre columnas y reordenar', array( $x1, $x2 ) === array_values( array_intersect( wp_list_pluck( $rv['items'], 'id' ), array( $x1, $x2 ) ) ) );
t( 'Kanban: mover a estado bloqueado → 409', 409 === rest( 'POST', '/tasks/items/' . $T['id'] . '/move', array(), array( 'status' => 'done' ) )->get_status() );
$bo = rest( 'GET', '/tasks/board', array( 'group' => 'owner', 'client_id' => $cl ) )->get_data();
t( 'Kanban por responsable', 'owner' === $bo['group'] && (bool) array_filter( $bo['columns'], fn( $c ) => (string) $dev_id === $c['key'] && $c['total'] >= 1 ) && (bool) array_filter( $bo['columns'], fn( $c ) => '0' === $c['key'] ) );
$rg = rest( 'GET', '/tasks/range', array( 'from' => $today, 'to' => gmdate( 'Y-m-d', strtotime( $today . ' +10 days' ) ), 'client_id' => $cl ) )->get_data();
t( 'Calendario/cronograma: tareas que se solapan con el rango', in_array( $T['id'], wp_list_pluck( $rg['items'], 'id' ), true ) && ! in_array( $x1, wp_list_pluck( $rg['items'], 'id' ), true ) );
t( 'Rango inválido o > 92 días → 400', 400 === rest( 'GET', '/tasks/range', array( 'from' => '2026-01-01', 'to' => '2026-06-01' ) )->get_status() );
t( 'Lista: por responsable', rest( 'GET', '/tasks/items', array( 'owner_id' => $dev_id, 'parent_id' => -1 ) )->get_data()['total'] >= 3 );
t( 'Lista: "mis tareas" incluye colaboraciones', in_array( $T['id'], wp_list_pluck( rest( 'GET', '/tasks/items', array( 'mine' => 1, 'per_page' => 100 ) )->get_data()['items'], 'id' ), true ) );
t( 'Lista: búsqueda por etiqueta', rest( 'GET', '/tasks/items', array( 'search' => 'urgente' ) )->get_data()['total'] >= 1 );
t( 'Lista: por prioridad', in_array( $T['id'], wp_list_pluck( rest( 'GET', '/tasks/items', array( 'priority' => 'high', 'per_page' => 100 ) )->get_data()['items'], 'id' ), true ) );
t( 'Lista: orden por vencimiento (sin fecha al final)', ( function () use ( $cl ) { $d = array_column( rest( 'GET', '/tasks/items', array( 'client_id' => $cl, 'orderby' => 'due' ) )->get_data()['items'], 'due_date' ); $nn = array_filter( $d ); $s = $nn; sort( $s ); return array_values( $nn ) === $s && ( ! in_array( null, $d, true ) || end( $d ) === null ); } )() );

section( '7. Atrasos, indicadores y recordatorios' );
$od = $svc->create( array( 'title' => "Atrasada $run", 'owner_id' => $dev_id, 'due_date' => gmdate( 'Y-m-d', strtotime( $today . ' -2 days' ) ), 'client_id' => $cl ) );
$sn = $svc->create( array( 'title' => "Vence mañana $run", 'owner_id' => $dev_id, 'due_date' => gmdate( 'Y-m-d', strtotime( $today . ' +1 day' ) ), 'client_id' => $cl ) );
$S  = rest( 'GET', '/tasks/stats', array( 'client_id' => $cl ) )->get_data();
t( 'Indicador de atrasadas', 1 === $S['overdue'] );
t( 'Indicadores pendientes/totales coherentes', $S['pending'] >= 5 && $S['total'] === array_sum( $S['by_status'] ) );
t( 'Próximos vencimientos', (bool) array_filter( $S['upcoming'], fn( $u ) => $u['id'] === $sn ) );
t( 'Filtro "atrasadas"', array( $od ) === wp_list_pluck( rest( 'GET', '/tasks/items', array( 'client_id' => $cl, 'overdue' => 1 ) )->get_data()['items'], 'id' ) );
t( 'Marca overdue/due_soon en la tarea', $svc->get( $od )['overdue'] && $svc->get( $sn )['due_soon'] );
$wpdb->query( "UPDATE {$wpdb->prefix}bxc_tasks SET reminded_at = NOW() WHERE reminded_at IS NULL AND id NOT IN ($od, $sn)" );
$n1   = $nb( $dev_id );
$sent = $svc->run_reminders();
t( 'Recordatorios: vence pronto + atrasada', 1 === $sent['due'] && 1 === $sent['overdue'] && $nb( $dev_id ) >= $n1 + 2, wp_json_encode( $sent ) );
t( 'Recordatorios no se repiten', 0 === array_sum( $svc->run_reminders() ) );
// Simula el paso del tiempo: recordado el día previo al vencimiento, que ya pasó.
$wpdb->update( $wpdb->prefix . 'bxc_tasks', array( 'due_date' => gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) ), 'reminded_at' => gmdate( 'Y-m-d 10:00:00', strtotime( $today . ' -2 days' ) ) ), array( 'id' => $sn ) );
t( 'Recordatorio de atraso tras vencer (una vez)', 1 === $svc->run_reminders()['overdue'] && 0 === array_sum( $svc->run_reminders() ) );
bxc_core_service( 'summary' )->invalidate( 'tasks' );
$dash = rest( 'GET', '/dashboard' )->get_data();
$tp   = array_values( array_filter( $dash['indicators'], fn( $i ) => 'tasks_pending' === $i['key'] ) )[0];
$to   = array_values( array_filter( $dash['indicators'], fn( $i ) => 'tasks_overdue' === $i['key'] ) )[0];
t( 'Indicadores globales del dashboard disponibles', $tp['available'] && $to['available'] && (int) $to['value'] >= 2 );

section( '8. Edición, reasignación, duplicado, masivo, historial' );
$n2 = $nb( $admin->ID );
wp_set_current_user( $dev_id );
rest( 'PUT', '/tasks/items/' . $od, array(), array( 'owner_id' => $admin->ID ) );
wp_set_current_user( $admin->ID );
t( 'Reasignar notifica al nuevo responsable', $nb( $admin->ID ) > $n2 );
$up = rest( 'PUT', '/tasks/items/' . $T['id'], array(), array( 'collaborators' => array( $dev_id ) ) )->get_data();
t( 'Cambiar colaboradores', array( $dev_id ) === $up['collaborators'] );
$dup = rest( 'POST', '/tasks/items/' . $T['id'] . '/duplicate' )->get_data();
t( 'Duplicar con subtareas', 'pending' === $dup['status'] && 2 === count( $dup['subtasks'] ) && str_contains( $dup['title'], '(copia)' ) );
$bk = rest( 'POST', '/tasks/bulk', array(), array( 'ids' => array( $x1, $x2 ), 'action' => 'assign', 'owner_id' => $dev_id ) )->get_data();
t( 'Reasignación masiva', 2 === $bk['updated'] && $dev_id === $svc->get( $x1 )['owner_id'] );
$bk2 = rest( 'POST', '/tasks/bulk', array(), array( 'ids' => array( $x1, $T['id'] ), 'action' => 'status', 'status' => 'done' ) )->get_data();
t( 'Cambio de estado masivo informa errores por tarea', 1 === $bk2['updated'] && 1 === count( $bk2['errors'] ) );
rest( 'POST', '/tasks/bulk', array(), array( 'ids' => array( $x2 ), 'action' => 'archive' ) );
t( 'Archivadas ocultas por defecto', ! in_array( $x2, wp_list_pluck( rest( 'GET', '/tasks/items', array( 'client_id' => $cl, 'per_page' => 100 ) )->get_data()['items'], 'id' ), true ) && in_array( $x2, wp_list_pluck( rest( 'GET', '/tasks/items', array( 'client_id' => $cl, 'per_page' => 100, 'include_archived' => 1 ) )->get_data()['items'], 'id' ), true ) );
$hist = rest( 'GET', '/tasks/items/' . $T['id'] . '/history' )->get_data();
t( 'Historial de modificaciones', $hist['total'] >= 3 && (bool) array_filter( $hist['items'], fn( $h ) => 'progress' === $h['action'] ) );
t( 'Resolver de módulo (para relaciones)', 'Diseñar banner ' . $run === BXC\Tasks\Module::resolve( array( $T['id'] ) )[ $T['id'] ]['title'] );

section( '9. Permisos y eliminación' );
wp_set_current_user( $sub_id );
t( 'Suscriptor → 403', 403 === rest( 'GET', '/tasks/items' )->get_status() && 403 === rest( 'GET', '/tasks/board' )->get_status() );
wp_set_current_user( $dev_id );
$dev = new WP_User( $dev_id );
$dev->add_cap( 'bxc_tasks_edit', false );
wp_set_current_user( 0 ); wp_set_current_user( $dev_id );
t( 'Solo lectura: no crea (403) pero comenta', 403 === rest( 'POST', '/tasks/items', array(), array( 'title' => 'x' ) )->get_status() && 201 === rest( 'POST', '/tasks/items/' . $T['id'] . '/comments', array(), array( 'body' => 'Vista' ) )->get_status() );
t( 'Participante sin edición puede registrar avance', 201 === rest( 'POST', '/tasks/items/' . $T['id'] . '/comments', array(), array( 'body' => '', 'kind' => 'progress', 'progress' => 60 ) )->get_status() );
$dev->remove_cap( 'bxc_tasks_edit' );
wp_set_current_user( $admin->ID );
$all = array_merge( array( $T['id'], $A['id'], $Bt['id'], $o['id'], $oc['id'], $x1, $x2, $od, $sn, $dup['id'] ) );
t( 'Eliminar tarea elimina subtareas, comentarios y dependencias', 200 === rest( 'DELETE', '/tasks/items/' . $T['id'] )->get_status() && ! $svc->exists( $s1['id'] ) && 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}bxc_task_comments WHERE task_id = %d", $T['id'] ) ) );
t( 'Relaciones de la tarea eliminadas', array() === bxc_core_service( 'relations' )->count_by_module( 'tasks', $T['id'] ) );
t( 'Inexistente → 404', 404 === rest( 'GET', '/tasks/items/' . $T['id'] )->get_status() );
rest( 'DELETE', '/clients/' . $cl, array( 'confirm' => 'ELIMINAR' ) );
t( 'Eliminar cliente desvincula sus tareas (se conservan)', $svc->exists( $o['id'] ) && 0 === $svc->get( $oc['id'] )['client_id'] );

foreach ( $all as $x ) {
	$svc->exists( $x ) && $svc->delete( $x );
}
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}bxc_tasks WHERE title LIKE %s", '%' . $run . '%' ) );
if ( $camp ) {
	rest( 'DELETE', '/campaigns/items/' . $camp );
}
done();
