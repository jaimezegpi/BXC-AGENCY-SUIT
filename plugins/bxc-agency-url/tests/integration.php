<?php
/** BXC URL — pruebas de integración. Ejecutar: wp eval-file tests/integration.php */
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
section( '1. Composición y herencia de campaña' );
$camp = rest( 'POST', '/campaigns/items', array(), array( 'name' => "Promo $run", 'utm_defaults' => array( 'utm_source' => 'Newsletter', 'utm_medium' => 'Email' ) ) )->get_data();
t( 'Campaña creada con UTM por defecto', ! empty( $camp['id'] ) && 'newsletter' === ( $camp['utm_defaults']['utm_source'] ?? '' ), wp_json_encode( $camp['utm_defaults'] ?? null ) );
$r = rest( 'POST', '/url/items', array(), array( 'name' => "Landing $run", 'original_url' => 'https://example.com/landing?ref=1', 'campaign_id' => $camp['id'], 'utm' => array( 'utm_medium' => 'Social', 'utm_content' => 'Banner A' ), 'custom_params' => array( array( 'key' => 'promo', 'value' => 'X1' ), array( 'key' => 'utm_bad', 'value' => 'no' ) ), 'tags' => 'web, promo' ) );
$u = $r->get_data();
t( 'Crear URL → 201', 201 === $r->get_status(), wp_json_encode( $u ) );
$q = array();
parse_str( (string) wp_parse_url( $u['final_url'] ?? '', PHP_URL_QUERY ), $q );
t( 'Hereda utm_source de la campaña', 'newsletter' === ( $q['utm_source'] ?? '' ), $u['final_url'] ?? '' );
t( 'UTM propia sobrescribe la heredada', 'social' === ( $q['utm_medium'] ?? '' ) );
t( 'Valores UTM normalizados', 'banner-a' === ( $q['utm_content'] ?? '' ) || 'banner_a' === ( $q['utm_content'] ?? '' ), $q['utm_content'] ?? '' );
t( 'Conserva parámetros existentes', '1' === ( $q['ref'] ?? '' ) );
t( 'Parámetro personalizado incluido', 'X1' === ( $q['promo'] ?? '' ) );
t( 'Clave personalizada utm_ descartada', ! isset( $q['utm_bad'] ) && 1 === count( $u['custom_params'] ) );
t( 'Estado inicial sin verificar', 'unchecked' === $u['check_state'] );
t( 'Etiquetas guardadas', array( 'web', 'promo' ) === $u['tags'] );
$r2 = rest( 'POST', '/url/items', array(), array( 'name' => "Sin herencia $run", 'original_url' => 'https://example.com/', 'campaign_id' => $camp['id'], 'inherit_campaign' => false, 'utm' => array( 'utm_source' => 'fb' ) ) )->get_data();
parse_str( (string) wp_parse_url( $r2['final_url'], PHP_URL_QUERY ), $q2 );
t( 'Sin herencia: no aplica UTM de campaña', ! isset( $q2['utm_medium'] ) && 'fb' === ( $q2['utm_source'] ?? '' ), $r2['final_url'] );
$pc = rest( 'POST', '/utm/compose', array(), array( 'url' => 'https://example.com', 'utm' => array( 'utm_campaign' => 'X' ), 'campaign_id' => $camp['id'], 'inherit' => true ) );
t( 'Vista previa /utm/compose informa heredadas', 200 === $pc->get_status() && isset( $pc->get_data()['inherited']['utm_source'] ), wp_json_encode( $pc->get_data() ) );

section( '2. Validación' );
foreach ( array( 'javascript:alert(1)', 'ftp://example.com/x', 'no es url', '' ) as $bad ) {
	$st = rest( 'POST', '/url/items', array(), array( 'name' => 'x', 'original_url' => $bad ) )->get_status();
	t( 'Rechaza URL «' . $bad . '» → 400', 400 === $st, (string) $st );
}
t( 'Nombre obligatorio', 400 === rest( 'POST', '/url/items', array(), array( 'name' => '', 'original_url' => 'https://example.com' ) )->get_status() );
$long = rest( 'POST', '/url/items', array(), array( 'name' => "Larga $run", 'original_url' => 'https://example.com/?' . str_repeat( 'a=b&', 600 ) ) );
t( 'URL muy larga: guardada con advertencia o rechazada', 400 === $long->get_status() || ! empty( $long->get_data()['warnings'] ), (string) $long->get_status() );

