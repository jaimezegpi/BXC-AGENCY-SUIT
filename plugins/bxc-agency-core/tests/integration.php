<?php
/**
 * Pruebas de integración de BXC Agency Core.
 * Ejecutar: wp eval-file wp-content/plugins/bxc-agency-core/tests/integration.php
 * Requiere el módulo de prueba tests/fixtures/bxc-test-module.php cargado como mu-plugin.
 */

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

global $wpdb;
$admin = get_user_by( 'login', 'admin' );
wp_set_current_user( $admin->ID );
// Aísla el rate limiter de ejecuciones anteriores.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient%bxc_rl_%'" );

section( '1. Instalación, rol y capacidades' );
t( 'Core cargado', did_action( 'bxc_core_loaded' ) > 0 );
t( 'Rol developer existe', (bool) get_role( 'developer' ) );
t( 'Developer tiene bxc_access_suite', get_role( 'developer' )->has_cap( 'bxc_access_suite' ) );
t( 'Administrator tiene bxc_access_suite', get_role( 'administrator' )->has_cap( 'bxc_access_suite' ) );
foreach ( BXC\Core\Install\Schema::tables() as $tb ) {
	$name = BXC\Core\Install\Schema::table( $tb );
	t( "Tabla $name", $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) ) === $name );
}
$roles_before = count( wp_roles()->roles );
BXC\Core\Install\Installer::activate();
t( 'Reactivación idempotente (sin roles duplicados)', count( wp_roles()->roles ) === $roles_before );
t( 'Versión de esquema registrada', (int) get_option( 'bxc_core_db_version' ) === BXC_CORE_DB_VERSION );

section( '2. Registro de módulos' );
$reg = bxc_core()->modules();
t( 'Módulo válido registrado y activo', $reg->is_active( 'testmod' ) );
t( 'Duplicado rechazado', (bool) array_filter( $reg->errors(), fn( $e ) => str_contains( $e['error'], 'duplicado' ) ) );
t( 'Módulo incompatible marcado', $reg->get( 'futuremod' ) && 'incompatible' === $reg->get( 'futuremod' )->status );
t( 'Capacidad del módulo concedida a administrator', get_role( 'administrator' )->has_cap( 'bxc_testmod_use' ) );
t( 'Capacidad de módulo incompatible NO concedida', ! get_role( 'administrator' )->has_cap( 'bxc_future_use' ) );
t( 'Servicio del módulo accesible con prefijo', 'hola' === bxc_core_service( 'testmod.greeter' )['hi'] );
$threw = false;
try {
	bxc_core()->container()->set( 'clients', fn() => null, 'evil' );
} catch ( RuntimeException $e ) {
	$threw = true;
}
t( 'Un módulo no puede sobrescribir servicios del Core', $threw );
$late = $reg->register( array( 'id' => 'late', 'name' => 'L', 'version' => '1', 'requires_core' => '1.0.0' ) );
t( 'Registro fuera del hook rechazado', false === $late );

