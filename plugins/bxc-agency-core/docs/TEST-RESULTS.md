# Resultado de pruebas — BXC Agency Core 1.5.0 (suite paso 6)

- Fecha: 2026-12-01 · WordPress 6.4.3 · PHP 8.3.6 · MariaDB 10.11.14. Dos sitios: A (Core + módulos) y B (STATS sin Core). Dos ejecuciones idénticas.
- Detalle de cada suite: `tests/RESULTS.md` de cada plugin.

| Suite | Resultado |
|---|---|
| core | 146 correctas, 0 fallidas |
| cross-modules | 40 correctas, 0 fallidas |
| emms 1.1.0 | 74 correctas, 0 fallidas |
| qr 1.1.0 | 86 correctas, 0 fallidas |
| qr-card 1.1.0 | 54 correctas, 0 fallidas |
| url 1.1.0 | 38 correctas, 0 fallidas |
| timeup 1.1.0 | 136 correctas, 0 fallidas |
| stats 2.2.0 (suite) | 130 correctas, 0 fallidas |
| stats 2.2.0 (independiente, sitio B) | 138 correctas, 0 fallidas |
| reports 1.1.0 | 154 correctas, 0 fallidas |
| data-viewer 2.0.0 (A → STATS de B por HTTP) | 83 correctas, 0 fallidas |

Total: 1079 correctas, 0 fallidas.

---

Histórico (1.1.0, con los módulos ya retirados):

## Core 1.1.0

- Fecha: 2026-11-29
- Entorno: WordPress 6.8.3 · PHP 8.3.6 · MariaDB 10.11.14 · instalación limpia
- Instalación: Core 1.0.0 desde ZIP → actualización a 1.1.0 desde ZIP → 7 módulos desde ZIP (`wp plugin install … --activate`)
- Ejecutado dos veces seguidas sobre la misma base (idempotencia): resultados idénticos.
- Comandos: `wp eval-file …/tests/integration.php` (con `tests/fixtures/bxc-test-module.php` como mu-plugin) y `wp eval-file …/tests/cross-modules.php`

| Suite | 1.ª ejecución | 2.ª ejecución |
|---|---|---|
| core | 146 correctas, 0 fallidas | 146 correctas, 0 fallidas |
| campaigns | 50 correctas, 0 fallidas | 50 correctas, 0 fallidas |
| assets | 75 correctas, 0 fallidas | 75 correctas, 0 fallidas |
| tasks | 90 correctas, 0 fallidas | 90 correctas, 0 fallidas |
| url | 40 correctas, 0 fallidas | 40 correctas, 0 fallidas |
| qr | 87 correctas, 0 fallidas | 87 correctas, 0 fallidas |
| qr-card | 55 correctas, 0 fallidas | 55 correctas, 0 fallidas |
| emms | 81 correctas, 0 fallidas | 81 correctas, 0 fallidas |
| cross | 26 correctas, 0 fallidas | 26 correctas, 0 fallidas |
| cross (sin ASSETS) | 27 correctas, 0 fallidas | — |

Total con todos los módulos: 650 correctas, 0 fallidas.

