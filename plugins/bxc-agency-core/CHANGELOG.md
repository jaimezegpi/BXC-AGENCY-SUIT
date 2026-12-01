# Changelog

## 1.5.0 — 2026-12-01
Retiro de CAMPAIGNS, TASKS, ASSETS y DATA-LINK; DATA-VIEWER se conecta a STATS (suite paso 6). Sin cambios de esquema.
- **Registros**: `campaign_id` deja de ser campo común de `RecordType` (ya no se valida, guarda ni devuelve); las relaciones automáticas solo enlazan clientes. `RecordsController` ya no acepta el filtro `campaign_id`. Los valores `_bxc_campaign_id` existentes quedan en la base, sin uso.
- **UTM**: `utm->compose( $url, $utm, $custom )` sin herencia de campaña; `POST /utm/compose` ignora `campaign_id`/`inherit`; `inherited` se devuelve vacío por compatibilidad. Editor UTM (JS) sin la casilla «Heredar UTM de la campaña».
- **Eventos documentados**: retirados `campaign.*`, `task.*` y `asset.created`.
- **Indicadores globales**: retirados «Campañas activas», «Tareas pendientes/atrasadas» y «Recursos disponibles».
- **JS**: retirados `BXC.setAssetPicker()` y `BXC.pickAsset()`; el escritorio ya no muestra bloques de campañas ni tareas.
- **Plugins retirados aún activos**: CAMPAIGNS, TASKS y ASSETS no se cargan (estado «incompatible», aviso en el escritorio «Desactive y elimine el plugin»). Sus datos no se tocan.
- **Módulos**: nuevas claves de recursos `lib` y `lib_style` (biblioteca que se carga antes del script/estilo del módulo). DATA-VIEWER la usa para montar la interfaz de STATS.
- Pruebas cruzadas reescritas: módulos retirados no registrados, rutas 404, piezas sin campaña, imágenes por URL/subida, DATA-VIEWER con STATS local y fuente de REPORTS.

## 1.3.1 — 2026-11-30
Corrección. Compatible con 1.3.0 (sin cambios de esquema).
- **Imágenes públicas con 403 Forbidden**: los archivos subidos se movían con `rename()` desde el temporal de PHP y conservaban permisos `0600`; el servidor web no podía leerlos (`wp-content/uploads/bxc-agency-public/...`). Se veía en el editor de EMMS al elegir una imagen de Recursos y en cualquier recurso compartido. `MediaManager` aplica ahora los permisos de WordPress (los de la carpeta sin ejecución, siempre legibles) al guardar, al redimensionar, en miniaturas y al cambiar la visibilidad.
- Reparación automática al actualizar: `MediaManager::repair_public_permissions()` corrige una vez los archivos y carpetas ya existentes en `bxc-agency-public` (opción `bxc_core_perms_repair`).

## 1.3.0 — 2026-11-29
Base para REPORTS (Etapa 4). Compatible con 1.2.0 (sin cambios de esquema).
- `RecordsController`: permiso opcional `publish` para crear/revocar enlaces públicos (si no se indica, se usa `edit` como antes). REPORTS lo usa con `bxc_reports_publish`.
- Evento documentado `report.generated` (versión de informe generada).
- Pruebas cruzadas: sección 5 (informes).
- Aviso en el escritorio y fila de diagnóstico cuando los enlaces permanentes están en «Simple» (la suite y los enlaces públicos responden 404 en ese caso). Detectado en la prueba de instalación limpia.

## 1.2.0 — 2026-11-29
Base para los módulos de la Etapa 3. Compatible con 1.1.0 (sin cambios de esquema).
- **SafeHttp** (servicio `http`, `BXC\Core\Url\SafeHttp`): cliente saliente con protección SSRF para URLs indicadas por usuarios. `target()` valida y resuelve; `request()` fija la IP validada, sigue redirecciones validando cada salto, limita tamaño y tiempo, y devuelve `ok, status, headers, body, final_url, hops, ip, duration_ms, error, error_code`. Solo puertos 80, 443, 8080 y 8443.
- Filtro `bxc_core_http_allowed_private` (lista `host` o `host:puerto`) para intranets y entornos de prueba; sin interfaz.
- Design System 1.2.0: clase `.bxc-scope-dark` para aplicar los tokens del tema oscuro a un subárbol (paneles de comando).
- Documentado el filtro `bxc_core_indicators` (clave ⇒ [etiqueta, módulo]) para indicadores globales de módulos.

