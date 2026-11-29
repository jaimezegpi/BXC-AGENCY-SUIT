<?php
/**
 * Pruebas del actualizador desde GitHub (Core y DATA-LINK). La API de GitHub se simula con `pre_http_request`.
 *
 *   wp eval-file wp-content/plugins/bxc-agency-core/tests/updater.php [dir-paquetes]
 *
 * dir-paquetes (opcional): carpeta con ZIP `{slug}-{versión}.zip` de versiones superiores a las instaladas.
 * Con él se ejecuta además la actualización real (Plugin_Upgrader y actualización automática) y se compara
 * el contenido de las tablas bxc antes y después. Modifica los plugins instalados: reinstalar después.
 * Funciona con el Core activo (gestiona Core y módulos; DATA-LINK con su propio actualizador) y con solo DATA-LINK activo.
 */

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
require_once ABSPATH . 'wp-admin/includes/update.php';
require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

$GLOBALS['bxc_t'] = array( 'ok' => 0, 'ko' => 0 );
function bxcu_t( string $name, bool $ok, string $extra = '' ): void {
	$GLOBALS['bxc_t'][ $ok ? 'ok' : 'ko' ]++;
	WP_CLI::log( ( $ok ? '  OK  ' : '  KO  ' ) . $name . ( $ok || '' === $extra ? '' : ' → ' . $extra ) );
}

$pkg_dir = isset( $args[0] ) ? rtrim( (string) $args[0], '/' ) : '';
$repo    = 'jaimezegpi/bxc-agency-suit';
$api     = 'https://api.github.com/repos/' . $repo;
$core_on = function_exists( 'bxc_core' );
$dl_on   = defined( 'BXC_DATALINK_VERSION' );
WP_CLI::log( 'Modo: ' . ( $core_on ? 'Core activo' : 'sin Core' ) . ( $dl_on ? ' + DATA-LINK activo' : '' ) );

$installed = array();
foreach ( get_plugins() as $file => $data ) {
	if ( 0 === strpos( $file, 'bxc-agency-' ) ) {
		$installed[ dirname( $file ) ] = array( 'file' => $file, 'version' => $data['Version'], 'uri' => $data['UpdateURI'] );
	}
}
$packages = array();
if ( '' !== $pkg_dir ) {
	foreach ( glob( $pkg_dir . '/*.zip' ) as $zip ) {
		if ( preg_match( '/^(bxc-[a-z0-9-]+)-(\d+\.\d+\.\d+)\.zip$/', basename( $zip ), $m ) ) {
			$packages[ $m[1] ] = array( 'version' => $m[2], 'zip' => $zip );
		}
	}
}

// ---------------------------------------------------------------------------------------------------
// Simulación de GitHub.
// ---------------------------------------------------------------------------------------------------
$GLOBALS['bxcu'] = array( 'releases' => array(), 'status' => 200, 'log' => array(), 'files' => array() );

function bxcu_release( string $slug, string $version, array $extra = array() ): array {
	$id                              = crc32( $slug . $version );
	$name                            = $slug . '-' . $version . '.zip';
	$GLOBALS['bxcu']['files'][ $id ] = $name;
	return array_merge(
		array(
			'tag_name'     => $slug . '-v' . $version,
			'draft'        => false,
			'prerelease'   => false,
			'html_url'     => 'https://github.com/jaimezegpi/bxc-agency-suit/releases/tag/' . $slug . '-v' . $version,
			'published_at' => '2026-11-29T12:00:00Z',
			'body'         => "- Cambio de prueba **$version**.\n\n<!-- bxc-meta {\"requires\":\"6.4\",\"requires_php\":\"8.1\",\"tested\":\"6.8\"} -->",
			'assets'       => array(
				array(
					'name'                 => $name,
					'url'                  => 'https://api.github.com/repos/jaimezegpi/bxc-agency-suit/releases/assets/' . $id,
					'browser_download_url' => 'https://github.com/jaimezegpi/bxc-agency-suit/releases/download/' . $slug . '-v' . $version . '/' . $name,
				),
			),
		),
		$extra
	);
}

