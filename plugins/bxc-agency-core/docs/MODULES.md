# Desarrollo de módulos BXC Agency

Cada aplicación es un plugin independiente que depende del Core mediante contratos. Plantilla mínima funcional: `tests/fixtures/bxc-test-module.php`.

## 1. Comprobar el Core sin errores fatales
```php
add_action( 'plugins_loaded', function () {
    if ( ! function_exists( 'bxc_core_is_compatible' ) || ! bxc_core_is_compatible( '1.1.0' ) ) {
        add_action( 'admin_notices', fn() => print '<div class="notice notice-error"><p>BXC EMMS requiere BXC Agency Core 1.1.0 o superior.</p></div>' );
        return; // No inicializar.
    }
    // … registrar el módulo (paso 2).
} );
```

## 2. Registrar el módulo
```php
add_action( 'bxc_core_register_modules', function ( \BXC\Core\Modules\ModuleRegistry $r ) {
    $r->register( [
        'id'            => 'emms',                 // único, [a-z0-9_]
        'name'          => 'EMMS',
        'version'       => '1.0.0',
        'requires_core' => '1.0.0',
        'description'   => 'Generador profesional de emailings',
        'icon'          => 'mail',                 // ver Icons.php o filtro bxc_core_icons
        'route'         => 'emms',                 // /bxc-agency/emms
        'group'         => 'marketing',            // marketing | management | monitoring
        'order'         => 10,
        'capabilities'  => [ 'bxc_emms_use' => 'Usar EMMS', 'bxc_emms_publish' => 'Publicar emailings' ],
        'access_cap'    => 'bxc_emms_use',         // por defecto, la primera capacidad
        'services'      => [ 'renderer' => [ 'factory' => fn() => new Renderer(), 'contract' => RendererInterface::class ] ], // → bxc_core_service( 'emms.renderer' )
        'summary'       => fn() => [ 'count' => 120, 'status' => 'ok', 'metrics' => [ 'emailings' => 120 ] ],
        'resolver'      => fn( array $ids ) => [ /* id => [ 'title' => '', 'route' => 'emms/12', 'thumb' => '', 'available' => true ] */ ],
        'assets'        => [ 'script' => plugins_url( 'assets/emms.js', __FILE__ ), 'style' => plugins_url( 'assets/emms.css', __FILE__ ) ],
        // Opcional (1.5.0): 'lib' / 'lib_style' = biblioteca cargada antes de script/style.
    ] );
} );
```
Reglas: identificadores y rutas únicos; las capacidades deben empezar por `bxc_`; un módulo no puede sobrescribir servicios del Core ni de otro módulo; registrar fuera del hook se rechaza. Los errores quedan en *Configuración → Módulos* y en `bxc_logs`.

## 3. Interfaz
El script del módulo registra vistas con el framework del Core y usa solo clases del Design System (`.bxc-*`). Estilos propios: prefijo `.bxc-{modulo}-*`, solo tokens (`var(--bxc-…)`).
```js
BXC.registerView( 'emms', { title: 'EMMS', render( ctx ) {
    ctx.el.append( BXC.pageHead( { title: 'Emailings' } ), BXC.dataList( { endpoint: 'emms/items', tile: ( it ) => …, columns: [ … ] } ) );
} } );
BXC.registerView( 'emms/:id', { title: 'Emailing', async render( ctx ) { … ctx.params.id … } } );
```
Utilidades: `BXC.api`, `BXC.dataList` (paginación servidor, búsqueda, filtros, orden, tabla/galería), `BXC.modal`, `BXC.confirm`, `BXC.toast`, `BXC.field`, `BXC.clientPicker`, `BXC.barsChart`, `BXC.lineChart`, `BXC.statusBadge`, `BXC.copy`, `BXC.download`, `BXC.can`.

