# Changelog

## 1.1.0 — 2026-12-01
Retiro de CAMPAIGNS, TASKS, ASSETS y DATA-LINK (suite paso 6). Requiere Core 1.5.0.
- Fuentes retiradas: `campaigns.*`, `tasks.progress`, `dataviewer.activity`. Tipo de informe «Actividad» retirado (10 tipos). Preajuste de período «Fechas de la campaña» retirado: informes antiguos con ese preajuste usan «Últimos 30 días».
- El tipo «Campaña» se mantiene como plantilla, filtrado por cliente.
- Fuentes de DATA-VIEWER reescritas sobre BXC STATS: `dataviewer.traffic` (sesiones, visitantes, páginas vistas), `dataviewer.sources` (canales y campañas UTM), `dataviewer.forms` (conversiones, tasa y leads). Un sitio sin respuesta deja datos parciales con nota.
- Logotipo e imágenes de secciones solo por subida (`POST /reports/image`); se retiró el logotipo automático del cliente desde ASSETS. Secciones de imagen antiguas de ASSETS quedan sin imagen.
- Retirada la acción «Crear tarea de seguimiento» (`POST /reports/items/{id}/task` → 404) y el panel de informes de la campaña.

## 1.0.0 — 2026-11-29
Primera versión (Etapa 4). Requiere BXC Agency Core 1.3.0.
- Informes (CPT `bxc_report`): título, subtítulo, tipo, diseño, cliente, campaña, período, estructura de secciones, marca, etiquetas y notas. Estados: borrador, generado, archivado.
- 11 tipos con estructura predefinida: ejecutivo consolidado, campaña, email marketing, códigos QR, tráfico, conversiones, formularios, monitoreo, disponibilidad, actividad y personalizado.
- Períodos: 7/30/90 días, mes en curso, mes anterior, trimestre anterior, año en curso, fechas de la campaña y personalizado (máx. 730 días); comparación opcional con el período anterior de igual duración.
- Secciones: resumen ejecutivo automático, datos de un módulo (indicadores, gráfico y/o tabla; selección de indicadores; comentario del analista), texto, imagen de Recursos, conclusiones y salto de página. Portada e índice opcionales.
- 12 fuentes de datos de solo lectura: campañas (ficha y campañas del período), tareas (avance, vencidas, cumplimiento de plazos), EMMS, QR y URL (inventario + sesiones atribuidas por UTM medidas en DATA-VIEWER), TIMEUP (disponibilidad, tiempo de respuesta, caída estimada, incidentes y tiempo de resolución) y DATA-VIEWER (tráfico, fuentes y campañas, conversiones de formularios, actividad administrativa). Filtro `bxc_reports_sources` para fuentes de terceros.
- Cada dato se marca como real, estimado (≈) o «No disponible» con su motivo. Aperturas, clics y escaneos no se miden en la suite y nunca se inventan. Se indica la fecha de actualización de los datos.
- 5 diseños (ejecutiva, técnica, marketing, monitoreo, personalizada) con colores de marca, logotipo (elegido o el «Logotipo» del cliente en Recursos), nombre de agencia, pie de página y marca «Confidencial». Plantillas propias reutilizables (`bxc_reports_templates`).
- Generación: PDF A4 con dompdf 3.1.6 incluido (espacio de nombres `BXC\Vendor\…`, sin acceso remoto) y versión web HTML autónoma; gráficos SVG; numeración de páginas. Inmediata o en segundo plano (automática según volumen, filtro `bxc_reports_async_threshold`), con los permisos de quien la pide.
- Versiones (tabla `bxc_report_versions`): datos congelados (instantánea JSON), HTML y PDF como archivos privados, duración, páginas y tamaño. Se conservan las últimas 20 (filtro `bxc_reports_keep_versions`); versiones atascadas pasan a error a los 30 minutos.
- Vista previa en vivo en el constructor (no guarda versiones). Enlace público revocable que sirve la última versión (HTML o `/pdf`), con permiso propio `bxc_reports_publish`.
- Integraciones: botón «Crear informe» en campañas, grupo «Informes» en el panel de campaña, tarea de seguimiento en TASKS con origen el informe, logotipos e imágenes de ASSETS, evento `report.generated`, notificación al usuario, auditoría de generación y descargas, indicador global «Informes (30 días)».
- Permisos: `bxc_reports_view`, `bxc_reports_edit`, `bxc_reports_delete`, `bxc_reports_publish`.