add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) use ( $api, $pkg_dir ) {
		$h   = array_change_key_case( (array) ( $args['headers'] ?? array() ) );
		$log = array( 'url' => $url, 'auth' => $h['authorization'] ?? '', 'accept' => $h['accept'] ?? '', 'redirection' => $args['redirection'] ?? null );
		$GLOBALS['bxcu']['log'][] = $log;
		$resp = static fn( int $code, string $body = '', array $headers = array() ) => array( 'headers' => $headers, 'body' => $body, 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => $args['filename'] ?? null );
		$file = static function ( string $name ) use ( $args, $pkg_dir, $resp ) {
			$src = $pkg_dir . '/' . $name;
			if ( '' === $pkg_dir || ! is_readable( $src ) ) {
				return $resp( 404 );
			}
			if ( ! empty( $args['filename'] ) ) {
				copy( $src, $args['filename'] );
				return $resp( 200 );
			}
			return $resp( 200, (string) file_get_contents( $src ) );
		};
		if ( 0 === strpos( $url, 'https://api.wordpress.org/plugins/update-check/' ) ) {
			return $resp( 200, wp_json_encode( array( 'plugins' => array(), 'translations' => array(), 'no_update' => array() ) ) );
		}
		if ( 0 === strpos( $url, 'https://api.wordpress.org/' ) ) {
			return $resp( 404 );
		}
		if ( 0 === strpos( $url, $api . '/releases?' ) ) {
			$code = (int) $GLOBALS['bxcu']['status'];
			return $resp( $code, 200 === $code ? wp_json_encode( $GLOBALS['bxcu']['releases'] ) : '{"message":"error"}' );
		}
		if ( preg_match( '#^' . preg_quote( $api, '#' ) . '/releases/assets/(\d+)$#', $url, $m ) ) {
			if ( '' === $log['auth'] ) {
				return $resp( 404 );
			}
			$name = $GLOBALS['bxcu']['files'][ (int) $m[1] ] ?? 'x';
			return $resp( 302, '', array( 'location' => 'https://objects.githubusercontent.com/signed/' . $name . '?X-Sig=abc' ) );
		}
		if ( preg_match( '#^https://objects\.githubusercontent\.com/signed/([^?]+)\?#', $url, $m ) ) {
			return '' !== $log['auth'] ? $resp( 400 ) : $file( $m[1] );
		}
		if ( preg_match( '#^https://github\.com/jaimezegpi/bxc-agency-suit/releases/download/[^/]+/(.+)$#', $url, $m ) ) {
			return $file( $m[1] );
		}
		return $resp( 599, 'bloqueado en pruebas' );
	},
	10,
	3
);

function bxcu_requests( string $needle ): int {
	return count( array_filter( $GLOBALS['bxcu']['log'], static fn( $l ) => false !== strpos( $l['url'], $needle ) ) );
}

function bxcu_check(): object {
	delete_site_transient( 'update_plugins' );
	wp_clean_plugins_cache( false );
	wp_update_plugins();
	return get_site_transient( 'update_plugins' );
}

$updaters = array();
if ( $core_on ) {
	$updaters['core'] = bxc_core()->container()->get( 'updater' );
}
if ( $dl_on ) {
	$updaters['datalink'] = new \BXC\DataLink\Updater( static fn( string $f ): bool => 'bxc-agency-datalink/bxc-agency-datalink.php' === $f );
}
$any = reset( $updaters );
foreach ( $updaters as $u ) {
	$u->flush();
}

// ---------------------------------------------------------------------------------------------------
WP_CLI::log( '1. Cabeceras y copia del actualizador' );
foreach ( $installed as $slug => $p ) {
	bxcu_t( "$slug: Update URI del repositorio", 'https://github.com/' . $repo === $p['uri'], $p['uri'] );
}
$core_src = WP_PLUGIN_DIR . '/bxc-agency-core/src/Update/GitHubUpdater.php';
$dl_src   = WP_PLUGIN_DIR . '/bxc-agency-datalink/src/Updater.php';
if ( is_readable( $core_src ) && is_readable( $dl_src ) ) {
	$norm = static fn( $s ) => preg_replace( array( '/^namespace [^;]+;/m', '/^final class \w+ /m' ), array( 'namespace X;', 'final class X ' ), $s );
	bxcu_t( 'Copia de DATA-LINK idéntica a la del Core', $norm( file_get_contents( $core_src ) ) === $norm( file_get_contents( $dl_src ) ) );
}

