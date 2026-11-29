# API REST `bxc/v1`

Autenticación por cookie de WordPress + cabecera `X-WP-Nonce` (nonce `wp_rest`). Todas las rutas exigen `bxc_access_suite` y la capacidad indicada; límite por usuario configurable (429 al excederlo). Listados: `page`, `per_page` (máx. configurable ≤ 200), `search`, `orderby`, `order`; respuesta `{ items, total, page, per_page, total_pages }`.

| Método | Ruta | Capacidad |
|---|---|---|
| GET | `/dashboard` | acceso |
| GET | `/modules` | acceso |
| GET | `/me` · PUT `/me/preferences` | acceso |
| GET | `/team` | acceso |
| GET/PUT | `/settings` | `bxc_manage_settings` |
| GET | `/access/users` · PUT `/access/users/{id}` | `bxc_manage_settings` |
| GET | `/logs` | `bxc_view_audit` |
| GET | `/clients` (`status`, `include_archived`) | acceso |
| POST | `/clients` | `bxc_manage_clients` |
| GET | `/clients/lookup` | acceso |
| GET/PUT | `/clients/{id}` | acceso / `bxc_manage_clients` |
| POST | `/clients/{id}/archive` | `bxc_manage_clients` |
| DELETE | `/clients/{id}?confirm=ELIMINAR` | `bxc_delete_clients` |
| GET | `/clients/{id}/resources` (`module`) | acceso |
| GET/POST | `/relations` · DELETE `/relations/{id}` | acceso + permiso sobre ambos módulos |
| GET | `/utm/presets` · POST `/utm/build` `/utm/validate` `/utm/check` | `bxc_use_url_tools` (check: 20/min) |
| POST | `/utm/compose` (url, utm, custom, campaign_id, inherit) | acceso |
| GET | `/notifications` (`unread`, `level`, `module`) · cabecera `X-BXC-Unread` | acceso |
| POST | `/notifications/{id}/read` · `/notifications/read-all` | acceso |
| GET/PUT | `/notifications/preferences` | acceso |
| GET | `/audit` · `/audit/export` | `bxc_view_audit` |
| GET | `/media` · `/media/{id}` · DELETE `/media/{id}` | acceso / `bxc_manage_media` |

Archivos privados: `GET /bxc-agency/file/{id}/{original|thumb|download}` (sesión + acceso al módulo propietario).

## Rutas estándar de módulos (`RecordsController`, 1.1.0)
Para cada `{base}` (`campaigns`, `assets`, `url`, `qr`, `qrcard`, `emms`):

| Método | Ruta | Capacidad |
|---|---|---|
| GET | `/{base}/items` (`status`, `client_id`, `campaign_id`, `tags`, filtros propios) | `bxc_{mod}_view` |
| POST | `/{base}/items` | `bxc_{mod}_edit` |
| GET · PUT · DELETE | `/{base}/items/{id}` | view · edit · delete |
| POST | `/{base}/items/{id}/duplicate` | edit |
| POST · DELETE | `/{base}/items/{id}/public` (genera / revoca token) | edit |
| GET | `/{base}/items/{id}/history` | view |

Rutas propias de cada módulo: ver el README de su plugin. Respuestas binarias (`RestApi::raw`): cabecera `X-BXC-Raw: 1`, `nosniff`, `Content-Security-Policy: sandbox`.

Vistas públicas: `GET /bxc-agency/p/{modulo}/{token}[/{variante}]` sin sesión, `noindex`, 404 si el token se revoca o el registro se archiva.
