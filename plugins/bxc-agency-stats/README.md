# BXC Agency STATS 2.0.0

Métricas completas del sitio donde se instala, sin depender de terceros: tráfico, adquisición, campañas UTM, comportamiento, audiencia, **eventos configurables por el usuario**, conversiones, embudos, leads atribuidos, informes descargables y **envíos programados por correo**. Módulo de BXC Agency Suite: usa permisos, REST, Scheduler, notificaciones, auditoría, bus de eventos, clientes y Design System del Core, y aporta fuentes de datos a REPORTS.

Sucesor de **BXC-Stats 1.x** (`github.com/jaimezegpi/bxc_stats`), reescrito por completo (ver «Migración desde 1.x»).

Requiere WordPress 6.4+, PHP 8.1+ y **BXC Agency Core 1.3.0+**. Opcionales: REPORTS (PDF e informes de cliente), CAMPAIGNS (alcance por campaña), un plugin de formularios o WooCommerce (leads/compras).

## Instalación y actualización
1. Plugins → Añadir nuevo → Subir plugin → `bxc-agency-stats-2.0.0.zip` → Activar (con el Core activo).
2. La activación crea las tablas `{prefijo}bxc_stats_hits|sessions|daily|leads|deliveries` (migración versionada `bxc_stats_db_version`) y la sal propia del sitio.
3. Los administradores reciben los permisos al activar el módulo en la suite; asígnelos a otros roles en Configuración → Permisos.
4. **Si BXC-Stats 1.x está activo, desactívelo** (aparece un aviso). Sus datos se importan desde *Estadísticas → Ajustes*.

Desactivar detiene la medición y las tareas. Desinstalar conserva los datos salvo que la opción `bxc_stats_delete_data` esté activa (`wp option update bxc_stats_delete_data 1`); en ese caso borra tablas, CPT, opciones, permisos y tareas. Nunca toca la tabla de 1.x.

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

PHP: `do_action( 'bxc_stats_track', 'clave', [ 'label' => '', 'value' => 0 ] )` o `bxc_core_service( 'stats.query' )->track(…)`. Los eventos de servidor se atribuyen a la sesión del visitante (campo oculto `_bxc_stats` que el script añade a los formularios o, si falta, huella diaria del dispositivo dentro del tiempo de sesión).

## Formularios, compras y leads
Contact Form 7, WPForms, Gravity Forms, Elementor Pro, Ninja Forms, Fluent Forms y WooCommerce (clásico y bloques) mediante sus hooks oficiales, sin alterar el envío. Cada envío correcto registra la conversión `lead` (compras: `purchase` con el total como valor y atribución guardada en el pedido).

**Leads con datos personales** (desactivado por defecto): nombre, correo y teléfono (listas de campos configurables, con las heurísticas de 1.x) y, opcionalmente, otros campos nunca sensibles (contraseñas, tarjetas, RUT/DNI, IBAN…), **cifrados con AES-256-GCM** del Core; el correo se guarda además como HMAC para buscar por correo exacto. Atribución: canal, UTM, referente, página y clic de anuncio. Estados (nuevo, contactado, calificado, ganado, perdido, spam), notificación de la suite por lead (agrupada), exportación CSV/Excel y retención (395 días). Ver, exportar, cambiar o eliminar leads exige `bxc_stats_leads` y queda en la auditoría.

## Informes
- **Resumen**: 10 indicadores con variación (sesiones, visitantes, páginas vistas, páginas/sesión, interacción media, rebote, eventos, conversiones, tasa de conversión, valor) + leads, gráfico con comparación, canales, páginas, campañas, fuente/medio, eventos, dispositivos y activos en tiempo real.
- **Adquisición**, **Comportamiento** (páginas, entradas, salidas, mapa de calor día×hora, horas, días, nuevos/recurrentes), **Audiencia**, **Eventos** (con etiquetas), **Embudos** (hasta 8 pasos página/evento dentro de la sesión, con abandono), **Tiempo real**, **Registros** (cada página vista y evento con su atribución: sucesor del filtro/export de 1.x) y **Leads**.
- Períodos: hoy, ayer, 7/28/30/90/365 días, semana, mes, trimestre y año actuales o anteriores, personalizado; comparación con el período anterior o el mismo del año anterior.
- **Segmentación** por canal, fuente, medio, campaña, término, contenido, referencia, dispositivo, navegador, sistema, país, idioma, entrada, página vista (con prefijo `*`), evento, con conversión, nuevos/recurrentes o **campaña de la suite** (por su `utm_campaign`). Clic en una fila = segmentar.
- **Informe a medida**: 19 secciones a elegir, vista previa y descarga en CSV, Excel (XLSX nativo, una hoja por sección) o PDF (motor de REPORTS).

## Envíos programados por correo
*Estadísticas → Envíos*: diario, semanal (día), mensual o trimestral (día del mes) a una hora de la zona del sitio; período automático según frecuencia (ayer, semana/mes/trimestre anterior) o cualquier preajuste; comparación; secciones; segmento; cliente y campaña; destinatarios (máx. 20, configurable; **cada uno recibe su propio correo**); asunto con variables `{marca} {nombre} {sitio} {periodo} {desde} {hasta}`; introducción; adjuntos CSV/XLSX/PDF y, opcionalmente, **un informe de REPORTS** generado en el momento. Correo HTML compatible (tablas y estilos en línea, gráfico de barras en HTML).
Vista previa, envío de prueba, «enviar ahora», historial de entregas, omitir si no hubo visitas, reintentos del Scheduler y notificación al autor si falla. El despachador corre cada 5 minutos y fija la siguiente ejecución antes de enviar (nunca envía dos veces).

