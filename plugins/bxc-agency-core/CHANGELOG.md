# Changelog

## 1.4.0 — 2026-11-29
Actualizaciones desde GitHub. Compatible con 1.3.0 (sin cambios de esquema).
- **GitHubUpdater** (servicio `updater`, `BXC\Core\Update\GitHubUpdater`): el Core y los módulos BXC aparecen en Escritorio > Actualizaciones y en Plugins cuando hay una versión nueva publicada como GitHub Release (etiqueta `{slug}-v{versión}`, adjunto `{slug}-{versión}.zip`). Funciona con las actualizaciones automáticas nativas de WordPress y con «Ver detalles» (notas de la versión).
- Solo gestiona plugins con la cabecera `Update URI: https://github.com/jaimezegpi/bxc-agency-suit`; no consulta wordpress.org para ellos.
- Una consulta a la API de GitHub para todos los plugins, en caché 6 h (15 min si falla). «Buscar de nuevo» en Actualizaciones vacía la caché.
- Repositorio privado: constante `BXC_GITHUB_TOKEN` en wp-config.php. Otras constantes: `BXC_UPDATER_REPO` (otro repositorio), `BXC_UPDATER_AUTO` (true fuerza y false impide las actualizaciones automáticas). Filtros `bxc_updater_repo`, `bxc_updater_token`.
- Fila «Actualizaciones» en el diagnóstico del escritorio (repositorio, token, último error).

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