// ---------------------------------------------------------------------------------------------------
WP_CLI::log( '2. Lectura de releases' );
$body   = array(
	bxcu_release( 'bxc-agency-url', '9.0.0', array( 'draft' => true ) ),
	bxcu_release( 'bxc-agency-url', '8.0.0', array( 'prerelease' => true ) ),
	bxcu_release( 'bxc-agency-url', '7.0.0', array( 'assets' => array() ) ),
	bxcu_release( 'bxc-agency-url', '1.2.0' ),
	bxcu_release( 'bxc-agency-url', '1.10.0' ),
	bxcu_release( 'bxc-agency-url', '1.9.3' ),
	array( 'tag_name' => 'v2.0.0', 'assets' => array() ),
	array( 'tag_name' => 'otro-plugin-v1.0.0', 'assets' => array( array( 'name' => 'otro-plugin-1.0.0.zip', 'browser_download_url' => 'x' ) ) ),
	'basura',
	bxcu_release( 'bxc-agency-qr', '1.0.5', array( 'body' => 'Sin metadatos' ) ),
);
$parsed = $any->parse( $body );
$vers   = wp_list_pluck( wp_list_filter( $parsed, array( 'slug' => 'bxc-agency-url' ) ), 'version' );
bxcu_t( 'Ignora borradores, prerreleases, sin adjunto y etiquetas ajenas', array( '1.2.0', '1.10.0', '1.9.3' ) === array_values( $vers ), implode( ',', $vers ) );
$GLOBALS['bxcu']['releases'] = $body;
$any->flush();
$latest = $any->latest( 'bxc-agency-url' );
bxcu_t( 'Elige la versión más alta (1.10.0 > 1.9.3, comparación semántica)', '1.10.0' === ( $latest['version'] ?? '' ) );
bxcu_t( 'Metadatos bxc-meta leídos y retirados de las notas', '8.1' === ( $latest['meta']['requires_php'] ?? '' ) && false === strpos( $latest['notes'], 'bxc-meta' ) );
$qr = $any->latest( 'bxc-agency-qr' );
bxcu_t( 'Sin bxc-meta: metadatos vacíos', is_array( $qr ) && array() === $qr['meta'] );
bxcu_t( 'Sin token: paquete por enlace público', 0 === strpos( (string) ( $latest['package'] ?? '' ), 'https://github.com/' . $repo . '/releases/download/' ) );
bxcu_t( 'Slug sin versiones: null', null === $any->latest( 'bxc-agency-inexistente' ) );

// ---------------------------------------------------------------------------------------------------
WP_CLI::log( '3. Caché y errores' );
$any->flush();
$GLOBALS['bxcu']['log'] = array();
foreach ( $updaters as $u ) {
	$u->releases();
}
$any->releases();
bxcu_t( 'Una sola consulta a la API para todas las instancias (caché compartida)', 1 === bxcu_requests( '/releases?' ), (string) bxcu_requests( '/releases?' ) );
bxcu_t( 'Cabeceras de la API sin token', 'application/vnd.github+json' === $GLOBALS['bxcu']['log'][0]['accept'] && '' === $GLOBALS['bxcu']['log'][0]['auth'] );
$_GET['force-check'] = '1';
wp_set_current_user( 1 );
foreach ( $updaters as $u ) {
	$u->maybe_flush_on_force_check();
}
unset( $_GET['force-check'] );
$any->releases();
bxcu_t( '«Buscar de nuevo» vacía la caché', 2 === bxcu_requests( '/releases?' ) );
$GLOBALS['bxcu']['status'] = 500;
$any->flush();
bxcu_t( 'Error HTTP: sin versiones', array() === $any->releases() );
bxcu_t( 'Error HTTP: queda registrado', 'HTTP 500' === $any->last_error(), $any->last_error() );
$n = bxcu_requests( '/releases?' );
$any->releases();
bxcu_t( 'Error HTTP: no reintenta en cada carga (caché de error)', bxcu_requests( '/releases?' ) === $n );
$GLOBALS['bxcu']['status'] = 200;
$any->flush();
$any->releases();
bxcu_t( 'Consulta correcta borra el error', '' === $any->last_error() );

