# Resultado de pruebas — bxc-agency-tasks 1.0.0

- Fecha: 2026-11-29
- Entorno: WordPress 6.8.3 · PHP 8.3.6 · MariaDB 10.11.14 · instalación limpia
- Instalación: Core 1.0.0 desde ZIP → actualización a 1.1.0 desde ZIP → 7 módulos desde ZIP (`wp plugin install … --activate`)
- Ejecutado dos veces seguidas sobre la misma base (idempotencia): resultados idénticos.
- Comando: `wp eval-file wp-content/plugins/bxc-agency-tasks/tests/integration.php`
- **Resultado: 90 correctas, 0 fallidas** (2.ª ejecución: 90 correctas, 0 fallidas)

```

1. Instalación y registro
  ✓ Módulo tasks activo
  ✓ Tabla wp_bxc_tasks
  ✓ Tabla wp_bxc_task_users
  ✓ Tabla wp_bxc_task_deps
  ✓ Tabla wp_bxc_task_comments
  ✓ Migración idempotente
  ✓ Capacidades concedidas
  ✓ Servicio tasks.service
  ✓ Tarea recurrente de recordatorios programada

2. Crear y validar
  ✓ Crear tarea → 201
  ✓ Descripción saneada (sin script, conserva formato)
  ✓ Etiquetas deduplicadas
  ✓ Colaborador sin acceso descartado
  ✓ Responsable notificado de la asignación
  ✓ Relaciones con cliente y campaña
  ✓ Nombre obligatorio
  ✓ Estado inválido
  ✓ Prioridad inválida
  ✓ Vencimiento antes del inicio
  ✓ Fecha imposible descartada
  ✓ Responsable sin acceso rechazado
  ✓ Cliente inexistente rechazado
  ✓ Módulo de origen no registrado

3. Subtareas y dependencias
  ✓ Subtarea hereda cliente de la principal
  ✓ Solo un nivel de subtareas
  ✓ Ficha incluye subtareas
  ✓ Listado raíz excluye subtareas
  ✓ No se finaliza con subtareas abiertas (409)
  ✓ Dependencia al crear
  ✓ Ciclo de dependencias rechazado
  ✓ Auto-dependencia rechazada
  ✓ No se finaliza con dependencias abiertas (409)
  ✓ Se puede avanzar (en proceso) aunque esté bloqueada
  ✓ Al completar dependencia se notifica desbloqueo
  ✓ Dependencia satisfecha → se puede finalizar
  ✓ Finalizar fija avance 100% y fecha de cierre
  ✓ Reabrir limpia fecha de cierre
  ✓ Quitar dependencia

4. Comentarios, avances, adjuntos
  ✓ Comentar → 201
  ✓ Comentario vacío rechazado
  ✓ Registro de avance actualiza % y pasa a "en proceso"
  ✓ Otro usuario no edita comentario ajeno
  ✓ Autor edita su comentario
  ✓ Eliminar comentario
  ✓ Adjuntar archivo (a ASSETS si está activo)
  ✓ Adjunto ejecutable rechazado
  ✓ Recurso adjunto registra uso por la tarea
  ✓ Quitar adjunto libera el recurso

5. Origen en otros módulos
  ✓ Tarea con origen resuelto por el módulo (sin duplicar datos)
  ✓ Relación de origen trazable
  ✓ Filtro por origen
  ✓ Stats por origen
  ✓ Origen cliente
  ✓ Dashboard de campaña muestra estadísticas de tareas

6. Vistas: Kanban, lista, calendario, cronograma
  ✓ Kanban: 6 columnas por estado (sin archivadas)
  ✓ Kanban: tarjeta en su columna
  ✓ Kanban: mover entre columnas y reordenar
  ✓ Kanban: mover a estado bloqueado → 409
  ✓ Kanban por responsable
  ✓ Calendario/cronograma: tareas que se solapan con el rango
  ✓ Rango inválido o > 92 días → 400
  ✓ Lista: por responsable
  ✓ Lista: "mis tareas" incluye colaboraciones
  ✓ Lista: búsqueda por etiqueta
  ✓ Lista: por prioridad
  ✓ Lista: orden por vencimiento (sin fecha al final)

7. Atrasos, indicadores y recordatorios
  ✓ Indicador de atrasadas
  ✓ Indicadores pendientes/totales coherentes
  ✓ Próximos vencimientos
  ✓ Filtro "atrasadas"
  ✓ Marca overdue/due_soon en la tarea
  ✓ Recordatorios: vence pronto + atrasada
  ✓ Recordatorios no se repiten
  ✓ Recordatorio de atraso tras vencer (una vez)
  ✓ Indicadores globales del dashboard disponibles

8. Edición, reasignación, duplicado, masivo, historial
  ✓ Reasignar notifica al nuevo responsable
  ✓ Cambiar colaboradores
  ✓ Duplicar con subtareas
  ✓ Reasignación masiva
  ✓ Cambio de estado masivo informa errores por tarea
  ✓ Archivadas ocultas por defecto
  ✓ Historial de modificaciones
  ✓ Resolver de módulo (para relaciones)

9. Permisos y eliminación
  ✓ Suscriptor → 403
  ✓ Solo lectura: no crea (403) pero comenta
  ✓ Participante sin edición puede registrar avance
  ✓ Eliminar tarea elimina subtareas, comentarios y dependencias
  ✓ Relaciones de la tarea eliminadas
  ✓ Inexistente → 404
  ✓ Eliminar cliente desvincula sus tareas (se conservan)

Resultado: 90 correctas, 0 fallidas
```