## 1.1.0 — 2026-11-29
Base común para los módulos de la Etapa 2. Compatible con 1.0.0 (sin cambios destructivos de esquema).
- **Records**: `RecordType` (CPT + campos JSON tipados, validación, auditoría, historial, duplicado, archivo, enlaces públicos con token revocable) y `RecordsController` (CRUD REST estándar `/{base}/items` + `/duplicate`, `/public`, `/history`). Filtro `bxc_records_query_{modulo}`.
- **Dependencias entre módulos**: clave `requires_modules`; un módulo sin dependencia activa queda en estado `missing_dependency` y no recibe capacidades.
- **Rutas públicas por módulo**: clave `public` en el registro; URL `/bxc-agency/p/{modulo}/{token}[/{variante}]` (`Router::public_url()`).
- **REST binario**: `RestApi::raw()` (Content-Type, `nosniff`, CSP sandbox, `Content-Disposition`) servido sin serializar a JSON.
- **UTM**: `utm->compose()` y `POST /utm/compose` con herencia de UTM de campaña; `sanitize_utm()` / `sanitize_custom()`.
- **Equipo**: `GET /team` (usuarios con acceso, para asignaciones).
- **Media Manager**: `set_visibility()`, `rename()`, más extensiones de oficina/diseño, filtro `bxc_core_media_allowed_ext`; carga de `wp-admin/includes/file.php` también en el front-end.
- **Framework UI**: `restUrl`, `dropdown`, `tabs`, `dropzone`, `upload`, `calendar`, `timeline`, `utmEditor`, `recordPicker`, `userPicker`, `team`, `pickAsset`/`setAssetPicker`, `publicLinkPanel`, `historyList`, `deleteButton`, `registerRecordAction`/`renderRecordActions`, `moduleActive`. `formData` acepta cualquier contenedor (no solo `<form>`).
- Iconos `chevron-up` y `chevron-down`.
- Límite de peticiones por defecto: 300/min (antes 120), por las vistas previas en vivo. `Access::rest( $cap, 'media' )`: cubo separado (×5) para imágenes y miniaturas de listados, que ya no consumen el cupo general.
- Corrección: las capacidades se conceden solo a módulos activos y con dependencias satisfechas.

## 1.0.0 — 2026-11-29
Primera versión (Etapa 1 — Foundation).
- Registro de módulos con contratos, control de versiones, rechazo de duplicados y registro de errores de inicialización.
- Contenedor de servicios con protección contra sobrescritura.
- Rol Developer y capacidades del Core y de módulos; acceso por usuario revocable; rate limiting; cifrado de secretos (libsodium).
- Design System centralizado (tokens, claro/oscuro, componentes accesibles) y framework UI sin dependencias.
- Dashboard Front-End en `/bxc-agency` con navegación agrupada, indicadores globales, tarjetas de aplicaciones y tema por usuario.
- Client Manager (CPT `bxc_client`) con búsqueda, filtros, archivo, eliminación confirmada y ficha con recursos asociados.
- Sistema central de relaciones (tabla `bxc_relations`) sin duplicados y trazable.
- URL & UTM Engine con generador asistido, normalización, parámetros personalizados y prueba de destino con protección SSRF (IP fijada, redirecciones validadas).
- Media Manager: archivos privados protegidos y públicos, optimización y miniaturas al guardar.
- Notification Center: niveles, agrupación de repeticiones, correo según preferencias, silenciado por módulo.
- Scheduler sobre Action Scheduler 3.9.3 con reintentos y backoff; limpieza diaria por retención.
- Auditoría con filtros y exportación CSV; registro de errores técnicos con redacción de secretos.
- API REST `bxc/v1`; página de estado en wp-admin; desinstalación opcional y explícita.
