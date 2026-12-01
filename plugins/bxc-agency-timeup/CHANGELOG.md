# Changelog

## 1.1.0 — 2026-12-01
Retiro de CAMPAIGNS y TASKS (suite paso 6). Requiere Core 1.5.0.
- Monitores sin campaña.
- Retirada la acción «Crear tarea» de los incidentes (`POST /timeup/incidents/{id}/task` responde 404). Los incidentes conservan su `task_id` histórico en la base, sin uso.

## 1.0.1 — 2026-11-29
Corrección (Etapa 4). Sin cambios de esquema.
- Panel de mando: el nombre del cliente de cada monitor no se mostraba (se leía un campo inexistente del cliente). Ahora usa el nombre comercial.
- La opción de versión instalada (`bxc_timeup_version`) se actualiza también al actualizar el plugin (antes solo al activarlo).

## 1.0.0 — 2026-11-29
Primera versión (Etapa 3).
- Monitores (CPT `bxc_monitor`) con cliente, campaña, etiquetas, frecuencia (5 min a diaria) y estado (activo, pausado, archivado).
- 14 comprobaciones activables por monitor, cada una con alerta y severidad propias: disponibilidad HTTP/HTTPS, código de respuesta, tiempo de respuesta, certificado SSL (validez y emisor), vencimiento SSL, redirecciones (cantidad, bucles, cambio de dominio), DNS, vencimiento del dominio (RDAP), cambios de contenido (texto visible), cambios de HTML, patrones sospechosos (scripts inyectados, spam, defacement), cabeceras de seguridad, errores de conexión y cambios inesperados.
- Estados resultantes: operativo, degradado, caído, pausado y pendiente; confirmación tras N fallos para evitar falsas alarmas.
- Incidentes con apertura, repetición agrupada, reconocimiento, cierre automático al recuperarse, cierre manual y creación de tarea en TASKS (cliente, campaña y origen).
- Avisos por el centro de notificaciones del Core y por correo a destinatarios propios; repetición configurable; un incidente HTTP no duplica el de código de respuesta.
- Panel de mando oscuro (KPIs, mosaico de estados, barras de 30 días, evolución diaria, incidentes, últimas inspecciones), detalle por sitio (estadísticas por período, gráfico de respuesta, historial, cambios, tarjeta SSL), editor con "Probar ahora" y bandeja de incidentes.
- Seguridad: todas las peticiones salen por `SafeHttp` del Core (solo IPs públicas, IP fijada, redirecciones validadas, puertos 80/443/8080/8443, límite de tamaño). Un certificado inválido se reintenta sin verificación solo para diagnosticar: el sitio queda **degradado** y el fallo SSL se informa.
- Planificador: despacho cada minuto (Action Scheduler) con bloqueo por monitor; retención de detalle 90 días y agregados diarios 400 días.
- Indicador global "Sitios caídos" en el dashboard del Core.
