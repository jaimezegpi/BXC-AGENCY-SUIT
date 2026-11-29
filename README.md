# BXC Agency Suite

Suite modular de plugins WordPress para agencias: un Core con dashboard Front-End y módulos independientes que se integran entre sí.

Requisitos: WordPress 6.4+, PHP 8.1+, enlaces permanentes activados (cualquier estructura distinta de «Simple»).

## Plugins

| Plugin | Versión | Función |
|---|---|---|
| `bxc-agency-core` | 1.4.0 | Base: dashboard Front-End, clientes, permisos, auditoría, notificaciones, medios privados, cola de tareas, API REST, sistema de diseño |
| `bxc-agency-assets` | 1.0.1 | Recursos (logos, imágenes, documentos) |
| `bxc-agency-tasks` | 1.0.1 | Tareas con origen en otros módulos |
| `bxc-agency-campaigns` | 1.0.1 | Campañas como eje (UTM, agrupación) |
| `bxc-agency-url` | 1.0.1 | URLs marcadas con UTM y verificación |
| `bxc-agency-qr` | 1.0.1 | Códigos QR |
| `bxc-agency-qr-card` | 1.0.1 | Tarjetas de contacto con QR |
| `bxc-agency-emms` | 1.0.1 | Emailings (editor y exportación) |
| `bxc-agency-timeup` | 1.0.2 | Monitoreo de sitios e incidentes |
| `bxc-agency-data-viewer` | 1.0.2 | Datos de sitios cliente (tráfico, formularios, actividad) |
| `bxc-agency-datalink` | 1.1.0 | Se instala en cada sitio cliente; API firmada para DATA-VIEWER (independiente del Core) |
| `bxc-agency-reports` | 1.0.1 | Informes PDF/web con datos de todos los módulos |

Cada plugin incluye `README.md`, `CHANGELOG.md`, `readme.txt`, `tests/` y `tests/RESULTS.md`.

## Estructura
- `plugins/` — código fuente de cada plugin (carpeta = slug del plugin).
- `docs/entregas/` — informes de cada entrega (implementado, probado, limitaciones).
- `tools/` — publicación de versiones (`release.sh`, `release-notes.sh`) y copia del actualizador a DATA-LINK (`sync-updater.sh`).
- `.github/workflows/release.yml` — publica las Releases al fusionar en `main`.
- `plugins/bxc-agency-core/docs/` — guía para módulos (`MODULES.md`) y eventos (`HOOKS.md`).

## Actualizaciones desde GitHub
Los 12 plugins se actualizan desde las Releases de este repositorio con el actualizador nativo de WordPress (*Escritorio > Actualizaciones*, *Plugins*, «Ver detalles» y actualizaciones automáticas). El Core 1.4.0+ gestiona el Core y los módulos; DATA-LINK 1.1.0+ trae su propio actualizador porque el sitio cliente no tiene el Core.

**Publicar una versión:** subir el número en la cabecera `Version:` (y la constante `*_VERSION`), añadir la sección en `CHANGELOG.md` y fusionar en `main`. El workflow `.github/workflows/release.yml` publica una Release por cada plugin cuya versión aún no tenga etiqueta:
- etiqueta `{slug}-v{versión}` (p. ej. `bxc-agency-core-v1.4.0`);
- adjunto `{slug}-{versión}.zip` (el de `build.sh`);
- notas = sección del CHANGELOG + requisitos (`Requires at least`, `Requires PHP`, `Tested up to`).

También a mano, con `gh` autenticado: `tools/release.sh`. Borradores y prerreleases se ignoran.

**En cada sitio (wp-config.php), opcional:**
| Constante | Uso |
|---|---|
| `BXC_GITHUB_TOKEN` | **Necesario si el repositorio es privado.** Token fine-grained de solo lectura (*Contents: Read*) para este repositorio. |
| `BXC_UPDATER_AUTO` | `true` fuerza las actualizaciones automáticas de los plugins BXC; `false` las impide. Sin definir, decide cada plugin con su enlace «Activar actualizaciones automáticas». |
| `BXC_UPDATER_REPO` | Otro repositorio `propietario/nombre` (p. ej. un fork). La cabecera `Update URI` de los plugins debe apuntar al mismo. |

Funcionamiento: una consulta a la API de GitHub para todos los plugins, en caché 6 h (15 min si falla); «Buscar de nuevo» la renueva. Solo se gestionan plugins con `Update URI: https://github.com/jaimezegpi/bxc-agency-suit`. Sitios con versiones anteriores (Core ≤ 1.3.0, módulos sin esa cabecera, DATA-LINK 1.0.0) necesitan una última actualización manual por ZIP. Diagnóstico: fila «Actualizaciones» en *BXC Agency* del escritorio.

## Generar los ZIP
`./build.sh` → `dist/{slug}-{versión}.zip`. Instalar primero el Core y luego los módulos (Plugins → Añadir nuevo → Subir plugin).

## Pruebas
Funcionales, sobre un WordPress real con WP-CLI:
```
wp eval-file wp-content/plugins/bxc-agency-{modulo}/tests/integration.php
wp eval-file wp-content/plugins/bxc-agency-core/tests/cross-modules.php
wp eval-file wp-content/plugins/bxc-agency-core/tests/updater.php [carpeta-con-ZIP-de-versiones-nuevas]
```
Último resultado (instalación limpia y actualización): 1148/1148. Ver `docs/entregas/INFORME-PASO-4.md`.

## Licencia
GPL-2.0-or-later; REPORTS GPL-3.0-or-later (incluye php-svg-lib LGPL-3 dentro de dompdf).
