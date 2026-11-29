# BXC Agency TIMEUP 1.0.2

Monitoreo de disponibilidad, rendimiento, seguridad y cambios de los sitios web de los clientes. Módulo de **BXC Agency Suite**; requiere BXC Agency Core.

## Requisitos
- BXC Agency Core **1.2.0** o superior activo.
- WordPress 6.4+ · PHP 8.1+ (cURL)

## Instalación
1. Actualizar **BXC Agency Core a 1.2.0** (subir `bxc-agency-core-1.2.0.zip` → *Reemplazar la versión actual*).
2. Plugins → Añadir nuevo → Subir plugin → `bxc-agency-timeup-1.0.0.zip` → Activar.
3. Abrir `/bxc-agency/timeup`. Las capacidades (`bxc_timeup_view`, `bxc_timeup_edit`, `bxc_timeup_delete`) se conceden a los roles Administrador y Developer; el acceso a la suite se controla en *Configuración → Acceso de usuarios*.

## Actualización
Desde GitHub con BXC Agency Core 1.4.0 o superior (*Escritorio > Actualizaciones*, admite actualizaciones automáticas). Manual: subir el ZIP nuevo y aceptar *Reemplazar la versión actual*. Los datos se conservan; versión instalada en `bxc_timeup_version`, esquema en `bxc_timeup_db_version` (migraciones automáticas con `dbDelta`).

## Desinstalación
Desactivar no borra datos. Al **borrar** el plugin, los datos solo se eliminan si `bxc_timeup_delete_data` vale `1` (`wp option update bxc_timeup_delete_data 1`).

## Funciones
- Monitores (CPT `bxc_monitor`) con cliente, campaña, etiquetas, frecuencia (5 min a diaria) y estado (activo, pausado, archivado).
- 14 comprobaciones activables por monitor, cada una con alerta y severidad propias: disponibilidad HTTP/HTTPS, código de respuesta, tiempo de respuesta, certificado SSL (validez y emisor), vencimiento SSL, redirecciones (cantidad, bucles, cambio de dominio), DNS, vencimiento del dominio (RDAP), cambios de contenido (texto visible), cambios de HTML, patrones sospechosos (scripts inyectados, spam, defacement), cabeceras de seguridad, errores de conexión y cambios inesperados.
- Estados resultantes: operativo, degradado, caído, pausado y pendiente; confirmación tras N fallos para evitar falsas alarmas.
- Incidentes con apertura, repetición agrupada, reconocimiento, cierre automático al recuperarse, cierre manual y creación de tarea en TASKS (cliente, campaña y origen).
- Avisos por el centro de notificaciones del Core y por correo a destinatarios propios; repetición configurable; un incidente HTTP no duplica el de código de respuesta.
- Panel de mando oscuro (KPIs, mosaico de estados, barras de 30 días, evolución diaria, incidentes, últimas inspecciones), detalle por sitio (estadísticas por período, gráfico de respuesta, historial, cambios, tarjeta SSL), editor con "Probar ahora" y bandeja de incidentes.
- Seguridad: todas las peticiones salen por `SafeHttp` del Core (solo IPs públicas, IP fijada, redirecciones validadas, puertos 80/443/8080/8443, límite de tamaño). Un certificado inválido se reintenta sin verificación solo para diagnosticar: el sitio queda **degradado** y el fallo SSL se informa.
- Planificador: despacho cada minuto (Action Scheduler) con bloqueo por monitor; retención de detalle 90 días y agregados diarios 400 días.
- Indicador global "Sitios caídos" en el dashboard del Core.

## API REST (`bxc/v1`)
Rutas estándar `/timeup/items` (listar, crear, ver, editar, eliminar, duplicar, historial): ver `docs/REST.md` del Core.

| Método | Ruta | Capacidad |
|---|---|---|
| GET | `/timeup/overview` · `/timeup/meta` | view |
| POST | `/timeup/preview` (prueba sin guardar) | edit |
| POST | `/timeup/items/{id}/run` | edit |
| GET | `/timeup/items/{id}/report` · `/checks` · `/events` | view |
| DELETE | `/timeup/items/{id}/baseline` (reiniciar referencia de contenido) | edit |
| GET | `/timeup/checks/{id}` · `/timeup/incidents` | view |
| POST | `/timeup/incidents/{id}/resolve` · `/ack` · `/task` | edit |

## Pruebas
`wp eval-file wp-content/plugins/bxc-agency-timeup/tests/integration.php` (usuario `admin`). Requiere un sitio objetivo de pruebas en `127.0.0.1:8090` (`php -S 127.0.0.1:8090 tests/fixtures/target-router.php`, estado en `BXC_TARGET_STATE`) y un servidor TLS autofirmado en `localhost:8443`. Resultado de esta versión: `tests/RESULTS.md`.

## Limitaciones conocidas
- El monitoreo se ejecuta desde el servidor de WordPress: si WP-Cron/Action Scheduler no corre (sitio sin visitas y sin cron real), las inspecciones se atrasan. Recomendado: cron del sistema cada minuto (`wp cron event run --due-now`).
- Un único punto de observación: no distingue caída regional de caída global.
- Vencimiento de dominio vía RDAP (rdap.org y servidores de cada registro); algunos ccTLD no publican RDAP y la comprobación queda omitida.
- Contenido, HTML y patrones son heurísticos: páginas con contenido dinámico pueden generar cambios; se puede reiniciar la referencia.
- Frecuencia mínima por defecto 5 min (filtro `bxc_timeup_min_frequency`).