section( '3. Seguridad y acceso' );
$sub_id = username_exists( 'bxc_sub' ) ?: wp_create_user( 'bxc_sub', wp_generate_password(), 'sub@example.com' );
$dev_id = username_exists( 'bxc_dev' ) ?: wp_create_user( 'bxc_dev', wp_generate_password(), 'dev@example.com' );
( new WP_User( $dev_id ) )->set_role( 'developer' );
wp_set_current_user( 0 );
t( 'REST sin sesión → 401', 401 === rest( 'GET', '/clients' )->get_status() );
wp_set_current_user( $sub_id );
t( 'REST suscriptor → 403', 403 === rest( 'GET', '/clients' )->get_status() );
t( 'bxc_core_user_can() falso para suscriptor', ! bxc_core_user_can() );
wp_set_current_user( $dev_id );
t( 'REST developer → 200', 200 === rest( 'GET', '/clients' )->get_status() );
wp_set_current_user( $admin->ID );
t( 'Revocar acceso a developer', 200 === rest( 'PUT', '/access/users/' . $dev_id, array(), array( 'access' => false ) )->get_status() );
wp_set_current_user( $dev_id );
t( 'Developer revocado → 403', 403 === rest( 'GET', '/clients' )->get_status() );
wp_set_current_user( $admin->ID );
rest( 'PUT', '/access/users/' . $dev_id, array(), array( 'access' => true ) );
wp_set_current_user( $dev_id );
t( 'Developer re-autorizado → 200', 200 === rest( 'GET', '/clients' )->get_status() );
wp_set_current_user( $admin->ID );
t( 'Admin no puede revocarse a sí mismo', 400 === rest( 'PUT', '/access/users/' . $admin->ID, array(), array( 'access' => false ) )->get_status() );
$enc = BXC\Core\Security\Crypto::encrypt( 'secreto-123' );
t( 'Cifrado de secretos ida y vuelta', 'secreto-123' === BXC\Core\Security\Crypto::decrypt( $enc ) && ! str_contains( $enc, 'secreto' ) );
t( 'Descifrado de dato manipulado falla', null === BXC\Core\Security\Crypto::decrypt( substr( $enc, 0, -4 ) . 'AAAA' ) );
$red = BXC\Core\Audit\Redactor::redact( array( 'api_key' => 'x', 'password' => 'y', 'name' => 'ok' ) );
t( 'Redacción de secretos en logs', '[redactado]' === $red['api_key'] && '[redactado]' === $red['password'] && 'ok' === $red['name'] );
$ok = 0;
for ( $i = 0; $i < 5; $i++ ) {
	$ok += BXC\Core\Security\RateLimiter::hit( 'test-bucket-' . wp_rand(), 3 ) ? 1 : 0;
}
$bucket = 'test-fixed-' . wp_rand();
$results = array();
for ( $i = 0; $i < 5; $i++ ) {
	$results[] = BXC\Core\Security\RateLimiter::hit( $bucket, 3 );
}
t( 'Rate limiter bloquea tras el límite', array( true, true, true, false, false ) === $results );

section( '4. Client Manager' );
$run = 'T' . wp_rand( 10000, 99999 ); // Aísla los datos de esta ejecución.
$res = rest( 'POST', '/clients', array(), array( 'trade_name' => "Acme $run", 'legal_name' => 'Acme Chile SpA', 'tax_id' => "76.$run-7", 'emails' => array( 'hola@acme.cl', 'no-es-correo' ), 'websites' => array( 'https://acme.cl', 'javascript:alert(1)' ), 'phones' => array( '+56 9 1111 2222' ), 'contacts' => array( array( 'name' => 'Ana Pérez', 'email' => "ana-$run@acme.cl", 'role' => 'Marketing' ) ), 'notes' => '<script>x</script>Nota' ) );
$cid = (int) ( $res->get_data()['id'] ?? 0 );
t( 'Crear cliente → 201', 201 === $res->get_status(), wp_json_encode( $res->get_data() ) );
$c = $res->get_data();
t( 'Correos inválidos descartados', array( 'hola@acme.cl' ) === $c['emails'] );
t( 'URLs peligrosas descartadas', array( 'https://acme.cl' ) === $c['websites'] );
t( 'Notas saneadas (sin HTML)', ! str_contains( $c['notes'], '<script>' ) );
t( 'Nombre comercial obligatorio', 400 === rest( 'POST', '/clients', array(), array( 'trade_name' => '' ) )->get_status() );
t( 'Estado inválido rechazado', 400 === rest( 'POST', '/clients', array(), array( 'trade_name' => 'X', 'status' => 'hack' ) )->get_status() );
for ( $i = 1; $i <= 25; $i++ ) {
	rest( 'POST', '/clients', array(), array( 'trade_name' => sprintf( 'Cliente Lote %s %02d', $run, $i ), 'status' => 0 === $i % 5 ? 'prospect' : 'active' ) );
}
$page = rest( 'GET', '/clients', array( 'per_page' => 10, 'page' => 2 ) )->get_data();
t( 'Paginación desde servidor (10 por página, página 2)', 10 === count( $page['items'] ) && 2 === $page['page'] && $page['total'] >= 26 );
$big = rest( 'GET', '/clients', array( 'per_page' => 500 ) );
t( 'per_page excesivo rechazado o limitado', 400 === $big->get_status() || count( $big->get_data()['items'] ) <= 100 );
$s = rest( 'GET', '/clients', array( 'search' => "76.$run" ) )->get_data();
t( 'Búsqueda por RUT (razón social/índice)', 1 === $s['total'] && $s['items'][0]['id'] === $cid );
$s = rest( 'GET', '/clients', array( 'search' => "ana-$run@acme.cl" ) )->get_data();
t( 'Búsqueda por correo de contacto', 1 === $s['total'] );
$f = rest( 'GET', '/clients', array( 'status' => 'prospect', 'search' => "Lote $run", 'per_page' => 50 ) )->get_data();
t( 'Filtro por estado', 5 === $f['total'] );
t( 'Editar cliente', 200 === rest( 'PUT', '/clients/' . $cid, array(), array( 'trade_name' => "Acme $run Ltda" ) )->get_status() && "Acme $run Ltda" === bxc_core_service( 'clients' )->get( $cid )['trade_name'] );
t( 'Editar conserva campos no enviados', 'Acme Chile SpA' === bxc_core_service( 'clients' )->get( $cid )['legal_name'] );
t( 'Archivar cliente', 200 === rest( 'POST', '/clients/' . $cid . '/archive' )->get_status() && 'archived' === bxc_core_service( 'clients' )->get( $cid )['status'] );
$list = rest( 'GET', '/clients', array( 'search' => "Acme $run", 'per_page' => 50 ) )->get_data();
t( 'Archivados ocultos por defecto', 0 === $list['total'] );
wp_set_current_user( $dev_id );
t( 'Developer puede editar clientes', 200 === rest( 'PUT', '/clients/' . $cid, array(), array( 'notes' => 'dev' ) )->get_status() );
wp_set_current_user( $admin->ID );
$lk = rest( 'GET', '/clients/lookup', array( 'search' => "Lote $run 0" ) )->get_data();
t( 'Lookup para selectores', count( $lk ) >= 9 && isset( $lk[0]['id'], $lk[0]['name'] ) );

