# BXC Agency Core 1.4.0

Plugin central de **BXC Agency Suite**. Provee los servicios compartidos que usan todas las aplicaciones (EMMS, QR, URL, QR-CARD, TIMEUP, DATA-VIEWER, ASSETS, TASKS, REPORTS, CAMPAIGNS).

## Requisitos
- WordPress 6.4+ · PHP 8.1+ (extensiones: sodium, gd o imagick, fileinfo, curl)
- MySQL 5.7+ / MariaDB 10.4+
- Enlaces permanentes activados (cualquier estructura distinta de "Simple").

## Instalación
1. Plugins → Añadir nuevo → Subir plugin → `bxc-agency-core-1.0.0.zip` → Activar.
2. Al activar se crea el rol **Developer**, las capacidades, las tablas propias y la ruta `/bxc-agency`.
3. Abrir `https://su-sitio/bxc-agency` (también desde el menú *BXC Agency* del escritorio).
4. Recomendado en producción: desactivar WP-Cron por visitas y ejecutar un cron real cada minuto:
   `* * * * * wp --path=/ruta/wordpress action-scheduler run --quiet`
   (o `wp cron event run --due-now`).

## Actualización
**Desde 1.4.0, desde GitHub:** el Core y los módulos aparecen en *Escritorio > Actualizaciones* y en *Plugins* cuando se publica una versión nueva en el repositorio (GitHub Releases). Se actualizan con «Actualizar ahora» o con las actualizaciones automáticas nativas («Activar actualizaciones automáticas» en cada plugin). Ver «Actualizaciones desde GitHub» en el README del repositorio (token para repositorio privado y constantes).

Manual:
Desde 1.1.0: subir `bxc-agency-core-1.2.0.zip` y aceptar *Reemplazar la versión actual*. Sin migraciones de datos. Requerido por TIMEUP y DATA-VIEWER.

Desde 1.0.0: subir `bxc-agency-core-1.1.0.zip` y aceptar *Reemplazar la versión actual*. Sin migraciones de datos. Actualizar el Core **antes** de instalar módulos de la Etapa 2 (requieren 1.1.0).

Subir la nueva versión sobre la existente (WordPress ofrece reemplazar). Las migraciones son versionadas (`bxc_core_db_version`), idempotentes y nunca destructivas; se ejecutan automáticamente en la primera carga.

## Desactivación y desinstalación
- **Desactivar** no elimina datos; solo detiene tareas programadas del Core.
- **Borrar** el plugin elimina datos *solo* si en *Configuración → Desinstalación* se marcó "Eliminar todos los datos". Ver `uninstall.php`.

## Qué incluye
| Servicio | ID de servicio | Descripción |
|---|---|---|
| Design System | — | `assets/css/design-system.css`: tokens CSS, modo claro/oscuro, componentes accesibles |
| Framework UI | — | `assets/js/bxc-core.js`: router, API, modales, toasts, listas paginadas, formularios, gráficos |
| Acceso | — | Rol `developer`, capacidad `bxc_access_suite` + capacidades por módulo, nonces, rate limiting |
| Client Manager | `clients` | CPT `bxc_client`, ficha central con recursos asociados |
| Relaciones | `relations` | Tabla `bxc_relations`, sin duplicados, trazables |
| URL & UTM Engine | `utm` | Construcción, validación y prueba de destino con protección SSRF |
| Media Manager | `media` | Archivos privados/públicos, optimización y miniaturas al guardar |
| Notificaciones | `notifications` | Internas + correo, niveles, agrupación, preferencias |
| Scheduler | `scheduler` | Action Scheduler (incluido), reintentos con backoff, limpieza diaria |
| Auditoría | `audit` | Tabla `bxc_audit`, exportación CSV, registro de errores `bxc_logs` |
| Registro de módulos | `modules` | Descubrimiento, contratos, versiones, errores de inicialización |
| Eventos | `events` | Bus de eventos entre módulos |
| Resúmenes | `summary` | Indicadores del dashboard cacheados |
| Registros | — | `RecordType` + `RecordsController`: base CRUD/REST de los módulos (historial, duplicado, enlaces públicos) |

Documentación para desarrollar módulos: [`docs/MODULES.md`](docs/MODULES.md) · Hooks y eventos: [`docs/HOOKS.md`](docs/HOOKS.md) · API REST: [`docs/REST.md`](docs/REST.md).

## Pruebas
`wp eval-file wp-content/plugins/bxc-agency-core/tests/integration.php` (requiere `tests/fixtures/bxc-test-module.php` como mu-plugin). Pruebas cruzadas entre módulos (se adaptan a los módulos activos): `tests/cross-modules.php`. Resultados en `docs/TEST-RESULTS.md`.

## Librerías de terceros
- **Action Scheduler 3.9.3** (WooCommerce) — GPL-3.0-or-later — `lib/action-scheduler/`. Al distribuirse junto con él, el paquete combinado se rige por GPL-3.0-or-later.

Sin otras dependencias externas (sin CDNs ni fuentes remotas).
