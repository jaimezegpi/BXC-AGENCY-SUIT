# BXC Agency STATS 2.2.0

Métricas completas del sitio donde se instala, sin depender de terceros: tráfico, adquisición, campañas UTM, comportamiento, audiencia, **eventos configurables por el usuario**, conversiones, embudos, leads atribuidos, informes descargables y **envíos programados por correo**.

**Funciona solo o dentro de BXC Agency Suite.** Sin BXC Agency Core es un plugin independiente con su propio panel; con el Core (1.5.0+) se integra como módulo de la suite (permisos, notificaciones, auditoría, clientes, dashboard, REPORTS y CAMPAIGNS). Se puede pasar de un modo a otro en cualquier momento sin perder datos.

Sucesor de **BXC-Stats 1.x** (`github.com/jaimezegpi/bxc_stats`), reescrito por completo (ver «Migración desde 1.x»).

Requiere WordPress 6.4+ y **PHP 7.4.33+** (probado también en 8.2). La integración con la suite exige además el Core, que requiere PHP 8.1+: en servidores con PHP 7.4 u 8.0 STATS funciona siempre en modo independiente. Opcionales: BXC Agency Core 1.3.0+ (suite), REPORTS (PDF e informes de cliente), CAMPAIGNS (alcance por campaña), un plugin de formularios o WooCommerce (leads/compras).

## Modos de funcionamiento
| | Independiente (sin Core) | Con BXC Agency Core 1.3.0+ |
|---|---|---|
| Panel | Escritorio → *Estadísticas* (`wp-admin/admin.php?page=bxc-stats`): página normal del escritorio, con el menú y la barra de WordPress intactos; misma interfaz que la suite, con estilos aislados que no alteran el diseño del escritorio | `/bxc-agency/stats`, dentro de la suite |
| Medición, eventos, embudos, leads, informes CSV/Excel, envíos por correo | Sí | Sí |
| Permisos | Las 5 capacidades `bxc_stats_*` se conceden a administradores al activar; para otros roles, con cualquier editor de roles | Configuración → Permisos de la suite |
| Tareas (consolidación, envíos, limpieza, alertas) | WP-Cron (hook `bxc_stats_job`); recomendable cron real del sistema | Scheduler del Core (Action Scheduler, reintentos) |
| Avisos | Registro de *Actividad* y correo a los administradores en caídas de tráfico y envíos fallidos | Notificaciones de la suite (y su correo según preferencias) |
| Auditoría | *Estadísticas → Actividad* (últimas 300 entradas) | Auditoría del Core |
| Hooks `bxc_event_*` | Sí (mismos nombres y datos) | Sí (bus de eventos del Core) |
| Clientes, PDF, fuentes de REPORTS, dashboard de la suite | No | Sí |
| Conexión con DATA-VIEWER (otra instalación de la suite ve este STATS) | Sí | Sí |

Ambos modos usan las mismas tablas, CPT, metadatos y el mismo cifrado (clave derivada de las salts de `wp-config.php`, o `BXC_SECRET_KEY`): al activar o retirar el Core, STATS detecta el cambio en la siguiente carga, mueve sus tareas al nuevo sistema y conserva eventos, embudos, envíos, leads y estadísticas. Si hay un Core anterior a 1.3.0, STATS funciona en modo independiente y lo avisa en el escritorio.

## Instalación y actualización
1. Plugins → Añadir nuevo → Subir plugin → `bxc-agency-stats-2.2.0.zip` → Activar. No requiere ningún otro plugin.
2. La activación crea las tablas `{prefijo}bxc_stats_hits|sessions|daily|leads|deliveries` (migración versionada `bxc_stats_db_version`), la sal propia del sitio y concede los permisos a los administradores.
3. Abra *Estadísticas* en el menú del escritorio (sin el Core) o en la suite (con el Core).
4. **Si BXC-Stats 1.x está activo, desactívelo** (aparece un aviso). Sus datos se importan desde *Estadísticas → Ajustes*.
5. Para integrarlo en la suite más adelante, instale y active BXC Agency Core 1.3.0+: no hay que reinstalar STATS.

Desactivar detiene la medición y las tareas. Desinstalar conserva los datos salvo que la opción `bxc_stats_delete_data` esté activa (`wp option update bxc_stats_delete_data 1`); en ese caso borra tablas, CPT, opciones, permisos y tareas de ambos modos. Nunca toca la tabla de 1.x.