section( '5. Relaciones' );
$rel  = bxc_core_service( 'relations' );
$r1   = $rel->relate( 'clients', $cid, 'testmod', 101, 'owner' );
$r2   = $rel->relate( 'testmod', 101, 'clients', $cid, 'owner' );
$r3   = $rel->relate( 'clients', $cid, 'testmod', 101, 'owner' );
t( 'Relación creada', is_int( $r1 ) && $r1 > 0 );
t( 'Relación inversa no duplica', $r1 === $r2 && $r1 === $r3 );
t( 'Módulo no registrado rechazado', is_wp_error( $rel->relate( 'clients', $cid, 'nope', 1 ) ) );
t( 'Auto-relación rechazada', is_wp_error( $rel->relate( 'clients', $cid, 'clients', $cid ) ) );
$rel->relate( 'clients', $cid, 'testmod', 102 );
$rel->relate( 'testmod', 103, 'clients', $cid );
$counts = $rel->count_by_module( 'clients', $cid );
t( 'Conteo por módulo (3 en testmod)', 3 === ( $counts['testmod'] ?? 0 ) );
$resp = rest( 'GET', '/clients/' . $cid . '/resources', array( 'per_page' => 2 ) )->get_data();
t( 'Recursos del cliente paginados e hidratados por el resolver del módulo', 2 === count( $resp['items'] ) && 3 === $resp['total'] && str_starts_with( $resp['items'][0]['record']['title'], 'Registro de prueba' ) );
$row = $rel->get( $r1 );
t( 'Relación trazable (usuario y fecha)', (int) $row['created_by'] === $admin->ID && ! empty( $row['created_at'] ) );
$rr = rest( 'POST', '/relations', array(), array( 'source_module' => 'clients', 'source_id' => $cid, 'target_module' => 'testmod', 'target_id' => 104 ) );
t( 'Relación por REST → 201', 201 === $rr->get_status() );
wp_set_current_user( $sub_id );
t( 'Relación por REST sin permisos → 403', 403 === rest( 'POST', '/relations', array(), array( 'source_module' => 'clients', 'source_id' => $cid, 'target_module' => 'testmod', 'target_id' => 105 ) )->get_status() );
wp_set_current_user( $admin->ID );

