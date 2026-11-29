<?php
/** Pruebas de integración de BXC ASSETS. Ejecutar: wp eval-file wp-content/plugins/bxc-agency-assets/tests/integration.php (requiere el mu-plugin de prueba del Core). */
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
t( 'Módulo assets activo', $reg->is_active( 'assets' ) );
t( 'Capacidades concedidas', get_role( 'developer' )->has_cap( 'bxc_assets_edit' ) && get_role( 'administrator' )->has_cap( 'bxc_assets_delete' ) );
t( 'Servicio assets.service disponible', bxc_core_service( 'assets.service' ) instanceof BXC\Assets\Service );
t( 'Taxonomías registradas', taxonomy_exists( 'bxc_asset_folder' ) && is_taxonomy_hierarchical( 'bxc_asset_folder' ) && taxonomy_exists( 'bxc_asset_collection' ) && taxonomy_exists( 'bxc_asset_category' ) );
$svc = bxc_core_service( 'assets.service' );

section( '2. Organización: carpetas, colecciones, categorías' );
$f1 = rest( 'POST', '/assets/folders', array(), array( 'name' => "Marca $run" ) );
t( 'Crear carpeta → 201', 201 === $f1->get_status() );
$f1  = $f1->get_data()['id'];
$f2  = rest( 'POST', '/assets/folders', array(), array( 'name' => 'Logos', 'parent' => $f1 ) )->get_data()['id'];
$f3  = rest( 'POST', '/assets/folders', array(), array( 'name' => 'Vectores', 'parent' => $f2 ) )->get_data()['id'];
t( 'Subcarpetas anidadas', (int) get_term( $f3, 'bxc_asset_folder' )->parent === $f2 );
t( 'Nombre obligatorio', 400 === rest( 'POST', '/assets/folders', array(), array( 'name' => '' ) )->get_status() );
t( 'Padre inexistente rechazado', 400 === rest( 'POST', '/assets/folders', array(), array( 'name' => 'x', 'parent' => 999999 ) )->get_status() );
t( 'Ciclo de carpetas rechazado', 400 === rest( 'PUT', '/assets/folders/' . $f1, array(), array( 'parent' => $f3 ) )->get_status() );
t( 'Renombrar carpeta', "Marca $run ok" === rest( 'PUT', '/assets/folders/' . $f1, array(), array( 'name' => "Marca $run ok" ) )->get_data()['name'] );
$col = rest( 'POST', '/assets/collections', array(), array( 'name' => "Verano $run" ) )->get_data()['id'];
$cat = rest( 'POST', '/assets/categories', array(), array( 'name' => "Corporativo $run" ) )->get_data()['id'];
t( 'Colección y categoría creadas', $col > 0 && $cat > 0 );
t( 'Listado de carpetas', count( array_filter( rest( 'GET', '/assets/folders' )->get_data(), fn( $x ) => in_array( $x['id'], array( $f1, $f2, $f3 ), true ) ) ) === 3 );