## Medición
- Script propio `assets/tracker.js` (sin dependencias, `defer`, `sendBeacon`), endpoint público `POST /wp-json/bxc-stats/v1/collect` (siempre 204, máx. 8 KB, 240/min por IP).
- **Privacidad por defecto**: sin cookies; sesión por pestaña (sessionStorage); visitante = hash diario rotativo (IP+UA+sal) que no permite seguimiento entre días; IP y agente de usuario nunca se guardan; solo la ruta de la URL (sin parámetros). DNT/GPC respetados. Opcional: identificador propio en localStorage (nuevos vs recurrentes).
- **Consentimiento**: ninguno, WP Consent API (`statistics`) o espera explícita `bxcStats.consent(true)`; los envíos se encolan hasta el consentimiento.
- Exclusión de bots y navegadores automatizados, usuarios conectados, IP (lista, prefijo o CIDR) y rutas.
- Sesión: 30 min de inactividad (configurable) o llegada con otra campaña. Atribución: UTM, identificadores de clic (gclid, gbraid, wbraid, msclkid, fbclid, ttclid, li_fat, twclid) y referente → **canal** (directo, orgánico, pagado, social, social pagado, email, referencia, display, afiliados, QR/offline, asistentes IA, otras campañas).
- Dispositivo, navegador, sistema, idioma y país (cabecera del CDN: Cloudflare, CloudFront, Fastly o la configurada).
- Tiempo de interacción real (solo con la pestaña visible), páginas de entrada y salida, rebote (sesión de 1 página, < 10 s y sin conversión).
- SPA: cada `history.pushState` cuenta como página vista.
- Como en 1.x, rellena los campos `utm_*`, `utm_origin` y `gclid` de los formularios (por name, id o class).

## Eventos
**Automáticos** (activables uno a uno): enlaces externos, descargas (extensiones configurables), clics de teléfono/correo/WhatsApp, scroll 25/50/75/90 %, envío de formularios, búsquedas internas, 404, tiempo de interacción.

**Propios** (*Estadísticas → Eventos*), con clave, categoría, etiqueta (texto, destino, atributo o ruta), valor (fijo o de un atributo `data-*`), frecuencia (cada vez, una por página, una por sesión), rutas permitidas y marca de **conversión**. Disparadores:

| Disparador | Configuración |
|---|---|
| Clic en elemento | Selector CSS (el elemento o un ancestro) |
| Envío de formulario | Selector CSS del formulario o de un elemento interior |
| Elemento visible | Selector CSS (50 % en pantalla) |
| Visita a página | Ruta igual / empieza / contiene / regex |
| Scroll | Porcentaje |
| Tiempo en página | Segundos con la pestaña visible |
| JavaScript | `bxcStats.track('clave', { label, value, props })` |
| Hook de WordPress | Nombre del hook (`user_register`, `woocommerce_thankyou`…); se rechazan hooks de cada carga |

PHP: `do_action( 'bxc_stats_track', 'clave', [ 'label' => '', 'value' => 0 ] )`, `( new \BXC\Stats\Api() )->track(…)` o, con la suite, `bxc_core_service( 'stats.query' )->track(…)`. Los eventos de servidor se atribuyen a la sesión del visitante (campo oculto `_bxc_stats` que el script añade a los formularios o, si falta, huella diaria del dispositivo dentro del tiempo de sesión).

## Formularios, compras y leads
Contact Form 7, WPForms, Gravity Forms, Elementor Pro, Ninja Forms, Fluent Forms y WooCommerce (clásico y bloques) mediante sus hooks oficiales, sin alterar el envío. Cada envío correcto registra la conversión `lead` (compras: `purchase` con el total como valor y atribución guardada en el pedido).

**Leads con datos personales** (desactivado por defecto): nombre, correo y teléfono (listas de campos configurables, con las heurísticas de 1.x) y, opcionalmente, otros campos nunca sensibles (contraseñas, tarjetas, RUT/DNI, IBAN…), **cifrados con libsodium (XSalsa20-Poly1305)**, mismo formato que el Core; el correo se guarda además como HMAC para buscar por correo exacto. Atribución: canal, UTM, referente, página y clic de anuncio. Estados (nuevo, contactado, calificado, ganado, perdido, spam), aviso por lead (notificación agrupada de la suite o registro de *Actividad*), exportación CSV/Excel y retención (395 días). Ver, exportar, cambiar o eliminar leads exige `bxc_stats_leads` y queda en la auditoría (de la suite o de *Actividad*).