// ---------------------------------------------------------------------------------------------------
WP_CLI::log( '4. Integración con el actualizador nativo' );
$next = static function ( string $v ): string {
	$a = explode( '.', $v );
	$a[2] = (string) ( (int) $a[2] + 1 );
	return implode( '.', $a );
};
$rel = array();
foreach ( $installed as $slug => $p ) {
	$rel[] = bxcu_release( $slug, $p['version'] ); // Versión igual a la instalada.
	if ( 'bxc-agency-tasks' !== $slug ) {
		$rel[] = bxcu_release( $slug, $packages[ $slug ]['version'] ?? $next( $p['version'] ) );
	}
}
$GLOBALS['bxcu']['releases'] = $rel;
$GLOBALS['bxcu']['log']      = array();
foreach ( $updaters as $u ) {
	$u->flush();
}
$tr = bxcu_check();
bxcu_t( 'Una sola consulta a GitHub en wp_update_plugins()', 1 === bxcu_requests( '/releases?' ), (string) bxcu_requests( '/releases?' ) );
$expected_managed = array();
foreach ( $installed as $slug => $p ) {
	$active = is_plugin_active( $p['file'] );
	if ( 'bxc-agency-datalink' === $slug ) {
		$expected_managed[ $slug ] = $dl_on || $core_on;
	} else {
		$expected_managed[ $slug ] = $core_on;
	}
}
foreach ( $installed as $slug => $p ) {
	$file = $p['file'];
	if ( ! $expected_managed[ $slug ] ) {
		bxcu_t( "$slug: sin gestor activo, sin actualización", ! isset( $tr->response[ $file ] ) );
		continue;
	}
	if ( 'bxc-agency-tasks' === $slug ) {
		bxcu_t( "$slug: misma versión ⇒ en no_update", isset( $tr->no_update[ $file ] ) && ! isset( $tr->response[ $file ] ) );
		continue;
	}
	$r = $tr->response[ $file ] ?? null;
	$want = $packages[ $slug ]['version'] ?? $next( $p['version'] );
	bxcu_t( "$slug: actualización $want disponible", is_object( $r ) && $want === $r->new_version && $slug === $r->slug && '' !== $r->package, is_object( $r ) ? $r->new_version : 'ninguna' );
}
$GLOBALS['bxcu']['releases'] = array();
foreach ( $updaters as $u ) {
	$u->flush();
}
$tr0 = bxcu_check();
$ok  = true;
foreach ( $installed as $slug => $p ) {
	$ok = $ok && ( ! $expected_managed[ $slug ] || ( isset( $tr0->no_update[ $p['file'] ] ) && ! isset( $tr0->response[ $p['file'] ] ) ) );
}
bxcu_t( 'Sin versiones publicadas: en no_update (WordPress muestra el interruptor de auto-actualización)', $ok );
$probe0 = $core_on ? 'bxc-agency-tasks' : 'bxc-agency-datalink';
$info0  = plugins_api( 'plugin_information', (object) array( 'slug' => $probe0 ) );
bxcu_t( 'Sin versiones publicadas: «Ver detalles» muestra la versión instalada', is_object( $info0 ) && ! is_wp_error( $info0 ) && $installed[ $probe0 ]['version'] === $info0->version );
$GLOBALS['bxcu']['releases'] = $rel;
foreach ( $updaters as $u ) {
	$u->flush();
}
$tr    = bxcu_check();
$hello = 'hello.php';
bxcu_t( 'Plugin ajeno no gestionado', ! isset( $tr->response[ $hello ] ) );
if ( isset( $tr->response['bxc-agency-url/bxc-agency-url.php'] ) ) {
	$r = $tr->response['bxc-agency-url/bxc-agency-url.php'];
	$wpv = preg_replace( '/-.*$/', '', get_bloginfo( 'version' ) );
	bxcu_t( 'Requisitos en la respuesta; «Tested up to: 6.8» cubre 6.8.x', '6.4' === $r->requires && '8.1' === $r->requires_php && ( 0 === strpos( $wpv . '.', '6.8.' ) ? $wpv : '6.8' ) === $r->tested, $r->tested );
}