## Core (integration.php)
```

1. Instalación, rol y capacidades
  ✓ Core cargado
  ✓ Rol developer existe
  ✓ Developer tiene bxc_access_suite
  ✓ Administrator tiene bxc_access_suite
  ✓ Tabla wp_bxc_relations
  ✓ Tabla wp_bxc_audit
  ✓ Tabla wp_bxc_logs
  ✓ Tabla wp_bxc_notifications
  ✓ Tabla wp_bxc_media
  ✓ Reactivación idempotente (sin roles duplicados)
  ✓ Versión de esquema registrada

2. Registro de módulos
  ✓ Módulo válido registrado y activo
  ✓ Duplicado rechazado
  ✓ Módulo incompatible marcado
  ✓ Capacidad del módulo concedida a administrator
  ✓ Capacidad de módulo incompatible NO concedida
  ✓ Servicio del módulo accesible con prefijo
  ✓ Un módulo no puede sobrescribir servicios del Core
  ✓ Registro fuera del hook rechazado

3. Seguridad y acceso
  ✓ REST sin sesión → 401
  ✓ REST suscriptor → 403
  ✓ bxc_core_user_can() falso para suscriptor
  ✓ REST developer → 200
  ✓ Revocar acceso a developer
  ✓ Developer revocado → 403
  ✓ Developer re-autorizado → 200
  ✓ Admin no puede revocarse a sí mismo
  ✓ Cifrado de secretos ida y vuelta
  ✓ Descifrado de dato manipulado falla
  ✓ Redacción de secretos en logs
  ✓ Rate limiter bloquea tras el límite

4. Client Manager
  ✓ Crear cliente → 201
  ✓ Correos inválidos descartados
  ✓ URLs peligrosas descartadas
  ✓ Notas saneadas (sin HTML)
  ✓ Nombre comercial obligatorio
  ✓ Estado inválido rechazado
  ✓ Paginación desde servidor (10 por página, página 2)
  ✓ per_page excesivo rechazado o limitado
  ✓ Búsqueda por RUT (razón social/índice)
  ✓ Búsqueda por correo de contacto
  ✓ Filtro por estado
  ✓ Editar cliente
  ✓ Editar conserva campos no enviados
  ✓ Archivar cliente
  ✓ Archivados ocultos por defecto
  ✓ Developer puede editar clientes
  ✓ Lookup para selectores

5. Relaciones
  ✓ Relación creada
  ✓ Relación inversa no duplica
  ✓ Módulo no registrado rechazado
  ✓ Auto-relación rechazada
  ✓ Conteo por módulo (3 en testmod)
  ✓ Recursos del cliente paginados e hidratados por el resolver del módulo
  ✓ Relación trazable (usuario y fecha)
  ✓ Relación por REST → 201
  ✓ Relación por REST sin permisos → 403

6. URL & UTM Engine
  ✓ Construcción UTM con normalización
  ✓ Parámetros antes del fragmento
  ✓ Agrega https y advierte UTM faltantes
  ✓ Protocolo no permitido rechazado
  ✓ URL con credenciales inválida
  ✓ SSRF bloqueado: http://localhost/
  ✓ SSRF bloqueado: http://127.0.0.1/
  ✓ SSRF bloqueado: http://10.0.0.5/
  ✓ SSRF bloqueado: http://169.254.169.254/latest/meta-data
  ✓ SSRF bloqueado: http://192.168.1.1/
  ✓ SSRF bloqueado: http://[::1]/
  ✓ SSRF bloqueado: http://100.64.1.1/
  ✓ SSRF bloqueado: http://intranet.local/
  ✓ Puerto no permitido
  ✓ Sintaxis inválida → invalid
  ✓ Dominio inexistente → error (DNS)
  ✓ REST utm/build

7. Media Manager
  ✓ Imagen almacenada
  ✓ Imagen optimizada a ≤ 2560px
  ✓ Miniatura generada al guardar
  ✓ Archivo privado servido por ruta protegida
  ✓ Directorio privado con .htaccess deny
  ✓ Tipo no permitido rechazado (.php)
  ✓ Extensión de imagen con contenido falso rechazada
  ✓ Listado de archivos paginado
  ✓ Eliminar archivo

8. Notificaciones
  ✓ Notificación creada
  ✓ Repetición agrupada (1 fila, 2 ocurrencias)
  ✓ Contador de no leídas
  ✓ Indicador de alertas críticas en dashboard
  ✓ Usuario sin acceso no recibe notificaciones
  ✓ Marcar como leída
  ✓ Preferencias saneadas
  ✓ Módulo silenciado no notifica (no crítico)
  ✓ Módulo silenciado sí entrega críticos

9. Scheduler (Action Scheduler) y reintentos
  ✓ Action Scheduler disponible
  ✓ Tarea asíncrona ejecutada
  ✓ Fallo reprogramado como intento 2
  ✓ Error de tarea registrado en logs
  ✓ Limpieza diaria programada

10. Auditoría y retención
  ✓ Auditoría registra creación de clientes
  ✓ Auditoría registra cambios de acceso
  ✓ Developer ve auditoría (capacidad)
  ✓ Exportación CSV
  ✓ Limpieza elimina registros fuera de retención

11. Dashboard y configuración
  ✓ Tarjeta de aplicación con conteo y estado
  ✓ Indicador global alimentado por módulo
  ✓ Indicador de TASKS con módulo activo: disponible
  ✓ Indicadores disponibles solo si su módulo está activo
  ✓ Resumen cacheado (transient)
  ✓ Configuración restringida a bxc_manage_settings (developer sí)
  ✓ Configuración saneada

12. Eliminación de cliente y desactivación
  ✓ Eliminación exige confirmación explícita
  ✓ Eliminación definitiva
  ✓ Relaciones del cliente eliminadas
  ✓ Desactivación conserva datos

13. Core 1.1: dependencias, registros genéricos, enlaces públicos, media
  ✓ Dependencia satisfecha → activo
  ✓ Dependencia ausente → missing_dependency
  ✓ Capacidad de módulo sin dependencia NO concedida
  ✓ Registro creado → 201
  ✓ Saneado: int acotado, enum por defecto, url/email/color inválidos vacíos
  ✓ Etiquetas deduplicadas
  ✓ JSON conservado
  ✓ Estado por defecto y cliente presentado
  ✓ Relación con cliente sincronizada
  ✓ Obligatorio validado
  ✓ Cliente inexistente rechazado
  ✓ Estado inválido rechazado
  ✓ Actualización parcial conserva campos
  ✓ Quitar cliente elimina relación
  ✓ Búsqueda por campo indexado
  ✓ Filtro por estado
  ✓ Duplicar crea copia independiente
  ✓ Historial de cambios (creación + estado)
  ✓ Enlace público generado
  ✓ Token almacenado como hash (no en claro)
  ✓ Token resuelve el registro
  ✓ Token falso no resuelve
  ✓ Página pública sin sesión (HTTP 200, noindex)
  ✓ Token inválido → 404
  ✓ Revocar enlace invalida el token
  ✓ Enlace revocado → 404
  ✓ Registros: suscriptor → 403
  ✓ Eliminar registro
  ✓ Inexistente → 404
  ✓ Media 1.1: extensiones ampliadas (docx)
  ✓ SVG público no confiable forzado a privado
  ✓ SVG generado por el sistema puede ser público
  ✓ Filtro de extensiones no permite ejecutables

Resultado: 146 correctas, 0 fallidas
```