## Informes
- **Resumen**: 10 indicadores con variación (sesiones, visitantes, páginas vistas, páginas/sesión, interacción media, rebote, eventos, conversiones, tasa de conversión, valor) + leads, gráfico con comparación, canales, páginas, campañas, fuente/medio, eventos, dispositivos y activos en tiempo real.
- **Adquisición**, **Comportamiento** (páginas, entradas, salidas, mapa de calor día×hora, horas, días, nuevos/recurrentes), **Audiencia**, **Eventos** (con etiquetas), **Embudos** (hasta 8 pasos página/evento dentro de la sesión, con abandono), **Tiempo real**, **Registros** (cada página vista y evento con su atribución: sucesor del filtro/export de 1.x) y **Leads**.
- Períodos: hoy, ayer, 7/28/30/90/365 días, semana, mes, trimestre y año actuales o anteriores, personalizado; comparación con el período anterior o el mismo del año anterior.
- **Segmentación** por canal, fuente, medio, campaña, término, contenido, referencia, dispositivo, navegador, sistema, país, idioma, entrada, página vista (con prefijo `*`), evento, con conversión o nuevos/recurrentes. Clic en una fila = segmentar.
- **Informe a medida**: 19 secciones a elegir, vista previa y descarga en CSV, Excel (XLSX nativo, una hoja por sección) o PDF (motor de REPORTS; solo con la suite).

## Envíos programados por correo
*Estadísticas → Envíos*: diario, semanal (día), mensual o trimestral (día del mes) a una hora de la zona del sitio; período automático según frecuencia (ayer, semana/mes/trimestre anterior) o cualquier preajuste; comparación; secciones; segmento; cliente; destinatarios (máx. 20, configurable; **cada uno recibe su propio correo**); asunto con variables `{marca} {nombre} {sitio} {periodo} {desde} {hasta}`; introducción; adjuntos CSV/XLSX/PDF y, opcionalmente, **un informe de REPORTS** generado en el momento. Correo HTML compatible (tablas y estilos en línea, gráfico de barras en HTML).
Vista previa, envío de prueba, «enviar ahora», historial de entregas, omitir si no hubo visitas y aviso si falla (con la suite, además reintentos del Scheduler). El despachador corre cada 5 minutos y fija la siguiente ejecución antes de enviar (nunca envía dos veces). Cliente e informe de REPORTS solo aparecen con la suite.

## Integración con la suite (modo Core)
| Pieza | Uso |
|---|---|
| Registro de módulo | `stats`, ruta `/bxc-agency/stats`, grupo Marketing, 5 permisos, resumen e indicadores del dashboard (`stats_sessions_7d`, `stats_conversions_7d`) |
| RecordType | Eventos (`bxc_stats_event`), embudos (`bxc_stats_funnel`), envíos (`bxc_stats_schedule`): CRUD REST, historial, duplicado, cliente |
| Scheduler | `stats.rollup` (1 h), `stats.dispatch` (5 min), `stats.send`, `stats.cleanup` (diario), `stats.anomaly` (diario), `stats.migrate` |
| Notificaciones | Leads, fallos de envío, picos/caídas de tráfico (umbral configurable) |
| Auditoría | Ajustes, exportaciones, consultas/exportación/cambios de leads, envíos, importación |
| Bus de eventos | Emite `stats.conversion`, `stats.lead.created`, `stats.lead.updated`, `stats.report.sent`, `stats.report.failed`, `stats.anomaly`; escucha `client.deleted` |
| Servicio | `bxc_core_service( 'stats.query' )`: `overview`, `timeseries`, `breakdown`, `report`, `track`, `post_sessions` |
| REPORTS | Fuentes `stats.traffic`, `stats.acquisition`, `stats.campaigns`, `stats.events`, `stats.audience` (respetan el cliente del sitio); motor PDF para STATS |
| Clientes | Ajuste «cliente dueño del sitio» para informes por cliente |
| Escritorio WP | Widget de 7 días, columna «Visitas (30 d)» en entradas y páginas (como 1.x); en ambos modos |

