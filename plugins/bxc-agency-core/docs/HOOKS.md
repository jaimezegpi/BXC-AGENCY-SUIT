# Hooks y eventos del Core

## Acciones
| Hook | Argumentos | Cuándo |
|---|---|---|
| `bxc_core_loaded` | `Plugin $core` | Core inicializado (plugins_loaded, prioridad 5) |
| `bxc_core_register_modules` | `ModuleRegistry $r` | Único momento válido para registrar módulos (plugins_loaded, 20) |
| `bxc_core_module_registered` | `Module $m` | Tras registrar cada módulo |
| `bxc_core_modules_ready` | `ModuleRegistry $r` | Registro cerrado |
| `bxc_core_rest_init` | `string $namespace` | Registrar rutas REST de módulos |
| `bxc_core_daily_cleanup` | — | Limpieza diaria (retención) |
| `bxc_event` | `string $event, array $payload` | Cualquier evento del bus |
| `bxc_event_{evento}` | `array $payload` | Evento concreto; puntos → guiones bajos (`client.created` → `bxc_event_client_created`) |

## Filtros
| Filtro | Uso |
|---|---|
| `bxc_core_icons` | Añadir iconos SVG (no sobrescribe existentes; saneado con kses) |
| `bxc_core_indicators` | Añadir indicadores al dashboard: `clave => [ etiqueta, id_modulo ]`; el valor sale de `summary()['metrics'][clave]` |
| `bxc_core_public_route` | Atender rutas públicas bajo `/bxc-agency/…`. Devolver no-null tras enviar la respuesta. Preferir la clave `public` del registro (1.1.0) |
| `bxc_core_media_allowed_ext` | Ampliar o restringir extensiones aceptadas por el Media Manager (las ejecutables se excluyen siempre) |
| `bxc_records_query_{modulo}` | `( array $filtros, WP_REST_Request $r )`: filtros extra del listado (`meta`, etc.) |
| `bxc_qr_allow_local_upload` · `bxc_qrcard_allow_local_upload` · `bxc_tasks_allow_local_upload` | Permitir archivos locales (no subidos por HTTP) en pruebas/CLI |

## Eventos de registros (1.1.0)
Cada `RecordType` emite `{prefijo}.created`, `{prefijo}.updated` (con `fields` modificados; archivar = cambio de `status`) y `{prefijo}.deleted`. Hook WordPress: `bxc_event_{prefijo}_{acción}`. Prefijos: `campaign`, `asset`, `url`, `qr`, `qrcard`, `emms`. TASKS emite `task.created`, `task.updated`, `task.completed`, `task.deleted`, `task.commented`.
Integraciones activas: `url.updated` → QR vinculados se regeneran y avisan al autor; `url.deleted` → QR vinculados pasan a URL directa; `client.deleted` → registros desvinculados.

## Eventos documentados
`client.created`, `client.updated`, `client.archived`, `client.deleted`, `relation.created`, `relation.deleted`, `media.created`, `media.deleted`, `notification.created`, `campaign.created`, `campaign.finished`, `emailing.created`, `qr.created`, `url.created`, `qrcard.created`, `monitor.down`, `monitor.recovered`, `report.created`, `report.generated`, `task.created`, `task.completed`, `asset.created`.

STATS (2.0.0) emite `stats.conversion` (`key, name, value, channel, utm_source, utm_campaign, path`), `stats.lead.created` (`id, form, source, channel, utm_campaign`; sin datos personales), `stats.lead.updated`, `stats.report.sent` / `stats.report.failed` (`id, delivery_id, status, recipients, trigger`) y `stats.anomaly` (`day, sessions, baseline, delta`). Acción `bxc_stats_track( $clave, $opciones )` para registrar eventos desde PHP. Desde 2.1.0 STATS funciona también sin el Core y emite entonces los mismos hooks `bxc_event_*` / `bxc_event` (mismo nombre y datos).

Los eventos de módulos se emiten cuando esos módulos existan; los del Core (`client.*`, `relation.*`, `media.*`, `notification.created`) ya se emiten.
