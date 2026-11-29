# Informe — Actualizaciones automáticas desde GitHub

## Resultado
Los 12 plugins se actualizan desde las Releases de `jaimezegpi/bxc-agency-suit` con el actualizador nativo de WordPress: aviso en *Escritorio > Actualizaciones* y en *Plugins*, «Ver detalles» con las notas de la versión, «Actualizar ahora» y actualizaciones automáticas.

| Plugin | Versión |
|---|---|
| Core | 1.3.0 → **1.4.0** (actualizador para Core y módulos) |
| DATA-LINK | 1.0.0 → **1.1.0** (actualizador propio, sin Core) |
| Resto de módulos | +0.0.1 (solo cabecera `Update URI`) |

## Implementado
- `BXC\Core\Update\GitHubUpdater` (servicio `updater`). Copia en DATA-LINK (`BXC\DataLink\Updater`), generada con `tools/sync-updater.sh`; `build.sh` falla si difieren.
- Gestiona solo plugins con `Update URI: https://github.com/jaimezegpi/bxc-agency-suit`. Con Core y DATA-LINK activos, DATA-LINK se gestiona a sí mismo.
- Una consulta a la API de GitHub para todos los plugins; caché 6 h (15 min si falla); «Buscar de nuevo» la renueva.
- Convención: etiqueta `{slug}-v{versión}`, adjunto `{slug}-{versión}.zip`, notas = CHANGELOG + requisitos (`bxc-meta`). Se ignoran borradores, prerreleases y etiquetas ajenas.
- Repositorio privado: `BXC_GITHUB_TOKEN`. El token va solo a la API; la descarga sigue la URL firmada sin token.
- `BXC_UPDATER_AUTO` (forzar/impedir actualizaciones automáticas) y `BXC_UPDATER_REPO`.
- Paquete con otra carpeta raíz (p. ej. `-main`): se instala en la carpeta correcta.
- «Tested up to: 6.8» cubre 6.8.x (sin aviso de compatibilidad desconocida).
- Plugins sin versión publicada: WordPress igual muestra el interruptor de actualizaciones automáticas.
- Publicación: `.github/workflows/release.yml` (al fusionar en `main`) o `tools/release.sh`.
- Diagnóstico: fila «Actualizaciones» en *BXC Agency* (repositorio, token, último error).

## Pruebas
Entorno: WP 6.8.3, PHP 8.3.6, MariaDB 10.11; sitio cliente DATA-LINK aparte (sin Core). GitHub simulado (`pre_http_request`) con paquetes reales.

| Pasada | Suites (12 plugins + cruzadas) | Actualizador |
|---|---|---|
| Base: versiones anteriores con datos | 1148/1148 | — |
| Actualización por ZIP a esta versión | 1148/1148 | Core 86/86 · DATA-LINK sin Core 39/39 |
| Instalación limpia (dos veces) | 1148/1148 · 1148/1148 | 54/54 (sin paquetes) · 86/86 · 39/39 |

- **Sin pérdida de datos:** al pasar por ZIP de las versiones anteriores a esta, todas las tablas, entradas, metadatos y opciones `bxc` quedan iguales; solo crecen los registros (`bxc_logs`, `bxc_dl_activity`, que anotan la actualización) y cambian las opciones de versión. En la actualización desde GitHub (manual de 11 plugins y automática de DATA-LINK) se comprueba lo mismo: filas previas idénticas y plugins activos sin cambios.
- `tests/updater.php` cubre: lectura de releases, versión más alta (1.10.0 > 1.9.3), caché y errores, integración con `wp_update_plugins()`, «Ver detalles», plugins ajenos, token y descarga privada, `Plugin_Upgrader`, actualización automática en contexto de cron, carpeta del paquete y que no queden actualizaciones pendientes.

## Limitaciones
- Sitios con versiones anteriores necesitan una última actualización manual por ZIP (no tienen el actualizador).
- Se leen las 100 Releases más recientes del repositorio.
- WordPress solo consulta actualizaciones de terceros si su propia consulta a wordpress.org responde.
- El workflow no se ejecutó en GitHub desde aquí; `tools/release-notes.sh` y `build.sh` se probaron en local.
