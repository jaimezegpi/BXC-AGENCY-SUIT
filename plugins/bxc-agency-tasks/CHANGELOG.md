# Changelog

## 1.0.1 — 2026-11-29
- Cabecera `Update URI`: el plugin se actualiza desde GitHub Releases mediante BXC Agency Core 1.4.0 o superior (actualizador nativo y actualizaciones automáticas). Sin cambios funcionales ni de datos.

## 1.0.0 — 2026-11-29
Primera versión (Etapa 2).
- Tablas propias (`bxc_tasks`, `bxc_task_users`, `bxc_task_deps`, `bxc_task_comments`), migración versionada `bxc_tasks_db_version`.
- Vistas Kanban (arrastrar), lista, calendario y cronograma; filtros por estado, prioridad, responsable, cliente, campaña y fechas.
- Subtareas, dependencias (sin ciclos), responsables múltiples, comentarios, historial.
- Adjuntos: recursos de ASSETS o, sin ASSETS, archivos privados del Media Manager.
- Origen: una tarea puede nacer de cualquier registro (emailing, QR, URL, campaña…) y lo enlaza.
- Notificaciones de asignación, colaboración, cambio de estado y de vencimiento, desbloqueo por dependencias y recordatorios (cada hora); acciones masivas.
