# BXC Agency Suite — Entrega paso 5: STATS

Fecha: 2026-11-29

## Paquete

| ZIP | Versión | Requiere | Cambio |
|---|---|---|---|
| `bxc-agency-stats-2.0.0.zip` | 2.0.0 (nuevo en la suite; sucesor de BXC-Stats 1.x) | Core 1.3.0 | Métricas completas, eventos configurables, conversiones, embudos, leads, informes y envíos programados por correo |

Sin cambios de código en el Core ni en otros módulos: STATS se integra solo por contratos públicos (registro de módulo, RecordType, Scheduler, notificaciones, auditoría, bus de eventos, filtro `bxc_reports_sources`, `BXC.registerRecordAction`). Se actualizó la documentación (`README.md` de la suite y `bxc-agency-core/docs/HOOKS.md`).

## Origen
Repositorio `github.com/jaimezegpi/bxc_stats` (BXC-Stats 1.x): captura de UTM en sesión PHP, visitas únicas por página, envíos de Contact Form 7 con nombre/correo/teléfono, listado filtrable y exportación CSV/XLSX, y una API externa. Problemas encontrados y resueltos en 2.0.0:
- Inyección SQL en filtros, inserciones, `post_id`, nombres de columna y `session_id`.
- `session_start()` y `date_default_timezone_set('America/Santiago')` globales en cada carga (rompen caché de página, otros plugins y fechas de WordPress).
- `bxc_stats_core.php`: claves de API y credenciales de base de datos en el código, `display_errors` activado, correo de exportación sin autenticación.
- CSV/XLSX con datos personales escritos en la carpeta pública del plugin.
- Errores funcionales: `utm_origin` y `utm_term` sobrescritos por `gclid`, columna `utm_campaig`, `Telefono` leía `telefono`, consultas `dbDelta` usadas para INSERT/UPDATE.
- PHPExcel (abandonado, incompatible con PHP 8) y PHPMailer incluidos.

## Instalación
1. Instalar el Core 1.3.0+ si no está.
2. Plugins → Añadir nuevo → Subir plugin → `bxc-agency-stats-2.0.0.zip` → Activar. Crea `bxc_stats_hits|sessions|daily|leads|deliveries` (`bxc_stats_db_version` = 1).
3. Si BXC-Stats 1.x está activo, desactivarlo (aviso en el escritorio). *Estadísticas → Ajustes → Importar datos de BXC-Stats 1.x* (opcionalmente con leads).
4. Revisar *Ajustes*: identificación (sin cookies por defecto), consentimiento, exclusiones, eventos automáticos, captura de leads (desactivada por defecto), retención, cliente dueño del sitio.
5. Permisos para otros roles en *Configuración → Permisos*: `bxc_stats_view`, `bxc_stats_edit`, `bxc_stats_reports`, `bxc_stats_export`, `bxc_stats_leads`.
6. Para los envíos por correo: SMTP configurado y, recomendado, cron real del sistema.

## Implementado
Ver `plugins/bxc-agency-stats/README.md`. Resumen:
- Medición propia (script de ≈ 6 KB, endpoint público siempre 204), sesiones con atribución y 12 canales, interacción, rebote, SPA, relleno de campos UTM.
- Eventos automáticos (7) y propios con 8 disparadores (clic, envío, visible, página, scroll, tiempo, JS, hook de WordPress), etiqueta, valor, frecuencia, rutas y conversión.
- Formularios y comercio: CF7, WPForms, Gravity, Elementor Pro, Ninja, Fluent, WooCommerce; leads cifrados opcionales.
- 12 vistas: resumen, adquisición, comportamiento, audiencia, eventos, embudos, tiempo real, registros, leads, informes, envíos, ajustes. Segmentación, comparación, exportación CSV/XLSX/PDF.
- Envíos programados (diario, semanal, mensual, trimestral) con adjuntos e informe de REPORTS opcional.
- Integraciones: 5 fuentes para REPORTS, alcance por campaña de CAMPAIGNS, cliente del sitio, dashboard, notificaciones, auditoría y bus de eventos.

## Probado
- Sintaxis JavaScript (`node --check`) de `tracker.js` y `stats.js`: correcta.
- Balance estructural de todos los archivos PHP (paréntesis, corchetes y llaves fuera de cadenas y comentarios): correcto.
- **No ejecutado**: `php -l` y la suite funcional `tests/integration.php` (no había PHP ni WordPress en el entorno de esta entrega). Deben ejecutarse en un WordPress de pruebas antes de producción; ver `plugins/bxc-agency-stats/tests/RESULTS.md`.

## Limitaciones
Ver README del módulo. Principales: requiere JavaScript para el tráfico; visitantes únicos diarios en modo sin cookies; país solo con CDN; filtros y embudos limitados a la retención de detalle; entrega de correo dependiente de `wp_mail()`/SMTP; integraciones con plugins de formularios pendientes de prueba manual con cada plugin real.
