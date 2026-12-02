# BXC Agency Suite

Suite modular de plugins WordPress para agencias: un Core con dashboard Front-End y módulos independientes que se integran entre sí.

Requisitos: WordPress 6.4+, PHP 8.1+, enlaces permanentes activados (cualquier estructura distinta de «Simple»). Excepción: `bxc-agency-stats` funciona solo (sin el Core) desde PHP 7.4.33.

## Plugins

| Plugin | Versión | Función |
|---|---|---|
| `bxc-agency-core` | 1.5.0 | Base: dashboard Front-End, clientes, permisos, auditoría, notificaciones, medios privados, cola de tareas, API REST, sistema de diseño |
| `bxc-agency-url` | 1.1.0 | URLs marcadas con UTM y verificación |
| `bxc-agency-qr` | 1.1.0 | Códigos QR |
| `bxc-agency-qr-card` | 1.1.0 | Tarjetas de contacto con QR |
| `bxc-agency-emms` | 1.1.0 | Emailings (editor y exportación) |
| `bxc-agency-timeup` | 1.1.0 | Monitoreo de sitios e incidentes |
| `bxc-agency-stats` | 2.2.0 | Métricas del sitio: tráfico, campañas UTM, eventos configurables, conversiones, embudos, leads, informes y envíos programados por correo (sucesor de BXC-Stats 1.x). **Funciona también sin el Core** (panel en el escritorio de WordPress). Se instala también en cada sitio cliente para DATA-VIEWER |
| `bxc-agency-data-viewer` | 2.0.0 | Visor de STATS de los sitios conectados (toda la interfaz de STATS, en solo lectura) |
| `bxc-agency-reports` | 1.1.0 | Informes PDF/web con datos de todos los módulos |

Retirados en el paso 6 (1.5.0 del Core): `bxc-agency-campaigns`, `bxc-agency-tasks`, `bxc-agency-assets` y `bxc-agency-datalink` (lo sustituye STATS 2.2 + DATA-VIEWER 2.0). Ver `docs/entregas/INFORME-PASO-6.md`.

Todos los módulos requieren el Core, salvo `bxc-agency-stats` (independiente o integrado según haya Core 1.5.0+).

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
Último resultado: ver `docs/entregas/INFORME-PASO-6.md`. DATA-VIEWER necesita un segundo WordPress con STATS (`BXC_DV_STATS_PATH`).

## Licencia
GPL-2.0-or-later; REPORTS GPL-3.0-or-later (incluye php-svg-lib LGPL-3 dentro de dompdf).
