# Changelog — BXC Agency STATS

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
