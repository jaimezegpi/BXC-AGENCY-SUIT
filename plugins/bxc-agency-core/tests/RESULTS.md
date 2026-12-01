# Resultado de pruebas — bxc-agency-core 1.5.0

- Fecha: 2026-12-01
- Entorno: WordPress 6.4.3 · PHP 8.3.6 · MariaDB 10.11.14 · entorno de pruebas aislado con dos sitios: A (Core 1.5.0 + todos los módulos) y B (STATS 2.2.0 sin Core, accesible por HTTP en 127.0.0.1:8082)
- Ejecutado dos veces seguidas sobre la misma base (idempotencia): resultados idénticos.

## Core (integration.php)
- Comando: `wp eval-file wp-content/plugins/bxc-agency-core/tests/integration.php`
- **Resultado: 146 correctas, 0 fallidas** (2.ª ejecución: 146 correctas, 0 fallidas)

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
  ✓ Sin indicadores de módulos retirados (campañas, tareas, recursos)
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

## Pruebas cruzadas (cross-modules.php)
- Comando: `wp eval-file wp-content/plugins/bxc-agency-core/tests/cross-modules.php`
- **Resultado: 40 correctas, 0 fallidas** (2.ª ejecución: 40 correctas, 0 fallidas)

```
Módulos activos: url, qr, qrcard, emms, timeup, stats, dataviewer, reports

1. Módulos retirados en 1.5.0 (CAMPAIGNS, ASSETS, TASKS, DATA-LINK)
  ✓ Módulo campaigns no registrado
  ✓ Módulo assets no registrado
  ✓ Módulo tasks no registrado
  ✓ Módulo datalink no registrado
  ✓ Plugin retirado aún activo: no se carga y avisa (incompatible)
  ✓ Rutas REST de campañas y tareas inexistentes → 404
  ✓ URL: UTM propios en la URL final y sin campo de campaña
  ✓ Sin eventos campaign.*, task.* ni asset.*

2. Imágenes sin la biblioteca ASSETS
  ✓ EMMS usa la URL pública de la imagen (asset_id se ignora)
  ✓ QR: logo_asset_id retirado se descarta

3. Resumen global y menú
  ✓ Dashboard global → 200
  ✓ Indicadores coherentes con los módulos activos
  ✓ Cada módulo activo entrega la métrica de su indicador global
  ✓ Módulo url registrado con versión y núcleo compatible
  ✓ Módulo qr registrado con versión y núcleo compatible
  ✓ Módulo qrcard registrado con versión y núcleo compatible
  ✓ Módulo emms registrado con versión y núcleo compatible
  ✓ Módulo timeup registrado con versión y núcleo compatible
  ✓ Módulo stats registrado con versión y núcleo compatible
  ✓ Módulo dataviewer registrado con versión y núcleo compatible
  ✓ Módulo reports registrado con versión y núcleo compatible
  ✓ QR-CARD declara dependencia de QR

4. Monitoreo y datos de clientes (paso 3)
  ✓ Monitor vinculado a cliente (sin campaña)
  ✓ Sitio caído cuenta en el indicador global
  ✓ Incidente abierto
  ✓ Acción «tarea» del incidente retirada → 404
  ✓ Indicador "Sitios caídos" en el dashboard global
  ✓ Indicador "Sesiones de sitios conectados" en el dashboard global
  ✓ DATA-VIEWER filtra el panel por cliente
  ✓ DATA-VIEWER conecta el STATS local
  ✓ Vista de DATA-VIEWER = API de STATS (overview)
  ✓ Metadatos en solo lectura (sin edición ni envíos)
  ✓ Comprobación guarda el resumen de 30 días
  ✓ Panel del cliente con 1 sitio conectado
  ✓ Fuente de REPORTS «dataviewer.traffic» sobre STATS

5. Informes (paso 4)
  ✓ Informe «Campañas UTM» creado con secciones de varios módulos
  ✓ Generación con datos de todos los módulos activos → PDF
  ✓ Evento global report.generated
  ✓ Indicador "Informes (30 días)" en el dashboard global
  ✓ Al eliminar el informe se eliminan sus versiones

Resultado: 40 correctas, 0 fallidas
```

Comprobación manual adicional: con CAMPAIGNS, ASSETS y TASKS 1.0.0 todavía activos, el Core 1.5.0 no los carga, muestra el aviso de retiro en el escritorio y la suite funciona (dashboard, EMMS, QR, URL, REPORTS sin errores).
