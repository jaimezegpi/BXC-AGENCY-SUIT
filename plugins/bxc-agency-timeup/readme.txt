=== BXC Agency TIMEUP ===
Requires at least: 6.4
Tested up to: 6.8
Requires PHP: 8.1
Requires Plugins: bxc-agency-core
Stable tag: 1.1.0
License: GPLv2 or later

Monitoreo de disponibilidad, rendimiento, seguridad y cambios de los sitios web de los clientes.

== Description ==
Ver README.md.

== Changelog ==
= 1.1.0 =
Retiro de CAMPAIGNS y TASKS (suite paso 6). Requiere Core 1.5.0.
- Monitores sin campaña.
- Retirada la acción «Crear tarea» de los incidentes (`POST /timeup/incidents/{id}/task` responde 404). Los incidentes conservan su `task_id` histórico en la base, sin uso.

= 1.0.1 =
Corrección: nombre del cliente en el panel. Ver CHANGELOG.md.

= 1.0.0 =
Primera versión. Ver CHANGELOG.md.
