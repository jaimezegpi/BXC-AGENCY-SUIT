# Resultados de pruebas — BXC Agency STATS 2.1.2

## PHP 7.4 (2.1.2)
- **Sintaxis**: `tests/php74-compat.php` sobre los 36 archivos PHP → compatible. Control: detecta los 31 casos de la versión 2.1.1 y 10/10 construcciones de PHP 8 en un archivo de prueba.
- **Ejecución en PHP 7.4.33: pendiente.** En este entorno solo hay PHP 8.2; la suite funcional se ejecutó en 8.2 tras la conversión (119/119 sin Core, 111/111 con Core). Antes de producción en un servidor con 7.4: `wp eval-file wp-content/plugins/bxc-agency-stats/tests/integration.php`.

**Estado: ejecutadas, 0 fallos.** Fecha: 2026-11-30.

## Entorno
WordPress 7.1.5 de pruebas aislado (base de datos propia), PHP 8.2.12 CLI (con sodium, GD y ZipArchive; en la ejecución de 2.1.0 ZipArchive no estaba cargado y la exportación XLSX quedó sin probar), MariaDB 10.4.32. Plugins de la suite desde este repositorio.

```
wp plugin activate bxc-agency-stats            # modo independiente
wp eval-file wp-content/plugins/bxc-agency-stats/tests/integration.php
wp plugin activate bxc-agency-core bxc-agency-campaigns bxc-agency-reports   # modo suite
wp eval-file wp-content/plugins/bxc-agency-stats/tests/integration.php
```
(Equivalente sin WP-CLI usado en esta ejecución: `php -r` cargando `wp-load.php` e incluyendo el archivo de pruebas.)

## Resultados
| Escenario | Resultado |
|---|---|
| STATS solo (modo independiente) | **119/119** |
| STATS + Core 1.3.0 + CAMPAIGNS + REPORTS (modo suite) | **111/111** |
| Vuelta a modo independiente tras retirar el Core | **119/119** |
| `bxc-agency-core/tests/integration.php` con STATS activo | 146/146 |
| `bxc-agency-core/tests/cross-modules.php` (Core, CAMPAIGNS, REPORTS, STATS) | 12/12 |
| `php -l` de todos los archivos PHP · `node --check` de los JS | sin errores |

La diferencia de recuento entre modos se debe a comprobaciones propias de cada modo (fuentes de REPORTS y cifrado cruzado con el Core en modo suite; permisos, hooks sin Core, actividad, WP-Cron, página del escritorio y aislamiento de estilos en modo independiente).

## Comprobaciones adicionales (manuales, en el mismo sitio)
- **Cambio de modo**: un evento creado sin el Core se lee con el RecordType del Core y viceversa; un dato cifrado sin el Core se descifra con él; las 4 tareas recurrentes pasan de WP-Cron (`bxc_stats_job`) a Action Scheduler y de vuelta, sin avisos de PHP.
- **Panel independiente dentro del escritorio** (`wp-admin/admin.php?page=bxc-stats`, servidor PHP embebido, datos de demostración): menú lateral y barra de WordPress intactos (tipografía, fondo y colores del escritorio sin cambios; `<html>` sin atributos del panel), pestañas que conservan período y segmento en la URL, recarga directa de rutas internas, modal de segmentación por encima de la barra de WordPress, formularios de Ajustes con el estilo del panel, guardado y registro en *Actividad*; sin peticiones fallidas ni errores de PHP. Widget en el escritorio.
- **Exportación a Excel** corregida en 2.1.1 (`wp_tempnam()` no existe fuera de wp-admin): cubierta por «XLSX válido» y «Correo HTML con adjuntos».
- **Desinstalación** con `bxc_stats_delete_data`: 0 tablas, 0 opciones, 0 CPT, 0 tareas de WP-Cron y capacidades retiradas.

## Cobertura de `tests/integration.php`
1. Clasificación: bots, dispositivo/sistema, canales, rutas sin parámetros.
2. Recolección: bot, host ajeno, sesión inválida, IP y CIDR excluidos, página vista, deduplicación, atribución, ausencia de IP/UA, interacción monotónica, eventos automáticos, propiedades sensibles, evento no declarado.
3. Eventos REST: creación, clave normalizada/reservada/duplicada, validaciones, hooks bloqueados, conversión, «una vez por sesión», evento de servidor atribuido, `stats.conversion`.
4. Leads: cifrado, atribución, mapeo, campo sensible descartado, búsqueda por correo, permisos, estado.
5. Consultas e informes: totales, rebote, segmentos, serie, explorador, 19 secciones, HTML escapado, CSV/XLSX, fuentes de REPORTS (modo suite).
6. Embudos. 7. Consolidación (idempotencia, agregados = detalle). 8. Envíos programados (correo por destinatario, adjuntos, despachador). 9. Migración 1.x. 10. Permisos REST y saneamiento de ajustes.
11. Modo de funcionamiento: modo detectado, `meta.core`, URL del panel, cifrado propio y compatibilidad con el Core, respuestas binarias, RecordStore (validación, saneamiento, archivado, borrado) y, sin Core, permisos de administradores, hooks `bxc_event_*`, actividad, rutas del panel, WP-Cron, regla de reescritura y permisos de suscriptor.
12. Limpieza: no borra detalle sin consolidar; sí tras consolidar.

## Pendiente
- Prueba manual con cada plugin de formularios real (CF7, WPForms, Gravity, Elementor Pro, Ninja, Fluent, WooCommerce).
- Entrega real de correo con SMTP (en las pruebas se intercepta `wp_mail`).
- PDF: generación con el motor de REPORTS en un servidor con dompdf operativo.