## Arquitectura (para desarrolladores)
- `Host` es el único punto de contacto con el entorno: detecta el Core en `plugins_loaded` y delega en sus servicios o en las piezas propias (`App`, `Jobs`, `Activity`, `Lib\RecordStore`, `Lib\RecordsRest`, `Lib\Http`, `Lib\Crypto`, `Lib\RateLimiter`). Ninguna otra clase llama al Core directamente salvo `ReportsSource` (solo se registra con la suite).
- `assets/app/` contiene una copia del framework Front-End del Core 1.3.0 (`bxc-core.js`, `design-system.css`, `app.css`) y `Lib\Icons` su iconografía; `assets/stats.js` es el mismo en ambos modos (consulta `meta.core`).
- Sin el Core, el framework corre en modo incrustado (`BOOT.embed`): sin barra lateral ni superior propias, rutas en `admin.php?page=bxc-stats&r=…`, modales y avisos dentro de `#bxc-stats-root` y sin tocar `<html>` ni `<body>`. `Lib\ScopedCss` reescribe las hojas de estilo bajo `#bxc-stats-root` (más especificidad que los estilos globales de wp-admin) y se cargan solo en esa página.
- Opciones de modo: `bxc_stats_mode` (`core`/`standalone`), `bxc_stats_granted_caps`, `bxc_stats_activity`, `bxc_stats_flush_rewrite`.

## Rendimiento
- Recolección: 2–3 consultas preparadas por página vista (sesión con `INSERT … ON DUPLICATE KEY UPDATE` + página), sin sesiones PHP ni cookies; configuración del script cacheada en una opción.
- Consultas sobre índices por día; resultados en caché (2 min si el período incluye hoy, 6 h si está cerrado; objeto persistente si existe).
- Consolidación diaria idempotente por dimensión (`daily`) para períodos más antiguos que la retención de detalle (395 días por defecto); los agregados se conservan 1100 días. Borrado por lotes.

## API REST (`bxc/v1`)
| Método | Ruta | Permiso |
|---|---|---|
| GET | `/stats/meta` · `/stats/overview` · `/stats/timeseries` (`interval`) · `/stats/breakdown` (`dim`, paginado) · `/stats/heatmap` · `/stats/realtime` · `/stats/explore` (`type`) · `/stats/report` (`sections`) · `/stats/report/html` | view |
| GET | `/stats/export` (`dataset` report\|breakdown\|explore, `format` csv\|xlsx\|pdf) | export |
| CRUD | `/stats/events/items`, `/stats/funnels/items` (+ `/{id}/result`) | view / edit |
| CRUD | `/stats/schedules/items` · POST `/{id}/send` (`test_email`) · GET `/{id}/preview` · GET `/{id}/deliveries` | reports |
| GET/PUT | `/stats/settings` · GET/POST `/stats/migration` | edit |
| GET | `/stats/leads` · `/stats/leads/export` (+ export) · GET/PUT/DELETE `/stats/leads/{id}` | leads |
| GET | `/stats/activity` (`kind` audit\|notice\|error; solo sin Core) | edit |

Sin el Core, STATS registra además las rutas mínimas que usa su panel (`/notifications`, `/me/preferences`, `/clients/lookup`, `/team`) en el mismo namespace.

Parámetros de consulta comunes: `preset`, `from`, `to` (`custom`), `compare` (previous\|year\|none) y filtros (`channel`, `utm_source`, `utm_medium`, `utm_campaign`, `utm_term`, `utm_content`, `referrer`, `device`, `browser`, `os`, `country`, `lang`, `entry`, `path`, `event`, `converted`, `new_returning`).

Pública: `POST /wp-json/bxc-stats/v1/collect`.

## Conexión con DATA-VIEWER (2.2.0)
*Ajustes → Conexión con DATA-VIEWER*: **Generar clave** crea el UID del sitio (`st-…`) y una clave `bxcst_<kid>_<secreto>` que se muestra una sola vez (el secreto se guarda cifrado). En DATA-VIEWER se pegan URL, UID y clave. Opciones: activar/desactivar, compartir leads (desactivado por defecto), IP permitidas, rotar (invalida la anterior) y revocar; se muestra el último acceso.