// Plugin ajeno con otra Update URI de github.com: no lo toca ninguna instancia.
$foreign = array( 'UpdateURI' => 'https://github.com/otro/repo', 'Version' => '1.0.0' );
$ok      = true;
foreach ( $updaters as $u ) {
	$ok = $ok && false === $u->filter_update( false, $foreign, 'bxc-agency-url/bxc-agency-url.php' );
}
bxcu_t( 'Otra Update URI en github.com: se ignora', $ok );
$prev = array( 'version' => 'x' );
bxcu_t( 'Respeta una respuesta previa de otro filtro', $prev === $any->filter_update( $prev, array( 'UpdateURI' => 'https://github.com/' . $repo ), 'bxc-agency-url/bxc-agency-url.php' ) );

if ( $core_on && $dl_on ) {
	$f  = 'bxc-agency-datalink/bxc-agency-datalink.php';
	$pd = get_plugins()[ $f ];
	bxcu_t( 'Con ambos activos, DATA-LINK lo gestiona su propio actualizador y no el Core', ! $updaters['core']->manages( $f, $pd ) && $updaters['datalink']->manages( $f, $pd ) );
}

// Ventana de detalles.
$probe = $core_on ? 'bxc-agency-url' : 'bxc-agency-datalink';
$info  = plugins_api( 'plugin_information', (object) array( 'slug' => $probe ) );
bxcu_t( '«Ver detalles»: versión y notas desde la release', is_object( $info ) && ! is_wp_error( $info ) && version_compare( $info->version, $installed[ $probe ]['version'], '>' ) && false !== strpos( $info->sections['changelog'], '<strong>' ), is_wp_error( $info ) ? $info->get_error_message() : '' );
$info2 = $any->filter_info( false, 'plugin_information', (object) array( 'slug' => 'akismet' ) );
bxcu_t( '«Ver detalles» de un plugin ajeno: no interviene', false === $info2 );

// Auto-actualización: el usuario decide salvo BXC_UPDATER_AUTO.
$item = (object) array( 'plugin' => $installed[ $probe ]['file'] );
bxcu_t( 'Sin BXC_UPDATER_AUTO respeta la elección (null/false/true)', null === $any->filter_auto_update( null, $item ) && false === $any->filter_auto_update( false, $item ) && true === $any->filter_auto_update( true, $item ) );
bxcu_t( 'Filtro de auto-actualización no toca plugins ajenos', false === $any->filter_auto_update( false, (object) array( 'plugin' => 'hello.php' ) ) );

// ---------------------------------------------------------------------------------------------------
WP_CLI::log( '5. Repositorio privado (token)' );
add_filter( 'bxc_updater_token', $tok = static fn() => 'ghp_prueba123' );
$GLOBALS['bxcu']['log'] = array();
$any->flush();
$lt = $any->latest( $probe );
$api_call = $GLOBALS['bxcu']['log'][0] ?? array();
bxcu_t( 'Token enviado a la API de releases', 'Bearer ghp_prueba123' === ( $api_call['auth'] ?? '' ) );
bxcu_t( 'Con token: paquete por la API de adjuntos', 0 === strpos( (string) ( $lt['package'] ?? '' ), $api . '/releases/assets/' ) );
if ( isset( $packages[ $probe ] ) ) {
	$GLOBALS['bxcu']['log'] = array();
	$tmp  = $any->pre_download( false, $lt['package'] );
	$log  = $GLOBALS['bxcu']['log'];
	bxcu_t( 'Descarga privada: archivo obtenido', is_string( $tmp ) && is_file( $tmp ) && filesize( $tmp ) === filesize( $packages[ $probe ]['zip'] ), is_wp_error( $tmp ) ? $tmp->get_error_message() : '' );
	bxcu_t( 'Descarga privada: token y octet-stream solo en la API, sin seguir redirección', 'Bearer ghp_prueba123' === ( $log[0]['auth'] ?? '' ) && 'application/octet-stream' === ( $log[0]['accept'] ?? '' ) && 0 === $log[0]['redirection'] );
	bxcu_t( 'Descarga privada: URL firmada sin token', isset( $log[1] ) && false !== strpos( $log[1]['url'], 'objects.githubusercontent.com' ) && '' === $log[1]['auth'] );
	if ( is_string( $tmp ) ) {
		@unlink( $tmp ); // phpcs:ignore
	}
}
bxcu_t( 'pre_download no interviene en otros paquetes', false === $any->pre_download( false, 'https://downloads.wordpress.org/plugin/akismet.zip' ) );
remove_filter( 'bxc_updater_token', $tok );
$deny = $any->pre_download( false, $api . '/releases/assets/1' );
bxcu_t( 'Sin token no intercepta descargas de la API', false === $deny );
$any->flush();