section( '6. URL & UTM Engine' );
$utm = bxc_core_service( 'utm' );
$b   = $utm->build( 'https://acme.cl/landing?x=1#form', array( 'utm_source' => 'Google Ads', 'utm_medium' => 'CPC', 'utm_campaign' => 'Verano Ñandú 2026', 'custom' => array( array( 'key' => 'ref', 'value' => 'bxc' ) ) ) );
t( 'Construcción UTM con normalización', ! is_wp_error( $b ) && str_contains( $b['url'], 'utm_source=google_ads' ) && str_contains( $b['url'], 'utm_campaign=verano_nandu_2026' ) && str_contains( $b['url'], 'ref=bxc' ), is_wp_error( $b ) ? '' : $b['url'] );
t( 'Parámetros antes del fragmento', ! is_wp_error( $b ) && str_ends_with( $b['url'], '#form' ) && str_contains( $b['url'], 'x=1' ) );
$b2 = $utm->build( 'acme.cl', array() );
t( 'Agrega https y advierte UTM faltantes', ! is_wp_error( $b2 ) && str_starts_with( $b2['url'], 'https://acme.cl' ) && count( $b2['warnings'] ) >= 3 );
t( 'Protocolo no permitido rechazado', is_wp_error( $utm->build( 'javascript:alert(1)', array() ) ) || is_wp_error( $utm->build( 'ftp://acme.cl', array() ) ) );
t( 'URL con credenciales inválida', ! $utm->validate( 'https://user:pass@acme.cl' )['valid'] );
foreach ( array( 'http://localhost/', 'http://127.0.0.1/', 'http://10.0.0.5/', 'http://169.254.169.254/latest/meta-data', 'http://192.168.1.1/', 'http://[::1]/', 'http://100.64.1.1/', 'http://intranet.local/' ) as $bad ) {
	$ck = $utm->check( $bad );
	t( "SSRF bloqueado: $bad", 'unverifiable' === $ck['state'] && str_contains( $ck['message'], 'bloquead' ), $ck['state'] . ' ' . $ck['message'] );
}
t( 'Puerto no permitido', 'unverifiable' === $utm->check( 'http://example.com:22/' )['state'] );
t( 'Sintaxis inválida → invalid', 'invalid' === $utm->check( 'https://no valido' )['state'] );
t( 'Dominio inexistente → error (DNS)', 'error' === $utm->check( 'https://dominio-que-no-existe-bxc-' . wp_rand() . '.com/' )['state'] );
t( 'REST utm/build', 200 === rest( 'POST', '/utm/build', array(), array( 'url' => 'https://acme.cl', 'utm_source' => 'qr' ) )->get_status() );

section( '7. Media Manager' );
$img = imagecreatetruecolor( 3000, 1500 );
imagefill( $img, 0, 0, imagecolorallocate( $img, 53, 99, 242 ) );
$tmp = wp_tempnam( 'bxc.png' );
imagepng( $img, $tmp );
$mid = bxc_core_service( 'media' )->store_file( $tmp, array( 'module' => 'testmod', 'client_id' => $cid, 'title' => 'Banner prueba', 'filename' => 'banner.png' ) );
t( 'Imagen almacenada', is_int( $mid ) && $mid > 0, is_wp_error( $mid ) ? $mid->get_error_message() : '' );
$m = bxc_core_service( 'media' )->get( $mid );
t( 'Imagen optimizada a ≤ 2560px', $m && $m['width'] <= 2560 && $m['width'] > 0 );
t( 'Miniatura generada al guardar', $m && '' !== $m['thumb_url'] && file_exists( bxc_core_service( 'media' )->path( $mid, 'thumb' ) ) );
t( 'Archivo privado servido por ruta protegida', $m && str_contains( $m['url'], '/bxc-agency/file/' ) );
$up = wp_upload_dir();
t( 'Directorio privado con .htaccess deny', file_exists( $up['basedir'] . '/bxc-agency/.htaccess' ) );
t( 'Tipo no permitido rechazado (.php)', is_wp_error( bxc_core_service( 'media' )->store_contents( '<?php echo 1;', 'shell.php', array( 'module' => 'testmod' ) ) ) );
t( 'Extensión de imagen con contenido falso rechazada', is_wp_error( bxc_core_service( 'media' )->store_contents( 'no soy png', 'fake.png', array( 'module' => 'testmod' ) ) ) );
$zid = bxc_core_service( 'media' )->store_contents( 'PK test', 'export.zip', array( 'module' => 'testmod', 'title' => 'Export' ) );
$ml  = rest( 'GET', '/media', array( 'module' => 'testmod' ) )->get_data();
t( 'Listado de archivos paginado', $ml['total'] >= 2 );
t( 'Eliminar archivo', 200 === rest( 'DELETE', '/media/' . $zid )->get_status() && null === bxc_core_service( 'media' )->get( $zid ) );

