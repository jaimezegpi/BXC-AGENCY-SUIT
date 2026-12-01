# Changelog — BXC Agency STATS

## 2.2.0 — 2026-12-01
### Añadido
- **Conexión con DATA-VIEWER** (*Ajustes → Conexión con DATA-VIEWER*): UID del sitio, clave `bxcst_…` (se muestra una vez), activar, compartir leads, IP permitidas, rotar y revocar, último acceso. Ruta firmada `GET /wp-json/bxc-stats/v1/remote?op=…` (HMAC-SHA256, ±5 min, nonce de un solo uso en la tabla `bxc_stats_nonces`, límite 240/min por IP — filtro `bxc_stats_remote_rate_limit` —, bloqueo 15 min tras 10 fallos, HTTPS obligatorio salvo `BXC_STATS_REMOTE_ALLOW_HTTP` o el filtro `bxc_stats_remote_allow_http`). Solo operaciones de lectura de una lista blanca, ejecutadas con los permisos del usuario que generó la clave; respuestas firmadas. Auditoría «(consulta remota de DATA-VIEWER)».
- Interfaz separada en biblioteca `assets/stats-ui.js` (`window.BXCStatsUI.mount`), reutilizada por DATA-VIEWER en modo remoto (solo lectura).
- Esquema 2: tabla `bxc_stats_nonces`.

### Cambiado
- Con la suite requiere Core 1.5.0.
- Retirada la integración con CAMPAIGNS (módulo retirado): filtro `campaign_id`, botón en la ficha de campaña, campaña en eventos/embudos/envíos y filtro `bxc_stats_campaign_utms`. Las campañas UTM siguen igual.

## 2.1.2 — 2026-11-30
### Cambiado
- **Requisito mínimo: PHP 7.4.33** (antes 8.1). Se retiran los tipos unión y `mixed` de las firmas (quedan en los docblocks), `readonly`, `match` y la promoción de propiedades en el constructor. Las funciones `str_contains`, `str_starts_with` y `str_ends_with` las aporta WordPress 5.9+ en PHP 7.4.
- Con PHP 7.4 u 8.0 STATS funciona en modo independiente (el Core requiere PHP 8.1+).

### Añadido
- `tests/php74-compat.php`: comprobador estático de compatibilidad con PHP 7.4 (tokenizer de PHP 8).

## 2.1.1 — 2026-11-30
### Cambiado
- Sin el Core, el panel es una página normal del escritorio de WordPress (Escritorio → *Estadísticas*, `admin.php?page=bxc-stats`) con el menú y la barra de WordPress intactos, en lugar de una pantalla completa en `/bxc-stats/stats`. Sus estilos quedan aislados en `#bxc-stats-root` (`Lib\ScopedCss`) y solo se cargan en esa página: no alteran el diseño del escritorio. Ya no requiere enlaces permanentes.
- El framework copiado admite el modo incrustado (`BOOT.embed`, rutas por `?page=…&r=…`, `BXC.qs()`); `stats.js` construye las rutas con `BXC.qs()` cuando existe.
- Se retira la regla de reescritura `/bxc-stats/` (se regeneran las reglas al actualizar).

### Corregido
- Exportación a Excel y adjuntos XLSX de los envíos programados fallaban en REST y WP-Cron (`wp_tempnam()` solo se carga en wp-admin). Presente desde 2.0.0; las pruebas anteriores no lo detectaron porque el PHP de pruebas no tenía ZipArchive.

## 2.1.0 — 2026-11-30
STATS funciona sin BXC Agency Core.

### Añadido
- **Modo independiente**: sin el Core (o con uno anterior a 1.3.0) STATS funciona como plugin autónomo con su propio panel en `/bxc-stats/stats` (misma interfaz, copia del framework Front-End del Core en `assets/app/`), menú *Estadísticas* en el escritorio, REST propia en `bxc/v1`, tareas por WP-Cron, capacidades para administradores, avisos por correo (caídas de tráfico, envíos fallidos) y vista *Actividad* (auditoría, avisos y errores).
- Capa `Host`: único punto de contacto con el entorno; delega en el Core cuando está activo.
- `Lib\RecordStore` y `Lib\RecordsRest`: registros (eventos, embudos, envíos) con el mismo almacenamiento y las mismas rutas que el RecordType del Core.
- `Lib\Crypto` (mismo formato y clave que el Core), `Lib\RateLimiter`, `Lib\Http`.
- Cambio de modo automático al activar o retirar el Core: reprograma las tareas en el nuevo sistema y conserva todos los datos.
- `meta.core` y `meta.cron` en `GET /stats/meta`; la interfaz oculta cliente, campaña, PDF y REPORTS sin la suite.
- Pruebas: bloque «Modo de funcionamiento» (RecordStore, cifrado compatible con el Core, hooks, actividad, WP-Cron, reescritura, permisos).

### Cambiado
- Se retira la cabecera `Requires Plugins: bxc-agency-core`.
- Hooks `bxc_event_*` idénticos en ambos modos.

### Corregido
- Al cambiar de modo, la cancelación de tareas de Action Scheduler se difiere hasta que su almacén esté inicializado (evitaba avisos de PHP).
- La lista de campos de teléfono por defecto incluía `teléfono`, que se normaliza a `telefono` (duplicado): el primer guardado de ajustes la registraba como cambio.
- Prueba de limpieza: comprueba que no se borra detalle sin consolidar y que sí se borra tras consolidar.
- README: el cifrado de leads es libsodium (XSalsa20-Poly1305), no AES-256-GCM.

## 2.0.0 — 2026-11-29
Reescritura completa de BXC-Stats 1.x como módulo de BXC Agency Suite.

### Añadido
- Medición propia sin cookies (opcional: identificador propio), consentimiento (WP Consent API o manual), DNT/GPC, exclusiones de bots, usuarios, IP/CIDR y rutas.
- Sesiones con atribución: UTM, identificadores de clic, referente y 12 canales; dispositivo, navegador, sistema, idioma y país (CDN).
- Tiempo de interacción, rebote, entradas/salidas, soporte SPA.
- Eventos automáticos (externos, descargas, contacto, scroll, formularios, búsquedas, 404) y eventos propios configurables (8 disparadores) con etiqueta, valor, frecuencia, rutas y conversión.
- Integraciones de servidor: CF7, WPForms, Gravity, Elementor Pro, Ninja, Fluent, WooCommerce; leads cifrados opcionales con estados, búsqueda por correo, exportación y auditoría.
- Informes: resumen, adquisición, comportamiento (mapa de calor), audiencia, eventos, embudos, tiempo real, registros, leads; segmentación y comparación; informe a medida (19 secciones) en CSV, XLSX y PDF.
- Envíos programados por correo (diario/semanal/mensual/trimestral) con adjuntos, informe de REPORTS opcional, vista previa, prueba, historial y alertas de fallo.
- Consolidación diaria, retención configurable, caché de consultas, alertas de picos/caídas.
- Integración con el Core (módulo, permisos, REST, Scheduler, notificaciones, auditoría, bus de eventos, clientes, dashboard), REPORTS (5 fuentes + PDF) y CAMPAIGNS (alcance y acción en ficha).
- Importación en segundo plano de los datos de 1.x.

### Eliminado (respecto a 1.x)
- `session_start()` y `date_default_timezone_set()` globales; consultas sin preparar; API externa `bxc_stats_core.php` con claves y credenciales en el código; PHPExcel y PHPMailer incluidos; CSV en la carpeta pública del plugin.
