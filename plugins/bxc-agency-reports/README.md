# BXC Agency REPORTS 1.1.0

Informes profesionales para clientes con datos reales de los módulos de BXC Agency Suite. Genera PDF y versión web, guarda cada versión con sus datos congelados y permite compartir un enlace revocable.

Requiere WordPress 6.4+, PHP 8.1+ (mbstring, DOM, GD) y **BXC Agency Core 1.3.0+**. Los demás módulos son opcionales: cada fuente de datos se activa si su módulo está activo y el usuario tiene permiso.

## Instalación y actualización
1. Plugins → Añadir nuevo → Subir plugin → `bxc-agency-reports-1.1.0.zip` → Activar.
2. La activación crea la tabla `{prefijo}bxc_report_versions` (migración versionada: `bxc_reports_db_version`). Al actualizar, la migración se aplica sola en `plugins_loaded`.
3. Los administradores reciben los permisos al activar el módulo en la suite; asígnelos a otros roles en Configuración → Permisos.

Desinstalar conserva los datos salvo que la opción `bxc_reports_delete_data` esté activa (en ese caso borra informes, versiones, archivos, plantillas y permisos).

## Uso
- **Informes → Nuevo informe**: elija tipo (define las secciones iniciales), diseño, cliente y período. Despliegue cada sección para elegir fuente, qué mostrar (indicadores, gráfico, tabla) y qué indicadores. La vista previa de la derecha usa datos actuales.
- **Generar**: crea una versión (PDF + web). Si el volumen es alto se genera en segundo plano y llega una notificación.
- **Versiones**: descarga PDF o abre la versión web de cualquier versión; se conservan las últimas 20.
- **Enlace para el cliente**: muestra la última versión generada (no datos en vivo). Añadir `/pdf` para el PDF. Revocable.
- **Plantillas**: «Guardar como plantilla» desde un informe; «Usar» crea un informe con esa estructura y marca.

## Qué datos incluye y cómo se marcan
| Fuente | Datos | Naturaleza |
|---|---|---|
| EMMS / QR / URL | Piezas, enviadas/creadas, verificación de enlaces | Real |
| EMMS / QR / URL | Aperturas, clics, escaneos | **No disponible** (la suite no envía correos ni redirige enlaces) |
| EMMS / QR / URL | Sesiones atribuidas (fuente y campaña UTM de las piezas, medidas por el STATS de los sitios conectados en DATA-VIEWER) | Real, si hay sitios conectados |
| TIMEUP | Disponibilidad, tiempo medio, inspecciones, incidentes, tiempo de resolución | Real |
| TIMEUP | Tiempo sin servicio | ≈ Estimado (inspecciones fallidas × intervalo) |
| DATA-VIEWER | Sesiones, visitantes, páginas vistas, canales, campañas UTM, conversiones y número de leads (consulta al STATS de cada sitio conectado) | Real; un sitio sin respuesta deja datos parciales con nota |
| DATA-VIEWER | Visitantes de varios sitios | ≈ Estimado (suma de visitantes de cada sitio) |
| STATS (local) | Resumen, tendencia, canales, campañas UTM, páginas, conversiones | Real |

Nunca se incluyen datos personales de leads (solo el conteo).

## Seguridad
- Todo texto se escapa; los textos libres admiten solo `p, br, strong, em, u, ul, ol, li, h3, h4, blockquote, a[href]` (wp_kses).
- HTML sin scripts; imágenes y gráficos incrustados como data-URI. La versión web y el enlace público se sirven con CSP `default-src 'none'`.
- dompdf sin acceso remoto, sin PHP embebido, `chroot` a sus fuentes. Archivos generados en el almacenamiento privado del Core.
- La generación usa los permisos de quien la pide (también en segundo plano): sin permiso de un módulo, su sección sale «No disponible».

## Extensión
- Filtro `bxc_reports_sources`: agrega fuentes `modulo.clave` ⇒ `[module, label, cap, needs, indicators, displays, fetch(ctx)]`; `fetch` devuelve `{status, note, as_of, kpis, chart, table, notes}` (ver `src/Sources.php`).
- Filtros `bxc_reports_async_threshold` (24) y `bxc_reports_keep_versions` (20).
- Evento `report.generated` (`bxc_event_report_generated`): `id, version, version_id, client_id, user_id`.

## API REST (`bxc/v1`)
| Método | Ruta | Permiso |
|---|---|---|
| GET/POST/PUT/DELETE | `/reports/items[/{id}]`, `/duplicate`, `/history` | view / edit / delete |
| POST/DELETE | `/reports/items/{id}/public` | publish |
| GET | `/reports/meta`, `/reports/templates`, `/reports/recent` | view |
| POST | `/reports/preview` (HTML) | edit |
| POST | `/reports/items/{id}/generate` (`mode`: auto, inline, async) | edit |
| GET | `/reports/items/{id}/versions`, `/reports/versions/{id}[?snapshot=1]` | view |
| GET | `/reports/versions/{id}/pdf`, `/html` | view |
| DELETE | `/reports/versions/{id}` | delete |
| POST/PUT/DELETE | `/reports/templates[/{id}]`, `/reports/items/{id}/template` | edit |
| POST | `/reports/image` (logotipo o imagen de sección) | edit |

## Limitaciones
- Aperturas, clics y escaneos no se miden en la suite (se informan como no disponibles).
- dompdf no soporta flexbox/grid: el diseño del PDF usa tablas; fuentes incluidas: DejaVu Sans y las 14 estándar.
- Imágenes: PNG, JPEG o GIF subidas al módulo (se reducen a 1600 px); SVG y WebP no se incrustan.
- Tablas limitadas a 200 filas por sección; períodos de hasta 730 días.

## Pruebas
`wp eval-file wp-content/plugins/bxc-agency-reports/tests/integration.php` — ver `tests/RESULTS.md`.