section( '8. Notificaciones' );
$nc = bxc_core_service( 'notifications' );
$nc->mark_all_read( $admin->ID );
$n1 = $nc->notify( array( 'module' => 'testmod', 'level' => 'critical', 'title' => 'Sitio caído', 'message' => 'acme.cl no responde', 'group_key' => 'down:acme', 'user_ids' => array( $admin->ID ), 'skip_email' => true ) );
$n2 = $nc->notify( array( 'module' => 'testmod', 'level' => 'critical', 'title' => 'Sitio caído', 'message' => 'acme.cl sigue sin responder', 'group_key' => 'down:acme', 'user_ids' => array( $admin->ID ), 'skip_email' => true ) );
[ $rows ] = $nc->for_user( $admin->ID, array( 'unread' => 1 ), 10, 0 );
t( 'Notificación creada', 1 === $n1 );
t( 'Repetición agrupada (1 fila, 2 ocurrencias)', 1 === count( $rows ) && 2 === $rows[0]['occurrences'] );
t( 'Contador de no leídas', 1 === $nc->unread_count( $admin->ID ) );
t( 'Indicador de alertas críticas en dashboard', 1 === (int) array_values( array_filter( rest( 'GET', '/dashboard' )->get_data()['indicators'], fn( $i ) => 'alerts_critical' === $i['key'] ) )[0]['value'] );
t( 'Usuario sin acceso no recibe notificaciones', 0 === $nc->notify( array( 'title' => 'x', 'user_ids' => array( $sub_id ), 'skip_email' => true ) ) );
$nc->mark_read( $rows[0]['id'], $admin->ID );
t( 'Marcar como leída', 0 === $nc->unread_count( $admin->ID ) );
BXC\Core\Notifications\NotificationCenter::save_preferences( $admin->ID, array( 'email_levels' => array( 'warning', 'bogus' ), 'muted_modules' => array( 'testmod' ) ) );
$p = BXC\Core\Notifications\NotificationCenter::preferences( $admin->ID );
t( 'Preferencias saneadas', array( 'warning' ) === $p['email_levels'] && array( 'testmod' ) === $p['muted_modules'] );
t( 'Módulo silenciado no notifica (no crítico)', 0 === $nc->notify( array( 'module' => 'testmod', 'level' => 'info', 'title' => 'x', 'user_ids' => array( $admin->ID ), 'skip_email' => true ) ) );
t( 'Módulo silenciado sí entrega críticos', 1 === $nc->notify( array( 'module' => 'testmod', 'level' => 'critical', 'title' => 'y', 'user_ids' => array( $admin->ID ), 'skip_email' => true ) ) );
BXC\Core\Notifications\NotificationCenter::save_preferences( $admin->ID, array( 'email_levels' => array( 'critical' ) ) );
$nc->mark_all_read( $admin->ID );

section( '9. Scheduler (Action Scheduler) y reintentos' );
$sch = bxc_core_service( 'scheduler' );
t( 'Action Scheduler disponible', BXC\Core\Scheduler\Scheduler::available() );
$GLOBALS['bxc_job_runs'] = 0;
$sch->register_job( 'testmod.ok', function ( $args ) { $GLOBALS['bxc_job_runs'] += (int) $args['n']; } );
$sch->register_job( 'testmod.fail', function () { throw new Exception( 'fallo simulado' ); }, 3 );
$sch->enqueue( 'testmod.ok', array( 'n' => 5 ) );
$sch->enqueue( 'testmod.fail' );
ActionScheduler::runner()->run();
t( 'Tarea asíncrona ejecutada', 5 === $GLOBALS['bxc_job_runs'] );
$retry   = as_get_scheduled_actions( array( 'hook' => 'bxc_core_job', 'status' => ActionScheduler_Store::STATUS_PENDING, 'group' => 'bxc-agency', 'per_page' => 50 ), OBJECT );
$retried = array_filter( $retry, fn( $a ) => 'testmod.fail' === ( $a->get_args()[0]['job'] ?? '' ) && 2 === ( $a->get_args()[0]['attempt'] ?? 0 ) );
t( 'Fallo reprogramado como intento 2', count( $retried ) === 1 );
t( 'Error de tarea registrado en logs', (bool) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}bxc_logs WHERE message LIKE '%testmod.fail%'" ) );
as_unschedule_all_actions( 'bxc_core_job', array( array( 'job' => 'testmod.fail', 'args' => array(), 'attempt' => 2 ) ), 'bxc-agency' );
t( 'Limpieza diaria programada', (bool) as_has_scheduled_action( 'bxc_core_job', array( array( 'job' => 'core.cleanup', 'args' => array(), 'attempt' => 1 ) ), 'bxc-agency' ) );

