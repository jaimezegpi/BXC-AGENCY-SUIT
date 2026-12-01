=== BXC Agency REPORTS ===
Requires at least: 6.4
Tested up to: 6.8
Requires PHP: 8.1
Requires Plugins: bxc-agency-core
Stable tag: 1.1.0
License: GPLv2 or later (paquete con php-svg-lib LGPL-3: GPLv3 or later)

Informes profesionales para clientes con datos reales de todos los módulos de la suite: PDF, versión web y versiones.

== Description ==
Ver README.md.

== Changelog ==
= 1.1.0 =
Retiro de CAMPAIGNS, TASKS, ASSETS y DATA-LINK (suite paso 6). Requiere Core 1.5.0.
- Fuentes retiradas: `campaigns.*`, `tasks.progress`, `dataviewer.activity`. Tipo de informe «Actividad» retirado (10 tipos). Preajuste de período «Fechas de la campaña» retirado: informes antiguos con ese preajuste usan «Últimos 30 días».
- El tipo «Campaña» se mantiene como plantilla, filtrado por cliente.
- Fuentes de DATA-VIEWER reescritas sobre BXC STATS: `dataviewer.traffic` (sesiones, visitantes, páginas vistas), `dataviewer.sources` (canales y campañas UTM), `dataviewer.forms` (conversiones, tasa y leads). Un sitio sin respuesta deja datos parciales con nota.
- Logotipo e imágenes de secciones solo por subida (`POST /reports/image`); se retiró el logotipo automático del cliente desde ASSETS. Secciones de imagen antiguas de ASSETS quedan sin imagen.
- Retirada la acción «Crear tarea de seguimiento» (`POST /reports/items/{id}/task` → 404) y el panel de informes de la campaña.

= 1.0.0 =
Primera versión. Ver CHANGELOG.md.
