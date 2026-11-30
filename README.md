# BXC Agency Suite

Suite modular de plugins WordPress para agencias: un Core con dashboard Front-End y módulos independientes que se integran entre sí.

Requisitos: WordPress 6.4+, PHP 8.1+, enlaces permanentes activados (cualquier estructura distinta de «Simple»). Excepción: `bxc-agency-stats` funciona solo (sin el Core) desde PHP 7.4.33.

## Plugins

| Plugin | Versión | Función |
|---|---|---|
| `bxc-agency-core` | 1.3.0 | Base: dashboard Front-End, clientes, permisos, auditoría, notificaciones, medios privados, cola de tareas, API REST, sistema de diseño |
| `bxc-agency-assets` | 1.0.0 | Recursos (logos, imágenes, documentos) |
| `bxc-agency-tasks` | 1.0.0 | Tareas con origen en otros módulos |
| `bxc-agency-campaigns` | 1.0.0 | Campañas como eje (UTM, agrupación) |
| `bxc-agency-url` | 1.0.0 | URLs marcadas con UTM y verificación |
| `bxc-agency-qr` | 1.0.0 | Códigos QR |
| `bxc-agency-qr-card` | 1.0.0 | Tarjetas de contacto con QR |
| `bxc-agency-emms` | 1.0.0 | Emailings (editor y exportación) |
| `bxc-agency-timeup` | 1.0.1 | Monitoreo de sitios e incidentes |
| `bxc-agency-data-viewer` | 1.0.1 | Datos de sitios cliente (tráfico, formularios, actividad) |
| `bxc-agency-datalink` | 1.0.0 | Se instala en cada sitio cliente; API firmada para DATA-VIEWER (independiente del Core) |
| `bxc-agency-reports` | 1.0.0 | Informes PDF/web con datos de todos los módulos |
| `bxc-agency-stats` | 2.1.2 | Métricas del sitio: tráfico, campañas UTM, eventos configurables, conversiones, embudos, leads, informes y envíos programados por correo (sucesor de BXC-Stats 1.x). **Funciona también sin el Core** (panel en el escritorio de WordPress) |

Todos los módulos requieren el Core, salvo `bxc-agency-datalink` (se instala en sitios cliente) y `bxc-agency-stats` (independiente o integrado según haya Core 1.3.0+).

Cada plugin incluye `README.md`, `CHANGELOG.md`, `readme.txt`, `tests/` y `tests/RESULTS.md`.

## Estructura
- `plugins/` — código fuente de cada plugin (carpeta = slug del plugin).
- `docs/entregas/` — informes de cada entrega (implementado, probado, limitaciones).
- `plugins/bxc-agency-core/docs/` — guía para módulos (`MODULES.md`) y eventos (`HOOKS.md`).

## Generar los ZIP
`./build.sh` → `dist/{slug}-{versión}.zip`. Instalar primero el Core y luego los módulos (Plugins → Añadir nuevo → Subir plugin).

## Pruebas
Funcionales, sobre un WordPress real con WP-CLI:
```
wp eval-file wp-content/plugins/bxc-agency-{modulo}/tests/integration.php
wp eval-file wp-content/plugins/bxc-agency-core/tests/cross-modules.php
```
Último resultado (instalación limpia y actualización): 1148/1148. Ver `docs/entregas/INFORME-PASO-4.md`.

## Licencia
GPL-2.0-or-later; REPORTS GPL-3.0-or-later (incluye php-svg-lib LGPL-3 dentro de dompdf).