section( '3. Importación de archivos' );
$cl  = rest( 'POST', '/clients', array(), array( 'trade_name' => "Cliente Assets $run" ) )->get_data()['id'];
$img = imagecreatetruecolor( 1200, 800 );
imagefill( $img, 0, 0, imagecolorallocate( $img, 200, 30, 60 ) );
ob_start();
imagepng( $img );
$png = ob_get_clean();
$a1 = $svc->import_contents( $png, "banner-principal-$run.png", array( 'folder_id' => $f2, 'client_id' => $cl, 'collection_ids' => array( $col ), 'category_id' => $cat, 'tags' => 'hero, rojo' ) );
t( 'Imagen importada como recurso', is_int( $a1 ), is_wp_error( $a1 ) ? $a1->get_error_message() : '' );
$A = rest( 'GET', '/assets/items/' . $a1 )->get_data();
t( 'Nombre derivado del archivo', "banner principal $run" === $A['name'] );
t( 'Metadatos técnicos (MIME, peso, dimensiones)', 'image/png' === $A['mime'] && $A['size'] > 0 && 1200 === $A['width'] && 800 === $A['height'] );
t( 'Tipo detectado: imagen', 'image' === $A['kind'] && $A['visual'] );
t( 'Miniatura generada (no se usa el original en galerías)', '' !== $A['thumb_url'] && $A['thumb_url'] !== $A['url'] );
t( 'PNG compartido por defecto (URL pública directa)', $A['shared'] && ! str_contains( $A['url'], '/bxc-agency/file/' ) );
t( 'Responsable = usuario que sube', (int) $A['owner_id'] === $admin->ID );
t( 'Carpeta, colección, categoría y cliente asignados', $f2 === $A['folder_id'] && array( $col ) === $A['collection_ids'] && $cat === $A['category_id'] && "Cliente Assets $run" === $A['client_name'] );
$pdf = $svc->import_contents( "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF", "brief-$run.pdf", array( 'folder_id' => $f1 ) );
$P   = rest( 'GET', '/assets/items/' . $pdf )->get_data();
t( 'PDF importado: tipo pdf, privado', 'pdf' === $P['kind'] && ! $P['shared'] && str_contains( $P['url'], '/bxc-agency/file/' ) );
$svg = $svc->import_contents( '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>', "logo-$run.svg", array( 'shared' => true ) );
$S   = is_int( $svg ) ? rest( 'GET', '/assets/items/' . $svg )->get_data() : array();
t( 'SVG: tipo gráfico y nunca público', is_int( $svg ) && 'graphic' === $S['kind'] && ! $S['shared'] );
t( 'SVG: publicar rechazado', 400 === rest( 'PUT', '/assets/items/' . $svg, array(), array( 'shared' => true ) )->get_status() );
t( 'Ejecutable rechazado', is_wp_error( $svc->import_contents( '<?php echo 1;', 'x.php' ) ) );
t( 'Sin archivo no se crea recurso', 400 === rest( 'POST', '/assets/items', array(), array( 'name' => 'Sin archivo' ) )->get_status() );
// Carga múltiple por REST (multipart simulado).
add_filter( 'bxc_assets_allow_local_upload', '__return_true' );
$tmp1 = wp_tempnam( 'a.png' ); file_put_contents( $tmp1, $png );
$tmp2 = wp_tempnam( 'b.txt' ); file_put_contents( $tmp2, 'notas' );
$tmp3 = wp_tempnam( 'c.exe' ); file_put_contents( $tmp3, 'MZ' );
$req = new WP_REST_Request( 'POST', '/bxc/v1/assets/upload' );
$req->set_file_params( array( 'files' => array( 'name' => array( "multi-$run.png", "notas-$run.txt", 'malo.exe' ), 'tmp_name' => array( $tmp1, $tmp2, $tmp3 ), 'error' => array( 0, 0, 0 ), 'size' => array( strlen( $png ), 5, 2 ) ) ) );
$req->set_param( 'folder_id', $f1 );
$req->set_param( 'campaign_id', 0 );
$up = rest_do_request( $req );
$ud = $up->get_data();
t( 'Carga múltiple: 2 creados, 1 error por archivo', 201 === $up->get_status() && 2 === count( $ud['created'] ) && 1 === count( $ud['errors'] ) && 'malo.exe' === $ud['errors'][0]['file'] );
t( 'Carga múltiple respeta carpeta destino', $f1 === $ud['created'][0]['folder_id'] );
remove_filter( 'bxc_assets_allow_local_upload', '__return_true' );
$req2 = new WP_REST_Request( 'POST', '/bxc/v1/assets/upload' );
$tmp4 = wp_tempnam( 'd.png' ); file_put_contents( $tmp4, $png );
$req2->set_file_params( array( 'files' => array( 'name' => array( 'x.png' ), 'tmp_name' => array( $tmp4 ), 'error' => array( 0 ), 'size' => array( 10 ) ) ) );
t( 'Archivo no subido por HTTP rechazado', 400 === rest_do_request( $req2 )->get_status() );
t( 'Sin archivos → 400', 400 === rest( 'POST', '/assets/upload' )->get_status() );
$ids_multi = wp_list_pluck( $ud['created'], 'id' );

section( '4. Búsqueda, filtros y orden' );
$q = fn( $p ) => rest( 'GET', '/assets/items', $p + array( 'per_page' => 50 ) )->get_data();
t( 'Búsqueda por nombre', 1 === (int) $q( array( 'search' => "banner principal $run" ) )['total'] );
t( 'Búsqueda por etiqueta', $q( array( 'search' => 'hero' ) )['total'] >= 1 );
t( 'Filtro por carpeta (sin incluir subcarpetas)', 3 === (int) $q( array( 'folder_id' => $f1 ) )['total'] && 1 === (int) $q( array( 'folder_id' => $f2 ) )['total'] );
t( 'Filtro por colección', 1 === (int) $q( array( 'collection_id' => $col ) )['total'] );
t( 'Filtro por categoría', 1 === (int) $q( array( 'category_id' => $cat ) )['total'] );
t( 'Filtro por tipo', in_array( $pdf, wp_list_pluck( $q( array( 'kind' => 'pdf' ) )['items'], 'id' ), true ) && ! in_array( $pdf, wp_list_pluck( $q( array( 'kind' => 'visual' ) )['items'], 'id' ), true ) );
t( 'Filtro por cliente', 1 === (int) $q( array( 'client_id' => $cl ) )['total'] );
$byname = wp_list_pluck( $q( array( 'folder_id' => $f1, 'orderby' => 'title', 'order' => 'asc' ) )['items'], 'name' );
$sorted = $byname; sort( $sorted, SORT_NATURAL | SORT_FLAG_CASE );
t( 'Orden por nombre', $byname === $sorted );
t( 'Paginación desde servidor', 1 === count( rest( 'GET', '/assets/items', array( 'per_page' => 1, 'page' => 2 ) )->get_data()['items'] ) );
$st = rest( 'GET', '/assets/stats' )->get_data();
t( 'Estadísticas por tipo y espacio usado', $st['bytes'] > 0 && array_sum( wp_list_pluck( $st['kinds'], 'count' ) ) === $st['active'] );