| Ruta | Detalle |
|---|---|
| GET `/wp-json/bxc-stats/v1/remote?op=…` (o `/?rest_route=`) | Firmada: cabeceras `X-BXC-Site`, `X-BXC-Key`, `X-BXC-Timestamp`, `X-BXC-Nonce`, `X-BXC-Signature` = HMAC-SHA256(`MÉTODO\nRUTA\nQUERY_CANÓNICA\nTS\nNONCE\nSHA256(CUERPO)`). Respuesta `{payload, timestamp, signature}` |
| GET/PUT `/bxc/v1/stats/remote` · POST/DELETE `/stats/remote/key` | Ajustes (capacidad edit) |

Operaciones: `ping` y las de lectura de la API (`meta, overview, timeseries, breakdown, heatmap, realtime, explore, report, report/html, export, events/items, funnels/items[/{id}/result], schedules/items[/{id}/deliveries|preview]`, y `leads*` si se comparten). Se ejecutan con los permisos del usuario que generó la clave. Errores: 401 credenciales/firma/reloj/nonce repetido, 403 HTTPS o IP, 404 desactivada, 429 límite o bloqueo (10 fallos → 15 min).

## Migración desde 1.x
*Ajustes → Importar datos de BXC-Stats 1.x*: lee `{prefijo}bxc_stats_data` por lotes de 2000 en segundo plano (reanudable): visitas → sesiones y páginas vistas con su UTM/referente/canal; formularios → conversiones `lead` y, solo si se marca, leads cifrados (nombre, correo, teléfono). Luego reconsolida el histórico. La tabla original no se modifica.

Qué cambia respecto a 1.x: sin `session_start()` ni `date_default_timezone_set()` globales (rompían caché y otros plugins); todas las consultas preparadas (1.x tenía inyección SQL en filtros, inserciones y columnas); sin API externa con claves en el código ni credenciales de base de datos; sin PHPExcel/PHPMailer incluidos (XLSX nativo y `wp_mail`); sin archivos CSV en carpetas públicas del plugin; captura de formularios más allá de CF7; datos personales cifrados y opcionales.

## Seguridad y privacidad
- REST con sesión, nonce, capacidad y rate limiting (del Core o propio, 300/min por usuario, filtro `bxc_stats_rest_rate_limit`); exportaciones y envíos manuales con límite propio.
- El panel independiente es una página del escritorio (sesión, capacidad `bxc_stats_view` y protecciones de wp-admin).
- Sin datos personales en hits ni sesiones; propiedades de eventos sin claves sensibles (correo, teléfono, nombre, contraseñas…).
- CSV/XLSX protegidos contra inyección de fórmulas; HTML del informe escapado; vista previa en `iframe` con `sandbox`.
- Los envíos programados con informe de REPORTS se generan con los permisos del autor de la programación.

## Limitaciones conocidas
- Sin JavaScript o con bloqueadores no se registra tráfico (los formularios de servidor sí cuentan como conversión, sin atribución).
- En modo sin cookies, «visitantes» son únicos diarios: la misma persona en días distintos cuenta varias veces; «nuevos/recurrentes» requiere el identificador propio.
- País solo con CDN/proxy que lo informe (o filtro `bxc_stats_country`).
- Para períodos anteriores a la retención de detalle no hay filtros, embudos, mapa de calor ni registros (solo agregados).
- La entrega de correo depende de `wp_mail()`: use SMTP. La puntualidad depende de las tareas: sin el Core, WP-Cron (se ejecuta con las visitas; en sitios con poco tráfico configure un cron real que llame a `wp-cron.php`); con el Core, Action Scheduler (o `wp action-scheduler run`).
- Sin el Core no hay PDF, clientes, campañas de la suite ni fuentes de REPORTS; los avisos por correo del modo independiente se limitan a caídas de tráfico y envíos fallidos (los leads quedan en *Actividad*).
- Las integraciones con plugins de formularios usan sus hooks documentados; conviene una prueba manual con cada plugin real antes de producción.

## Pruebas
Compatibilidad con PHP 7.4 (estática, con PHP 8.0+): `php tests/php74-compat.php bxc-agency-stats.php uninstall.php src/*.php src/Lib/*.php tests/integration.php` (sin tipos unión, `mixed`, `match`, `readonly`, `?->`, promoción en constructor, argumentos con nombre ni funciones de PHP 8 sin polyfill de WordPress).

`wp eval-file wp-content/plugins/bxc-agency-stats/tests/integration.php` (usuario `admin`), en ambos modos: con STATS solo y con el Core activo. Ver `tests/RESULTS.md`.