section( '10. Auditoría y retención' );
$a = rest( 'GET', '/audit', array( 'module' => 'core', 'action' => 'client_created', 'per_page' => 5 ) )->get_data();
t( 'Auditoría registra creación de clientes', $a['total'] >= 26 && 5 === count( $a['items'] ) );
t( 'Auditoría registra cambios de acceso', (bool) rest( 'GET', '/audit', array( 'action' => 'access_revoked' ) )->get_data()['total'] );
wp_set_current_user( $dev_id );
t( 'Developer ve auditoría (capacidad)', 200 === rest( 'GET', '/audit' )->get_status() );
wp_set_current_user( $admin->ID );
$exp = rest( 'GET', '/audit/export' )->get_data();
t( 'Exportación CSV', str_starts_with( $exp['content'], 'id,fecha_utc' ) );
$wpdb->insert( $wpdb->prefix . 'bxc_audit', array( 'created_at' => '2000-01-01 00:00:00', 'module' => 'core', 'action' => 'old', 'message' => 'viejo' ) );
$sch->cleanup();
t( 'Limpieza elimina registros fuera de retención', 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}bxc_audit WHERE action = 'old'" ) );

section( '11. Dashboard y configuración' );
$d = rest( 'GET', '/dashboard' )->get_data();
$tm = array_values( array_filter( $d['apps'], fn( $x ) => 'testmod' === $x['id'] ) );
t( 'Tarjeta de aplicación con conteo y estado', $tm && 7 === $tm[0]['summary']['count'] && 'ok' === $tm[0]['summary']['status'] );
$tp = array_values( array_filter( $d['indicators'], fn( $i ) => 'testmod_items' === $i['key'] ) )[0] ?? array();
t( 'Indicador global alimentado por módulo', 3 === (int) ( $tp['value'] ?? 0 ) && ! empty( $tp['available'] ) );
$gone = array_filter( $d['indicators'], fn( $i ) => in_array( $i['key'], array( 'campaigns_active', 'tasks_pending', 'tasks_overdue', 'assets_count' ), true ) || in_array( $i['module'], array( 'campaigns', 'tasks', 'assets' ), true ) );
t( 'Sin indicadores de módulos retirados (campañas, tareas, recursos)', ! $gone, wp_json_encode( array_values( $gone ) ) );
$mism = array_filter( $d['indicators'], fn( $i ) => 'core' !== $i['module'] && $i['available'] !== bxc_core()->modules()->is_active( $i['module'] ) );
t( 'Indicadores disponibles solo si su módulo está activo', ! $mism, wp_json_encode( array_values( $mism ) ) );
t( 'Resumen cacheado (transient)', false !== get_transient( 'bxc_sum_testmod' ) );
wp_set_current_user( $dev_id );
t( 'Configuración restringida a bxc_manage_settings (developer sí)', 200 === rest( 'GET', '/settings' )->get_status() );
wp_set_current_user( $admin->ID );
$st = rest( 'PUT', '/settings', array(), array( 'per_page' => 9999, 'base_slug' => 'BXC Agency!!', 'unknown' => 1 ) )->get_data();
t( 'Configuración saneada', 'bxc-agency' === $st['base_slug'] && $st['per_page'] <= $st['max_per_page'] && ! isset( $st['unknown'] ) );
BXC\Core\Install\Settings::update( array( 'per_page' => 20 ) );