section( '5. Edición, renombrar, archivar, acciones masivas' );
$e = rest( 'PUT', '/assets/items/' . $a1, array(), array( 'name' => "Hero rojo $run", 'description' => 'Banner home', 'mime' => 'text/html', 'size' => 1 ) )->get_data();
t( 'Renombrar recurso', "Hero rojo $run" === $e['name'] );
t( 'Metadatos técnicos no editables', 'image/png' === $e['mime'] && $e['size'] > 1 );
t( 'Nombre sincronizado con el Media Manager', "Hero rojo $run" === bxc_core_service( 'media' )->get( $e['media_id'] )['title'] );
t( 'Carpeta inexistente rechazada', 400 === rest( 'PUT', '/assets/items/' . $a1, array(), array( 'folder_id' => 999999 ) )->get_status() );
$priv = rest( 'PUT', '/assets/items/' . $a1, array(), array( 'shared' => false ) )->get_data();
t( 'Dejar privado mueve el archivo a almacenamiento protegido', str_contains( $priv['url'], '/bxc-agency/file/' ) && file_exists( bxc_core_service( 'media' )->path( $priv['media_id'] ) ) );
$pub = rest( 'PUT', '/assets/items/' . $a1, array(), array( 'shared' => true ) )->get_data();
t( 'Publicar devuelve URL directa y miniatura', ! str_contains( $pub['url'], '/bxc-agency/file/' ) && file_exists( bxc_core_service( 'media' )->path( $pub['media_id'] ) ) && file_exists( bxc_core_service( 'media' )->path( $pub['media_id'], 'thumb' ) ) );
$b = rest( 'POST', '/assets/bulk', array(), array( 'ids' => $ids_multi, 'action' => 'move', 'folder_id' => $f3 ) )->get_data();
t( 'Mover en lote', 2 === $b['updated'] && 2 === (int) $q( array( 'folder_id' => $f3 ) )['total'] );
rest( 'POST', '/assets/bulk', array(), array( 'ids' => $ids_multi, 'action' => 'collect', 'collection_id' => $col ) );
t( 'Agregar a colección en lote', 3 === (int) $q( array( 'collection_id' => $col ) )['total'] );
rest( 'POST', '/assets/bulk', array(), array( 'ids' => $ids_multi, 'action' => 'archive' ) );
t( 'Archivar en lote (ocultos por defecto)', 0 === (int) $q( array( 'folder_id' => $f3 ) )['total'] && 2 === (int) $q( array( 'folder_id' => $f3, 'status' => 'archived' ) )['total'] );
rest( 'POST', '/assets/bulk', array(), array( 'ids' => $ids_multi, 'action' => 'restore' ) );
t( 'Restaurar en lote', 2 === (int) $q( array( 'folder_id' => $f3 ) )['total'] );
t( 'Acción masiva inválida → 400', 400 === rest( 'POST', '/assets/bulk', array(), array( 'ids' => $ids_multi, 'action' => 'nuke' ) )->get_status() );

section( '6. Uso desde otros módulos y dependencias' );
t( 'Registrar uso (testmod#900 usa el recurso)', is_int( $svc->use( $a1, 'testmod', 900 ) ) );
t( 'Uso idempotente', $svc->use( $a1, 'testmod', 900 ) === $svc->use( $a1, 'testmod', 900 ) );
$svc->sync_usage( 'testmod', 901, array( $a1, $pdf ) );
t( 'sync_usage asigna conjunto exacto', array( $a1, $pdf ) == $svc->used_by( 'testmod', 901 ) );
$svc->sync_usage( 'testmod', 901, array( $pdf ) );
t( 'sync_usage libera los no usados', array( $pdf ) === $svc->used_by( 'testmod', 901 ) );
$u = rest( 'GET', '/assets/items/' . $a1 . '/usage' )->get_data();
t( 'Dónde se usa (hidratado por el módulo)', 1 === count( $u['usage'] ) && 'testmod' === $u['usage'][0]['module'] && str_starts_with( $u['usage'][0]['title'], 'Registro de prueba' ) );
t( 'Uso por REST desde otro módulo', 201 === rest( 'POST', '/assets/items/' . $a1 . '/use', array(), array( 'module' => 'testmod', 'record_id' => 902 ) )->get_status() );
t( 'Uso por REST con módulo inválido → 403', 403 === rest( 'POST', '/assets/items/' . $a1 . '/use', array(), array( 'module' => 'testorphan', 'record_id' => 1 ) )->get_status() );
$sg = $svc->get( $a1 );
t( 'Servicio get(): URL, miniatura, dimensiones', $sg && $sg['url'] && $sg['thumb_url'] && 1200 === $sg['width'] && $sg['public'] );
t( 'Servicio path(): archivo local para exportaciones', file_exists( (string) $svc->path( $a1 ) ) );
$del = rest( 'DELETE', '/assets/items/' . $a1 );
t( 'Eliminar con dependencias → 409 con detalle', 409 === $del->get_status() && 2 === count( $del->get_data()['data']['usage'] ) );
t( 'Recurso intacto tras 409', null !== $svc->get( $a1 ) );

