# Resultados de pruebas — BXC Agency STATS 2.0.0

**Estado: pendiente de ejecución en un WordPress real.**

La suite `tests/integration.php` (≈ 95 comprobaciones en 11 bloques) se escribió junto con el código, pero en el entorno de desarrollo de esta entrega no había PHP ni WordPress disponibles, por lo que aún no se ha ejecutado. Antes de publicar:

```
wp plugin activate bxc-agency-core bxc-agency-stats
wp eval-file wp-content/plugins/bxc-agency-stats/tests/integration.php
```

Requisitos: usuario `admin`, Core 1.3.0+. Opcional: REPORTS activo (prueba la fuente de datos), ZipArchive (XLSX). La prueba respalda y restaura las tablas `bxc_stats_*` y los ajustes; si existe una tabla real de BXC-Stats 1.x, omite la prueba de importación para no alterarla.

## Cobertura
1. Clasificación: bots, dispositivo/sistema, canales (orgánico, pagado por gclid, email, social pagado), rutas sin parámetros.
2. Recolección: bot, host ajeno, sesión inválida, IP y CIDR excluidos, página vista, deduplicación, atribución de entrada/salida, ausencia de IP/UA, interacción monotónica, evento automático, propiedades sensibles descartadas, evento no declarado.
3. Eventos REST: creación, normalización de clave, clave reservada/duplicada, selector obligatorio, regex inválida, hooks bloqueados, config JS sin eventos de servidor, conversión con valor, «una vez por sesión», evento de servidor atribuido por huella, `stats.conversion` en el bus.
4. Leads: guardado, cifrado en base, atribución, mapeo de campos, campo sensible descartado, búsqueda por correo (hash), permisos, estado.
5. Consultas e informes: totales, rebote, leads, canales, segmentos (dispositivo, página, evento), páginas, serie rellenada, explorador, 19 secciones, HTML escapado, CSV (BOM, fórmulas), XLSX, fuentes de REPORTS.
6. Embudos: creación, validación, cálculo secuencial.
7. Consolidación: hasta ayer, coherencia, idempotencia, modo agregado = detalle, desglose desde agregados.
8. Envíos: saneamiento de destinatarios, próxima ejecución semanal/mensual, envío (un correo por destinatario, HTML, adjuntos, temporales borrados), registro, despachador, correo de prueba inválido.
9. Migración 1.x: importación de visitas, conversión y lead cifrado.
10. Permisos REST y saneamiento de ajustes.
11. Limpieza por retención.

Comprobación estática realizada en esta entrega: sintaxis de `assets/tracker.js` y `assets/stats.js` (ver informe de entrega).