section( '12. Eliminación de cliente y desactivación' );
$del_noconf = rest( 'DELETE', '/clients/' . $cid );
t( 'Eliminación exige confirmación explícita', 400 === $del_noconf->get_status() );
t( 'Eliminación definitiva', 200 === rest( 'DELETE', '/clients/' . $cid, array( 'confirm' => 'ELIMINAR' ) )->get_status() && null === bxc_core_service( 'clients' )->get( $cid ) );
t( 'Relaciones del cliente eliminadas', array() === $rel->count_by_module( 'clients', $cid ) );
$before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}bxc_audit" );
BXC\Core\Install\Installer::deactivate();
t( 'Desactivación conserva datos', (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}bxc_audit" ) === $before && get_role( 'developer' ) );
BXC\Core\Install\Installer::activate();

section( '13. Core 1.1: dependencias, registros genéricos, enlaces públicos, media' );
$reg = bxc_core()->modules();
t( 'Dependencia satisfecha → activo', $reg->is_active( 'testdep' ) );
t( 'Dependencia ausente → missing_dependency', 'missing_dependency' === $reg->get( 'testorphan' )->status && ! $reg->is_active( 'testorphan' ) );
t( 'Capacidad de módulo sin dependencia NO concedida', ! get_role( 'administrator' )->has_cap( 'bxc_orphan_use' ) );
$cl2 = rest( 'POST', '/clients', array(), array( 'trade_name' => "Cliente Rec $run" ) )->get_data()['id'];
$TR  = BXC_Test_Records::type();
$r1  = rest( 'POST', '/testrec/items', array(), array( 'name' => "Rec $run", 'ref' => "REF-$run", 'qty' => 99, 'kind' => 'zzz', 'link' => 'javascript:alert(1)', 'mail' => 'nope', 'color' => '#12ab9', 'tags' => 'uno, dos,uno', 'conf' => array( 'a' => 1 ), 'client_id' => $cl2 ) );
$rd  = $r1->get_data();
t( 'Registro creado → 201', 201 === $r1->get_status(), wp_json_encode( $rd ) );
t( 'Saneado: int acotado, enum por defecto, url/email/color inválidos vacíos', 10 === $rd['qty'] && 'a' === $rd['kind'] && '' === $rd['link'] && '' === $rd['mail'] && '' === $rd['color'] );
t( 'Etiquetas deduplicadas', array( 'uno', 'dos' ) === $rd['tags'] );
t( 'JSON conservado', array( 'a' => 1 ) === $rd['conf'] );
t( 'Estado por defecto y cliente presentado', 'draft' === $rd['status'] && "Cliente Rec $run" === $rd['client_name'] );
t( 'Relación con cliente sincronizada', (bool) bxc_core_service( 'relations' )->find( 'testdep', $rd['id'], 'clients', $cl2, 'client' ) );
t( 'Obligatorio validado', 400 === rest( 'POST', '/testrec/items', array(), array( 'name' => '' ) )->get_status() );
t( 'Cliente inexistente rechazado', 400 === rest( 'POST', '/testrec/items', array(), array( 'name' => 'x', 'client_id' => 999999 ) )->get_status() );
t( 'Estado inválido rechazado', 400 === rest( 'PUT', '/testrec/items/' . $rd['id'], array(), array( 'status' => 'nope' ) )->get_status() );
$u = rest( 'PUT', '/testrec/items/' . $rd['id'], array(), array( 'status' => 'ready', 'client_id' => 0 ) )->get_data();
t( 'Actualización parcial conserva campos', 'ready' === $u['status'] && "REF-$run" === $u['ref'] );
t( 'Quitar cliente elimina relación', ! bxc_core_service( 'relations' )->find( 'testdep', $rd['id'], 'clients', $cl2, 'client' ) );
$q = rest( 'GET', '/testrec/items', array( 'search' => "REF-$run" ) )->get_data();
t( 'Búsqueda por campo indexado', 1 === (int) $q['total'] );
t( 'Filtro por estado', 1 === (int) rest( 'GET', '/testrec/items', array( 'search' => "REF-$run", 'status' => 'ready' ) )->get_data()['total'] && 0 === (int) rest( 'GET', '/testrec/items', array( 'search' => "REF-$run", 'status' => 'draft' ) )->get_data()['total'] );
$dup = rest( 'POST', '/testrec/items/' . $rd['id'] . '/duplicate' )->get_data();
t( 'Duplicar crea copia independiente', $dup['id'] !== $rd['id'] && str_contains( $dup['name'], "Rec $run" ) );
$h = rest( 'GET', '/testrec/items/' . $rd['id'] . '/history' )->get_data();
t( 'Historial de cambios (creación + estado)', $h['total'] >= 2 );
$pub = rest( 'POST', '/testrec/items/' . $rd['id'] . '/public' )->get_data();
$tok = $TR->public_token( $rd['id'] );
t( 'Enlace público generado', $pub['public'] && str_contains( $pub['public_url'], '/p/testdep/' ) && strlen( (string) $tok ) >= 20 );
t( 'Token almacenado como hash (no en claro)', get_post_meta( $rd['id'], '_bxc_pub_hash', true ) !== $tok && ! str_contains( (string) get_post_meta( $rd['id'], '_bxc_pub_token', true ), $tok ) );
t( 'Token resuelve el registro', $rd['id'] === $TR->find_by_token( $tok ) );
t( 'Token falso no resuelve', null === $TR->find_by_token( str_repeat( 'x', 32 ) ) );
// HTTP real contra el servidor (si está disponible).
$base = home_url( '/bxc-agency/p/testdep/' );
$hr   = wp_remote_get( $base . $tok . '/print', array( 'timeout' => 10 ) );
if ( ! is_wp_error( $hr ) ) {
	t( 'Página pública sin sesión (HTTP 200, noindex)', 200 === wp_remote_retrieve_response_code( $hr ) && "PUBLIC:Rec $run:print" === wp_remote_retrieve_body( $hr ) && str_contains( (string) wp_remote_retrieve_header( $hr, 'x-robots-tag' ), 'noindex' ) );
	t( 'Token inválido → 404', 404 === wp_remote_retrieve_response_code( wp_remote_get( $base . str_repeat( 'y', 32 ), array( 'timeout' => 10 ) ) ) );
}
rest( 'DELETE', '/testrec/items/' . $rd['id'] . '/public' );
t( 'Revocar enlace invalida el token', null === $TR->find_by_token( $tok ) );
if ( ! is_wp_error( $hr ) ) {
	t( 'Enlace revocado → 404', 404 === wp_remote_retrieve_response_code( wp_remote_get( $base . $tok, array( 'timeout' => 10 ) ) ) );
}
wp_set_current_user( $sub_id );
t( 'Registros: suscriptor → 403', 403 === rest( 'GET', '/testrec/items' )->get_status() );
wp_set_current_user( $admin->ID );
t( 'Eliminar registro', 200 === rest( 'DELETE', '/testrec/items/' . $dup['id'] )->get_status() && ! $TR->exists( $dup['id'] ) );
t( 'Inexistente → 404', 404 === rest( 'GET', '/testrec/items/999999' )->get_status() );
$md = bxc_core_service( 'media' );
$dx = $md->store_contents( 'PK' . str_repeat( "\0", 20 ), 'brief.docx', array( 'module' => 'testmod' ) );
t( 'Media 1.1: extensiones ampliadas (docx)', ! is_wp_error( $dx ) || 'bxc_media_type' !== $dx->get_error_code(), is_wp_error( $dx ) ? $dx->get_error_message() : '' );
$svg = $md->store_contents( '<svg xmlns="http://www.w3.org/2000/svg"></svg>', 'x.svg', array( 'module' => 'testmod', 'visibility' => 'public' ) );
t( 'SVG público no confiable forzado a privado', ! is_wp_error( $svg ) && 'private' === $md->get( $svg )['visibility'] );
$svg2 = $md->store_contents( '<svg xmlns="http://www.w3.org/2000/svg"></svg>', 'y.svg', array( 'module' => 'testmod', 'visibility' => 'public', 'trusted_generated' => true ) );
t( 'SVG generado por el sistema puede ser público', ! is_wp_error( $svg2 ) && 'public' === $md->get( $svg2 )['visibility'] );
add_filter( 'bxc_core_media_allowed_ext', fn( $e ) => array_merge( $e, array( 'phtml', 'webm' ) ) );
t( 'Filtro de extensiones no permite ejecutables', ! in_array( 'phtml', $md->allowed_ext(), true ) && in_array( 'webm', $md->allowed_ext(), true ) );
foreach ( array( $dx, $svg, $svg2 ) as $x ) {
	if ( is_int( $x ) ) {
		$md->delete( $x );
	}
}
wp_delete_post( $rd['id'], true );
wp_delete_post( $cl2, true );

// Limpieza de datos de prueba.
bxc_core_service( 'media' )->delete( $mid );
foreach ( get_posts( array( 'post_type' => 'bxc_client', 'numberposts' => -1, 's' => "Cliente Lote $run" ) ) as $pp ) {
	wp_delete_post( $pp->ID, true );
}

$tot = $GLOBALS['bxc_t'];
printf( "\nResultado: %d correctas, %d fallidas\n", $tot['pass'], $tot['fail'] );