## Integración con la suite
| Pieza | Uso |
|---|---|
| Registro de módulo | `stats`, ruta `/bxc-agency/stats`, grupo Marketing, 5 permisos, resumen e indicadores del dashboard (`stats_sessions_7d`, `stats_conversions_7d`) |
| RecordType | Eventos (`bxc_stats_event`), embudos (`bxc_stats_funnel`), envíos (`bxc_stats_schedule`): CRUD REST, historial, duplicado, cliente y campaña |
| Scheduler | `stats.rollup` (1 h), `stats.dispatch` (5 min), `stats.send`, `stats.cleanup` (diario), `stats.anomaly` (diario), `stats.migrate` |
| Notificaciones | Leads, fallos de envío, picos/caídas de tráfico (umbral configurable) |
| Auditoría | Ajustes, exportaciones, consultas/exportación/cambios de leads, envíos, importación |
| Bus de eventos | Emite `stats.conversion`, `stats.lead.created`, `stats.lead.updated`, `stats.report.sent`, `stats.report.failed`, `stats.anomaly`; escucha `client.deleted` |
| Servicio | `bxc_core_service( 'stats.query' )`: `overview`, `timeseries`, `breakdown`, `report`, `track`, `post_sessions` |
| REPORTS | Fuentes `stats.traffic`, `stats.acquisition`, `stats.campaigns`, `stats.events`, `stats.audience` (respetan cliente del sitio y campaña); motor PDF para STATS |
| CAMPAIGNS | Filtro `campaign_id` (por `utm_defaults.utm_campaign` y código; filtro `bxc_stats_campaign_utms`) y botón «Ver estadísticas» en la ficha de campaña |
| Clientes | Ajuste «cliente dueño del sitio» para informes por cliente |
| Escritorio WP | Widget de 7 días, columna «Visitas (30 d)» en entradas y páginas (como 1.x) |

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

Parámetros de consulta comunes: `preset`, `from`, `to` (`custom`), `compare` (previous\|year\|none) y filtros (`channel`, `utm_source`, `utm_medium`, `utm_campaign`, `utm_term`, `utm_content`, `referrer`, `device`, `browser`, `os`, `country`, `lang`, `entry`, `path`, `event`, `converted`, `campaign_id`, `new_returning`).

Pública: `POST /wp-json/bxc-stats/v1/collect`.

## Migración desde 1.x
*Ajustes → Importar datos de BXC-Stats 1.x*: lee `{prefijo}bxc_stats_data` por lotes de 2000 en segundo plano (reanudable): visitas → sesiones y páginas vistas con su UTM/referente/canal; formularios → conversiones `lead` y, solo si se marca, leads cifrados (nombre, correo, teléfono). Luego reconsolida el histórico. La tabla original no se modifica.

Qué cambia respecto a 1.x: sin `session_start()` ni `date_default_timezone_set()` globales (rompían caché y otros plugins); todas las consultas preparadas (1.x tenía inyección SQL en filtros, inserciones y columnas); sin API externa con claves en el código ni credenciales de base de datos; sin PHPExcel/PHPMailer incluidos (XLSX nativo y `wp_mail`); sin archivos CSV en carpetas públicas del plugin; captura de formularios más allá de CF7; datos personales cifrados y opcionales.

## Seguridad y privacidad
- REST con sesión, nonce, capacidad y rate limiting del Core; exportaciones y envíos manuales con límite propio.
- Sin datos personales en hits ni sesiones; propiedades de eventos sin claves sensibles (correo, teléfono, nombre, contraseñas…).
- CSV/XLSX protegidos contra inyección de fórmulas; HTML del informe escapado; vista previa en `iframe` con `sandbox`.
- Los envíos programados con informe de REPORTS se generan con los permisos del autor de la programación.

## Limitaciones conocidas
- Sin JavaScript o con bloqueadores no se registra tráfico (los formularios de servidor sí cuentan como conversión, sin atribución).
- En modo sin cookies, «visitantes» son únicos diarios: la misma persona en días distintos cuenta varias veces; «nuevos/recurrentes» requiere el identificador propio.
- País solo con CDN/proxy que lo informe (o filtro `bxc_stats_country`).
- Para períodos anteriores a la retención de detalle no hay filtros, embudos, mapa de calor ni registros (solo agregados).
- La entrega de correo depende de `wp_mail()`: use SMTP. La puntualidad depende del Scheduler (WP-Cron o cron real con `wp action-scheduler run`).
- Las integraciones con plugins de formularios usan sus hooks documentados; conviene una prueba manual con cada plugin real antes de producción.

## Pruebas
`wp eval-file wp-content/plugins/bxc-agency-stats/tests/integration.php` (usuario `admin`). Ver `tests/RESULTS.md`.