// ---------------------------------------------------------------------------------------------------
if ( ! $packages ) {
	WP_CLI::log( '(Sin carpeta de paquetes: se omite la actualización real.)' );
} else {
	WP_CLI::log( '6. Actualización real y conservación de datos' );
	global $wpdb;
	// Huella de los datos: por tabla, número de filas y hash de las filas existentes (las tablas de registro solo crecen:
	// DATA-LINK y el Core anotan la propia actualización, así que se comparan las filas que ya estaban).
	$snapshot = static function ( array $limits = array() ) use ( $wpdb ): array {
		$out = array();
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'bxc' ) . '%' ) ) as $t ) {
			$n            = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$t`" ); // phpcs:ignore
			$lim          = $limits[ $t . '#n' ] ?? $n;
			$out[ $t . '#n' ] = $n;
			$out[ $t ]    = md5( wp_json_encode( $wpdb->get_results( "SELECT * FROM `$t` ORDER BY 1 LIMIT " . (int) $lim, ARRAY_N ) ) ); // phpcs:ignore
		}
		$out['posts'] = md5( wp_json_encode( $wpdb->get_results( "SELECT ID, post_type, post_title, post_content, post_status FROM {$wpdb->posts} WHERE post_type LIKE 'bxc%' ORDER BY ID", ARRAY_N ) ) );
		$out['meta']  = md5( wp_json_encode( $wpdb->get_results( "SELECT m.post_id, m.meta_key, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type LIKE 'bxc%' ORDER BY m.meta_id", ARRAY_N ) ) );
		foreach ( $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'bxc%' AND option_name NOT LIKE '%version%' ORDER BY option_name", ARRAY_N ) as $row ) { // phpcs:ignore
			$out[ 'opt:' . $row[0] ] = md5( $row[1] );
		}
		return $out;
	};
	$append_only = array( $wpdb->prefix . 'bxc_dl_activity', $wpdb->prefix . 'bxc_logs', $wpdb->prefix . 'bxc_audit', $wpdb->prefix . 'bxc_dl_log' );
	$rel = array();
	foreach ( $packages as $slug => $p ) {
		$rel[] = bxcu_release( $slug, $p['version'] );
	}
	$GLOBALS['bxcu']['releases'] = $rel;
	$any->flush();
	$tr = bxcu_check();

	$before      = $snapshot();
	$rows        = array_sum( array_filter( $before, 'is_int' ) );
	$active      = get_option( 'active_plugins' );
	$auto_slug   = isset( $packages['bxc-agency-datalink'] ) && $dl_on ? 'bxc-agency-datalink' : null;
	$manual      = array();
	foreach ( $packages as $slug => $p ) {
		if ( isset( $installed[ $slug ] ) && $slug !== $auto_slug && isset( $tr->response[ $installed[ $slug ]['file'] ] ) ) {
			$manual[] = $installed[ $slug ]['file'];
		}
	}
	bxcu_t( 'Datos sembrados antes de actualizar', $rows > 0, (string) $rows );

	// Actualización manual (como «Actualizar ahora» / wp plugin update).
	$up  = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
	$res = $up->bulk_upgrade( $manual );
	wp_clean_plugins_cache( true );
	$all = get_plugins();
	foreach ( $manual as $file ) {
		$slug = dirname( $file );
		bxcu_t( "$slug: actualizado a " . $packages[ $slug ]['version'], isset( $all[ $file ] ) && $packages[ $slug ]['version'] === $all[ $file ]['Version'] && true === ( $res[ $file ] ?? null ) || is_array( $res[ $file ] ?? null ), $all[ $file ]['Version'] ?? 'falta' );
	}

	// Actualización automática nativa (opción auto_update_plugins activada por el usuario).
	if ( $auto_slug ) {
		$file = $installed[ $auto_slug ]['file'];
		update_site_option( 'auto_update_plugins', array( $file ) );
		$tr   = bxcu_check(); // La actualización manual anterior vacía la caché de actualizaciones, como en WordPress.
		$item = $tr->response[ $file ] ?? null;
		bxcu_t( 'Auto-actualización activada por el usuario: WordPress la aplicaría', is_object( $item ) && true === apply_filters( 'auto_update_plugin', in_array( $file, (array) get_site_option( 'auto_update_plugins', array() ), true ), $item ) );
		if ( is_object( $item ) ) {
			// Como en el evento de WP-Cron wp_maybe_auto_update (el plugin sigue activo y WordPress verifica el sitio tras actualizar).
			add_filter( 'wp_doing_cron', '__return_true' );
			$au = new WP_Automatic_Updater();
			$r  = $au->update( 'plugin', $item );
			remove_filter( 'wp_doing_cron', '__return_true' );
			if ( true !== $r ) {
				WP_CLI::log( '    resultado: ' . wp_json_encode( is_wp_error( $r ) ? $r->get_error_messages() : $r ) );
			}
			wp_clean_plugins_cache( true );
			$all = get_plugins();
			bxcu_t( "$auto_slug: actualizado automáticamente a " . $packages[ $auto_slug ]['version'], $packages[ $auto_slug ]['version'] === ( $all[ $file ]['Version'] ?? '' ), is_wp_error( $r ) ? $r->get_error_message() : ( $all[ $file ]['Version'] ?? 'falta' ) );
		}
		delete_site_option( 'auto_update_plugins' );
	}

	$after = $snapshot( $before );
	bxcu_t( 'Plugins activos sin cambios', array_values( $active ) === array_values( get_option( 'active_plugins' ) ) );
	$diff = array();
	foreach ( array_keys( $before + $after ) as $k ) {
		$table = preg_replace( '/#n$/', '', $k );
		if ( ( $before[ $k ] ?? null ) === ( $after[ $k ] ?? null ) ) {
			continue;
		}
		if ( $table !== $k && in_array( $table, $append_only, true ) && $after[ $k ] >= $before[ $k ] ) {
			continue; // Registros nuevos en tablas de registro.
		}
		$diff[] = $k;
	}
	bxcu_t( "Datos intactos tras la actualización ($rows filas en tablas bxc, entradas, metadatos y opciones)", array() === $diff, implode( ', ', $diff ) );
	foreach ( $manual as $file ) {
		bxcu_t( dirname( $file ) . ': en su carpeta', is_file( WP_PLUGIN_DIR . '/' . $file ) );
	}
	$stray = array_filter( glob( WP_PLUGIN_DIR . '/bxc-agency-*', GLOB_ONLYDIR ), static fn( $d ) => ! isset( $installed[ basename( $d ) ] ) );
	bxcu_t( 'Paquete con otra carpeta raíz (p. ej. «-main») instalado en la carpeta del plugin, sin carpetas sobrantes', array() === $stray, implode( ', ', $stray ) );
	$tr = bxcu_check();
	$pending = array_filter( array_keys( (array) $tr->response ), static fn( $f ) => 0 === strpos( $f, 'bxc-agency-' ) );
	bxcu_t( 'Tras actualizar no quedan actualizaciones pendientes', array() === $pending, implode( ', ', $pending ) );
}

foreach ( $updaters as $u ) {
	$u->flush();
}
delete_site_transient( 'update_plugins' );
WP_CLI::log( sprintf( 'Resultado: %d/%d', $GLOBALS['bxc_t']['ok'], $GLOBALS['bxc_t']['ok'] + $GLOBALS['bxc_t']['ko'] ) );
if ( $GLOBALS['bxc_t']['ko'] ) {
	WP_CLI::halt( 1 );
}