section( '7. Duplicar referencias y eliminación' );
$dup = rest( 'POST', '/assets/items/' . $a1 . '/duplicate' )->get_data();
t( 'Duplicar referencia (mismo archivo)', $dup['id'] !== $a1 && $dup['media_id'] === $sg['media_id'] );
t( 'Referencias visibles en la ficha', in_array( $dup['id'], wp_list_pluck( rest( 'GET', '/assets/items/' . $a1 . '/usage' )->get_data()['references'], 'id' ), true ) );
t( 'Eliminar referencia conserva el archivo compartido', 200 === rest( 'DELETE', '/assets/items/' . $dup['id'] )->get_status() && null !== bxc_core_service( 'media' )->get( $sg['media_id'] ) );
$path = $svc->path( $a1 );
t( 'Eliminar con confirmación explícita (force)', 200 === rest( 'DELETE', '/assets/items/' . $a1, array( 'force' => 1 ) )->get_status() );
t( 'Archivo físico y miniatura eliminados', ! file_exists( $path ) && null === bxc_core_service( 'media' )->get( $sg['media_id'] ) );
t( 'Relaciones de uso limpiadas', array() === $svc->used_by( 'testmod', 900 ) );
t( 'Auditoría de eliminación con dependencias', (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}bxc_audit WHERE module = 'assets' AND action = 'deleted_in_use' AND object_id = %s", (string) $a1 ) ) === 1 );

section( '8. Eliminar carpetas y permisos' );
$dc = rest( 'DELETE', '/assets/folders/' . $f2 )->get_data();
t( 'Eliminar carpeta: subcarpetas suben de nivel', (int) get_term( $f3, 'bxc_asset_folder' )->parent === $f1 );
t( 'Eliminar carpeta nunca borra recursos', 2 === (int) $q( array( 'folder_id' => $f3 ) )['total'] );
rest( 'DELETE', '/assets/collections/' . $col );
t( 'Eliminar colección la quita de los recursos', ! in_array( $col, rest( 'GET', '/assets/items/' . $ids_multi[0] )->get_data()['collection_ids'], true ) );
wp_set_current_user( $sub_id );
t( 'Suscriptor → 403', 403 === rest( 'GET', '/assets/items' )->get_status() && 403 === rest( 'GET', '/assets/folders' )->get_status() );
wp_set_current_user( $dev_id );
t( 'Developer puede listar y subir', 200 === rest( 'GET', '/assets/items' )->get_status() && 201 === rest( 'POST', '/assets/folders', array(), array( 'name' => "Dev $run" ) )->get_status() );
$dev = new WP_User( $dev_id );
$dev->add_cap( 'bxc_assets_delete', false );
wp_set_current_user( 0 ); wp_set_current_user( $dev_id );
t( 'Sin capacidad de eliminar → 403', 403 === rest( 'DELETE', '/assets/items/' . $pdf )->get_status() );
$dev->remove_cap( 'bxc_assets_delete' );
wp_set_current_user( $admin->ID );
$sum = rest( 'GET', '/dashboard' )->get_data();
$ai  = array_values( array_filter( $sum['indicators'], fn( $i ) => 'assets' === $i['key'] ) )[0] ?? array();
t( 'Indicador global "Recursos disponibles"', ! empty( $ai['available'] ) && (int) $ai['value'] >= 4 );

// Limpieza
foreach ( array_merge( array( $pdf, $svg ), $ids_multi ) as $x ) {
	rest( 'DELETE', '/assets/items/' . $x, array( 'force' => 1 ) );
}
foreach ( get_terms( array( 'taxonomy' => array( 'bxc_asset_folder', 'bxc_asset_category', 'bxc_asset_collection' ), 'hide_empty' => false ) ) as $tm ) {
	if ( str_contains( $tm->name, $run ) || in_array( $tm->term_id, array( $f1, $f3 ), true ) ) {
		wp_delete_term( $tm->term_id, $tm->taxonomy );
	}
}
wp_delete_post( $cl, true );
done();