## 4. REST
Registrar rutas propias en `bxc_core_rest_init` con `permission_callback => \BXC\Core\Security\Access::rest( 'bxc_emms_use' )` (sesión + capacidad + rate limiting) y usar `\BXC\Core\Support\Pagination` para listados.

## 5. Servicios del Core
```php
$client_id = bxc_core_service( 'clients' )->create( [ 'trade_name' => 'Acme' ] );
bxc_core_service( 'relations' )->relate( 'emms', $emailing_id, 'clients', $client_id, 'client' );
$url   = bxc_core_service( 'utm' )->build( 'https://acme.cl', [ 'utm_source' => 'newsletter', 'utm_medium' => 'email', 'utm_campaign' => 'verano' ] );
$media = bxc_core_service( 'media' )->store_contents( $zip_bytes, 'emailing.zip', [ 'module' => 'emms', 'client_id' => $client_id ] );
bxc_core_service( 'notifications' )->notify( [ 'module' => 'timeup', 'level' => 'critical', 'title' => 'Sitio caído', 'group_key' => 'down:42' ] );
bxc_core_service( 'scheduler' )->register_job( 'timeup.check', [ $checker, 'run' ], 3 );
bxc_core_service( 'audit' )->log( 'emms', 'published', 'Emailing publicado', 'emailing', $id );
bxc_core_service( 'events' )->emit( 'emailing.created', [ 'id' => $id ] );
bxc_core_service( 'summary' )->invalidate( 'emms' ); // tras cambios que alteran el resumen
```

## 6. Instalación propia
Cada módulo gestiona sus tablas con migraciones versionadas e idempotentes (opción `bxc_{id}_db_version`), no elimina datos al desactivarse y escucha `client.deleted` para desvincular sus registros.

## 7. Registros estándar (Core 1.1.0)
```php
$type = new \BXC\Core\Records\RecordType( [
    'module' => 'emms', 'post_type' => 'bxc_emailing', 'label' => 'Emailing', 'event_prefix' => 'emms',
    'title_field' => 'name', 'statuses' => [ 'draft' => 'Borrador', 'archived' => 'Archivado' ], 'archived_status' => 'archived',
    'fields' => [ 'name' => [ 'type' => 'string', 'required' => true ], 'design' => [ 'type' => 'json', 'sanitize' => [ Design::class, 'sanitize' ] ] ],
    'hooks'  => [ 'validate' => …, 'after_save' => …, 'format' => …, 'before_delete' => … ],
] );
add_action( 'init', [ $type, 'register_post_type' ] );
add_action( 'bxc_core_rest_init', fn() => ( new \BXC\Core\Records\RecordsController( $type, 'emms', [ 'read' => 'bxc_emms_view', 'edit' => 'bxc_emms_edit', 'delete' => 'bxc_emms_delete' ], 'emms' ) )->register() );
```
Tipos de campo: `string`, `text`, `int`, `float`, `bool`, `url`, `email`, `color`, `enum`, `date`, `tags`, `ids`, `json` (+ `sanitize` propio). `client_id` es común y crea la relación con el cliente automáticamente (desde 1.5.0 no existe `campaign_id`). Hooks: `validate( $d, $current, $input )` → datos o `WP_Error`; `after_save( $id, $rec, $new, $prev )`; `format( $rec )`; `before_delete( $id, $rec, $opts )` → `true` o `WP_Error` (409 para bloquear).

## 8. Dependencias, vistas públicas y acciones cruzadas
- `'requires_modules' => [ 'qr' ]` en el registro + cabecera `Requires Plugins:`.
- `'public' => fn( string $token, string $variant ): bool` atiende `/bxc-agency/p/{id}/{token}/{variante}`; generar el token con `/{base}/items/{id}/public`.
- JS: `BXC.registerRecordAction( ( module, record ) => node|null )` añade botones en fichas de otros módulos (p. ej. "Generar QR" en URL).
- Respuestas de archivo: `return \BXC\Core\Rest\RestApi::raw( $bytes, 'image/png', 'qr.png' );`