section( '3. Verificación de destino (SSRF)' );
$loc = rest( 'POST', '/url/items', array(), array( 'name' => "Local $run", 'original_url' => 'http://127.0.0.1/admin' ) )->get_data();
$ck  = rest( 'POST', '/url/items/' . $loc['id'] . '/check' );
$ckd = $ck->get_data();
t( 'Verificar → 200', 200 === $ck->get_status(), wp_json_encode( $ckd ) );
t( 'IP loopback bloqueada (no verificable)', 'unverifiable' === ( $ckd['result']['state'] ?? '' ) && str_contains( $ckd['result']['message'], 'bloque' ), wp_json_encode( $ckd['result'] ?? null ) );
t( 'Resultado guardado en el registro', 'unverifiable' === ( $ckd['record']['check_state'] ?? '' ) && ! empty( $ckd['record']['checked_at'] ) );
$lh = rest( 'POST', '/url/items', array(), array( 'name' => "LH $run", 'original_url' => 'http://localhost:8080/' ) )->get_data();
t( 'localhost bloqueado', 'unverifiable' === rest( 'POST', '/url/items/' . $lh['id'] . '/check' )->get_data()['result']['state'] );
$pv = rest( 'POST', '/url/items', array(), array( 'name' => "Priv $run", 'original_url' => 'http://10.0.0.5/' ) )->get_data();
t( 'Red privada bloqueada', 'unverifiable' === rest( 'POST', '/url/items/' . $pv['id'] . '/check' )->get_data()['result']['state'] );
$dn = rest( 'POST', '/url/items', array(), array( 'name' => "DNS $run", 'original_url' => 'https://no-existe-' . strtolower( $run ) . '.invalid/' ) )->get_data();
t( 'Dominio inexistente → error', 'error' === rest( 'POST', '/url/items/' . $dn['id'] . '/check' )->get_data()['result']['state'] );
t( 'Filtro por estado de verificación', 1 <= rest( 'GET', '/url/items', array( 'check_state' => 'unverifiable', 'search' => $run ) )->get_data()['total'] && 0 === count( array_filter( rest( 'GET', '/url/items', array( 'check_state' => 'unverifiable', 'search' => $run ) )->get_data()['items'], static fn( $i ) => 'unverifiable' !== $i['check_state'] ) ) );
$stats = rest( 'GET', '/url/stats' )->get_data();
t( 'Estadísticas por estado', isset( $stats['unverifiable'], $stats['reachable'] ) && $stats['unverifiable'] >= 3 );
$ev = 0;
bxc_core_service( 'events' )->on( 'url.checked', static function () use ( &$ev ) { $ev++; } );
rest( 'POST', '/url/items/' . $loc['id'] . '/check' );
t( 'Evento url.checked emitido', 1 === $ev );

section( '4. Cambio de destino, duplicado e historial' );
$up = rest( 'PUT', '/url/items/' . $loc['id'], array(), array( 'original_url' => 'https://example.org/nuevo' ) )->get_data();
t( 'Cambiar destino reinicia la verificación', 'unchecked' === $up['check_state'] && '' === $up['checked_at'] );
$same = rest( 'PUT', '/url/items/' . $loc['id'], array(), array( 'notes' => 'nota' ) )->get_data();
t( 'Editar sin cambiar destino conserva estado', 'unchecked' === $same['check_state'] && 'nota' === $same['notes'] );
rest( 'POST', '/url/items/' . $pv['id'] . '/check' );
$dup = rest( 'POST', '/url/items/' . $pv['id'] . '/duplicate' );
t( 'Duplicar → 201 y sin verificación', 201 === $dup->get_status() && 'unchecked' === $dup->get_data()['check_state'], wp_json_encode( $dup->get_data() ) );
$hist = rest( 'GET', '/url/items/' . $loc['id'] . '/history' )->get_data();
$acts = array_column( $hist['items'] ?? array(), 'action' );
t( 'Historial registra verificación y cambio de URL', in_array( 'checked', $acts, true ) && in_array( 'final_url_changed', $acts, true ), wp_json_encode( $acts ) );
t( 'Servicio url.service → final_url', bxc_core_service( 'url.service' )->final_url( (int) $u['id'] ) === $u['final_url'] );
t( 'Asociada a la campaña', (int) $camp['id'] === (int) $u['campaign_id'] && ! empty( $u['campaign_name'] ) );

section( '5. Permisos' );
wp_set_current_user( $sub_id );
t( 'Sin acceso: listar → 403', 403 === rest( 'GET', '/url/items' )->get_status() );
t( 'Sin acceso: verificar → 403', 403 === rest( 'POST', '/url/items/' . $u['id'] . '/check' )->get_status() );
$viewer = username_exists( 'bxc_urlview' ) ?: wp_create_user( 'bxc_urlview', wp_generate_password(), 'urlv@example.com' );
$vu     = new WP_User( $viewer );
$vu->add_cap( 'bxc_access_suite' );
$vu->add_cap( 'bxc_url_view' );
wp_set_current_user( 0 );
wp_set_current_user( $viewer );
t( 'Solo lectura: listar → 200', 200 === rest( 'GET', '/url/items' )->get_status() );
t( 'Solo lectura: crear → 403', 403 === rest( 'POST', '/url/items', array(), array( 'name' => 'x', 'original_url' => 'https://example.com' ) )->get_status() );
t( 'Solo lectura: eliminar → 403', 403 === rest( 'DELETE', '/url/items/' . $u['id'] )->get_status() );
wp_set_current_user( $admin->ID );
t( 'Eliminar (admin) → 200', 200 === rest( 'DELETE', '/url/items/' . $dup->get_data()['id'] )->get_status() );
t( 'Resumen del módulo', ( bxc_core_service( 'summary' )->module_summary( 'url' )['metrics']['urls'] ?? 0 ) >= 5, wp_json_encode( bxc_core_service( 'summary' )->module_summary( 'url' ) ) );
done();