## Pruebas cruzadas (cross-modules.php), todos los módulos activos
```
Módulos activos: campaigns, assets, tasks, url, qr, qrcard, emms

1. Campaña como eje: herencia de UTM y agrupación
  ✓ Campaña creada
  ✓ URL hereda UTM de campaña
  ✓ QR hereda UTM de campaña (UTM propia prevalece)
  ✓ Emailing hereda UTM de campaña en URL general y botón
  ✓ Dashboard de campaña agrupa url
  ✓ Dashboard de campaña agrupa qr
  ✓ Dashboard de campaña agrupa emms
  ✓ QR ligado a URL se actualiza al cambiar la URL
  ✓ Al eliminar la URL, el QR conserva el destino como URL directa
  ✓ Tarea con origen en un emailing
  ✓ Dashboard de campaña cuenta la tarea

2. Recursos compartidos (ASSETS)
  ✓ Un recurso registra el uso de cada módulo
  ✓ Eliminar recurso en uso → 409 con detalle
  ✓ Eliminar los registros libera todos los usos
  ✓ Recurso sin uso se elimina → 200

3. Resumen global y menú
  ✓ Dashboard global → 200
  ✓ Indicadores coherentes con los módulos activos
  ✓ Cada módulo activo entrega la métrica de su indicador global
  ✓ Módulo campaigns registrado con versión y núcleo compatible
  ✓ Módulo assets registrado con versión y núcleo compatible
  ✓ Módulo tasks registrado con versión y núcleo compatible
  ✓ Módulo url registrado con versión y núcleo compatible
  ✓ Módulo qr registrado con versión y núcleo compatible
  ✓ Módulo qrcard registrado con versión y núcleo compatible
  ✓ Módulo emms registrado con versión y núcleo compatible
  ✓ QR-CARD declara dependencia de QR

Resultado: 26 correctas, 0 fallidas
```

## Pruebas cruzadas con ASSETS desactivado
```
Módulos activos: campaigns, tasks, url, qr, qrcard, emms

1. Campaña como eje: herencia de UTM y agrupación
  ✓ Campaña creada
  ✓ URL hereda UTM de campaña
  ✓ QR hereda UTM de campaña (UTM propia prevalece)
  ✓ Emailing hereda UTM de campaña en URL general y botón
  ✓ Dashboard de campaña agrupa url
  ✓ Dashboard de campaña agrupa qr
  ✓ Dashboard de campaña agrupa emms
  ✓ QR ligado a URL se actualiza al cambiar la URL
  ✓ Al eliminar la URL, el QR conserva el destino como URL directa
  ✓ Tarea con origen en un emailing
  ✓ Dashboard de campaña cuenta la tarea

2. Recursos compartidos (ASSETS)
  (ASSETS inactivo: comprobando alternativas sin biblioteca)
  ✓ Adjuntar recurso sin ASSETS → 400
  ✓ Adjunto sin ASSETS: se guarda en el Media Manager privado
  ✓ Archivo privado (carpeta bxc-agency con acceso denegado)
  ✓ Quitar adjunto elimina el archivo
  ✓ EMMS sin ASSETS usa la URL de imagen indicada
  ✓ QR sin ASSETS: logotipo de biblioteca → 400

3. Resumen global y menú
  ✓ Dashboard global → 200
  ✓ Indicadores coherentes con los módulos activos
  ✓ Cada módulo activo entrega la métrica de su indicador global
  ✓ Módulo campaigns registrado con versión y núcleo compatible
  ✓ Módulo tasks registrado con versión y núcleo compatible
  ✓ Módulo url registrado con versión y núcleo compatible
  ✓ Módulo qr registrado con versión y núcleo compatible
  ✓ Módulo qrcard registrado con versión y núcleo compatible
  ✓ Módulo emms registrado con versión y núcleo compatible
  ✓ QR-CARD declara dependencia de QR

Resultado: 27 correctas, 0 fallidas
```
