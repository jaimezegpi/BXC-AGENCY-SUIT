# BXC Agency TASKS 1.0.1

Gestión de tareas y productividad del equipo. Módulo de **BXC Agency Suite**; requiere BXC Agency Core.

## Requisitos
- BXC Agency Core **1.1.0** o superior activo.
- WordPress 6.4+ · PHP 8.1+

## Instalación
1. Instalar y activar primero **BXC Agency Core 1.1.0**.
2. Plugins → Añadir nuevo → Subir plugin → `bxc-agency-tasks-1.0.0.zip` → Activar.
3. Abrir `/bxc-agency/tasks`. Las capacidades (`bxc_tasks_view`, `bxc_tasks_edit`, `bxc_tasks_delete`) se conceden a los roles Administrador y Developer. Otros usuarios: rol Developer, o asignar esas capacidades con un gestor de roles; el acceso a la suite se controla en *Configuración → Acceso de usuarios*.

## Actualización
Desde GitHub con BXC Agency Core 1.4.0 o superior (*Escritorio > Actualizaciones*, admite actualizaciones automáticas). Manual: subir el ZIP nuevo y aceptar *Reemplazar la versión actual*. Los datos se conservan; la versión instalada queda en la opción `bxc_tasks_version`.

## Desinstalación
Desactivar no borra datos. Al **borrar** el plugin, los datos solo se eliminan si la opción `bxc_tasks_delete_data` vale `1` (`wp option update bxc_tasks_delete_data 1`).

## Funciones
- Tablas propias (`bxc_tasks`, `bxc_task_users`, `bxc_task_deps`, `bxc_task_comments`), migración versionada `bxc_tasks_db_version`.
- Vistas Kanban (arrastrar), lista, calendario y cronograma; filtros por estado, prioridad, responsable, cliente, campaña y fechas.
- Subtareas, dependencias (sin ciclos), responsables múltiples, comentarios, historial.
- Adjuntos: recursos de ASSETS o, sin ASSETS, archivos privados del Media Manager.
- Origen: una tarea puede nacer de cualquier registro (emailing, QR, URL, campaña…) y lo enlaza.
- Notificaciones de asignación, colaboración, cambio de estado y de vencimiento, desbloqueo por dependencias y recordatorios (cada hora); acciones masivas.

## API REST (`bxc/v1`)
Rutas estándar `/tasks/items` (listar, crear, ver, editar, eliminar, duplicar, enlace público, historial): ver `docs/REST.md` del Core.

| Método | Ruta | Capacidad |
|---|---|---|
| GET · POST | `/tasks/items` | view / edit |
| GET · PUT · DELETE | `/tasks/items/{id}` | view / edit / delete |
| POST | `/tasks/items/{id}/duplicate` · `/move` · `/dependencies` | edit |
| GET · POST | `/tasks/items/{id}/comments` · PUT/DELETE `/tasks/comments/{id}` | view |
| POST · DELETE | `/tasks/items/{id}/attachments[/{asset|media}/{ref}]` | edit |
| GET | `/tasks/items/{id}/history` · `/tasks/stats` · `/tasks/board` · `/tasks/range` | view |
| POST | `/tasks/bulk` | edit |

## Pruebas
`wp eval-file wp-content/plugins/bxc-agency-tasks/tests/integration.php` (usuario administrador `admin`; crea datos de prueba con sufijo aleatorio). Las secciones que dependen de otros módulos (CAMPAIGNS, ASSETS) asumen que están activos. Resultado de esta versión: `tests/RESULTS.md`.

## Limitaciones conocidas
- Las etiquetas de días del calendario siguen el idioma del navegador.
- Sin tareas recurrentes en esta versión.
