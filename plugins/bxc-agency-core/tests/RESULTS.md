# Resultado de pruebas — bxc-agency-core 1.3.0

- Fecha: 2026-11-29
- Entorno: WordPress 6.8.3 · PHP 8.3.6 · MariaDB 10.11.14
- Instalación limpia (WordPress nuevo, enlaces permanentes /%postname%/): 12 plugins desde ZIP (Etapa 2 1.0.0, Core 1.3.0, TIMEUP 1.0.1, DATA-VIEWER 1.0.1, DATA-LINK 1.0.0, REPORTS 1.0.0)
- Actualización desde ZIP sobre el sitio de la Etapa 3 con datos (Core 1.2.0 → 1.3.0, TIMEUP y DATA-VIEWER 1.0.0 → 1.0.1, REPORTS 1.0.0 nuevo; 73 registros conservados)

- Comando: `wp eval-file wp-content/plugins/bxc-agency-core/tests/integration.php`
- **Instalación limpia: 146 correctas, 0 fallidas** (2.ª ejecución, idempotencia: 146 correctas, 0 fallidas)
- **Actualización: 146 correctas, 0 fallidas**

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

## Pruebas cruzadas entre módulos (12 plugins activos)

- Comando: `wp eval-file wp-content/plugins/bxc-agency-core/tests/cross-modules.php`
- **Instalación limpia: 42 correctas, 0 fallidas** (2.ª ejecución, idempotencia: 42 correctas, 0 fallidas)
- **Actualización: 42 correctas, 0 fallidas**

```
Módulos activos: campaigns, assets, tasks, url, qr, qrcard, emms, timeup, dataviewer, reports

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
  ✓ Módulo timeup registrado con versión y núcleo compatible
  ✓ Módulo dataviewer registrado con versión y núcleo compatible
  ✓ Módulo reports registrado con versión y núcleo compatible
  ✓ QR-CARD declara dependencia de QR

4. Monitoreo y datos de clientes (paso 3)
  ✓ Monitor vinculado a cliente y campaña
  ✓ Sitio caído cuenta en el indicador global
  ✓ Incidente abierto
  ✓ Incidente → tarea en TASKS con cliente, campaña y origen
  ✓ Indicador "Sitios caídos" en el dashboard global
  ✓ Indicador "Formularios (30 d)" en el dashboard global
  ✓ DATA-VIEWER filtra el panel por cliente

5. Informes (paso 4)
  ✓ Informe de campaña creado con secciones de varios módulos
  ✓ Generación con datos de todos los módulos activos → PDF
  ✓ Evento global report.generated
  ✓ El panel de la campaña lista el informe
  ✓ Indicador "Informes (30 días)" en el dashboard global
  ✓ Al eliminar el informe se eliminan sus versiones

Resultado: 42 correctas, 0 fallidas
```
