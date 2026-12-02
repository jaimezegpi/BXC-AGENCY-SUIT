# BXC Agency DATA-VIEWER 2.0.1

Visor de **BXC STATS** de los sitios de la agencia y sus clientes. Conecta con el STATS de cada sitio y muestra, en solo lectura, todo lo que STATS maneja: resumen, tendencia, adquisición, campañas UTM, páginas, audiencia, eventos, conversiones, embudos, tiempo real, mapa de calor, exploración, informes, envíos programados y leads. Módulo de **BXC Agency Suite**; requiere BXC Agency Core.

Desde 2.0.0 sustituye a la pareja DATA-LINK + DATA-VIEWER 1.x: DATA-LINK se retiró y el sitio remoto solo necesita **BXC STATS 2.2.0+** (funciona con o sin el Core en ese sitio, PHP 7.4+).

## Requisitos
- BXC Agency Core **1.5.0** o superior activo. WordPress 6.4+ · PHP 8.1+ (libsodium, cURL).
- En cada sitio a conectar: BXC STATS **2.2.0** o superior, con HTTPS.
- Opcional: BXC STATS activo en este mismo sitio (origen local).

## Instalación
1. Actualizar **BXC Agency Core a 1.5.0**.
2. Plugins → Añadir nuevo → Subir plugin → `bxc-agency-data-viewer-2.0.1.zip` → *Reemplazar la versión actual*.
3. En cada sitio: actualizar STATS a 2.2.0 y en *Estadísticas → Ajustes → Conexión con DATA-VIEWER* pulsar **Generar clave**. Copiar URL, UID y la clave (se muestra una sola vez).
4. En la suite: *Data Viewer → Conectar sitio* → origen «Sitio remoto», pegar URL, UID y clave → **Probar conexión** → Guardar.

Capacidades: `bxc_dataviewer_view`, `bxc_dataviewer_edit`, `bxc_dataviewer_delete`, `bxc_dataviewer_personal` (leads). Se conceden a Administrador y Developer.

## Actualización desde 1.x
Las conexiones existentes se conservan (nombre, cliente, etiquetas, notas) pero quedan **«Sin credencial»** con el aviso «Conexión de DATA-LINK (retirado)»: genere la clave en el STATS del sitio y edite la conexión (URL, UID `st-…` y clave). Las tablas de caché de 1.x (`bxc_dv_*`) no se usan; se conservan hasta desinstalar con borrado de datos. Se retiran las tareas de sincronización. Ya no hay registro de actividad administrativa del sitio (no lo mide STATS).

## Funciones
- **Conexiones** (CPT `bxc_dlsite`): nombre, origen (sitio remoto o este sitio), URL, UID del sitio, clave, cliente, estado, etiquetas y notas. El origen local usa el STATS de este WordPress sin clave (máximo uno).
- **Interfaz de STATS completa** por sitio (`/bxc-agency/dataviewer/{id}/stats/…`): la misma biblioteca de interfaz que STATS (`stats-ui.js`) montada sobre el proxy de solo lectura. Sin ajustes, sin cambios de eventos/embudos/envíos, sin estado ni borrado de leads.
- **Panel**: sitios con resumen de 30 días en caché (sesiones, visitantes, conversiones, leads, variación y minigráfico), estado de conexión, alertas y totales; filtro por cliente.
- **Comprobación horaria** (tarea `dataviewer.check`) y manual: ping firmado + resumen. Aviso al 3.er fallo (inmediato y crítico si se rechazan las credenciales) y aviso de restablecimiento.
- **Leads**: solo si el sitio los comparte (casilla en su STATS) y el usuario tiene `bxc_dataviewer_personal`. Cada consulta queda en la auditoría.
- **Caché** por sitio y consulta (transitorios: 3 min si el período incluye hoy, 1 h si está cerrado; el origen local no usa caché); tiempo real, leads, exportaciones e informes nunca se guardan. «Comprobar» vacía la caché del sitio.
- Fuentes de REPORTS: `dataviewer.traffic`, `dataviewer.sources`, `dataviewer.forms` y sesiones atribuidas de EMMS/QR/URL.
- Indicadores globales «Sesiones de sitios conectados (30 días)» y de conversiones.

## Seguridad
- Clave `bxcst_<kid>_<secreto>` cifrada con libsodium; nunca se devuelve por la API ni se audita (solo `bxcst_<kid>_••••`). Editar sin indicarla la conserva.
- Cada consulta va firmada (HMAC-SHA256 sobre método, ruta, parámetros, marca de tiempo, nonce y cuerpo), con ventana de ±5 min y nonce de un solo uso. La respuesta va firmada por el sitio: una respuesta alterada se descarta.
- El sitio decide: activar/desactivar, rotar o revocar la clave, compartir o no los leads, lista de IP permitidas, límite de consultas y bloqueo tras fallos. Solo responde operaciones de lectura de una lista blanca, con los permisos del usuario que generó la clave.
- Salidas por `SafeHttp` del Core (sin hosts privados, sin redirecciones a destinos no válidos, límite de tamaño y tiempo). HTTP sin cifrar solo con el filtro `bxc_dataviewer_allow_http` (pruebas).

## API REST (`bxc/v1`)
Rutas estándar `/dataviewer/items` (CRUD, duplicado, historial): ver `docs/REST.md` del Core.

| Método | Ruta | Capacidad |
|---|---|---|
| GET | `/dataviewer/overview?client_id` | view |
| POST | `/dataviewer/test` (sin guardar; con `id` usa la clave guardada) | edit |
| POST | `/dataviewer/items/{id}/check` · `/revoke` | edit |
| GET | `/dataviewer/items/{id}/stats/{op}` — mismo contrato que `GET /bxc/v1/stats/{op}` (meta, overview, timeseries, breakdown, heatmap, realtime, explore, report, report/html, export, events/items, funnels/items[/{id}/result], schedules/items[/{id}/deliveries\|preview], leads…) | view (leads: personal) |

Filtros: `bxc_dataviewer_allow_http`, `bxc_dataviewer_pre_fetch` (respuesta previa; réplicas o pruebas).

## Pruebas
`wp eval-file wp-content/plugins/bxc-agency-data-viewer/tests/integration.php` (usuario `admin`). Necesita un segundo WordPress con STATS accesible por HTTP: `BXC_DV_STATS_PATH` (ruta, por defecto `/home/user/wp/b`); el script siembra datos allí con `tests/fixtures/stats-site.php` y los restaura al terminar. Resultado: `tests/RESULTS.md`.

## Limitaciones conocidas
- Los datos se consultan en vivo (con caché corta): si el sitio no responde, su interfaz muestra el error y el panel conserva el último resumen.
- El PDF de informes y las programaciones solo se gestionan en el propio sitio (el visor los muestra, no los edita).
- La medición es la de STATS (sin cookies por defecto); no es comparable 1:1 con Google Analytics.
