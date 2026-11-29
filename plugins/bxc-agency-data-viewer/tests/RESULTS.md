# Resultado de pruebas — bxc-agency-data-viewer 1.0.1

- Fecha: 2026-11-29
- Entorno: WordPress 6.8.3 · PHP 8.3.6 · MariaDB 10.11.14
- Instalación limpia (WordPress nuevo, enlaces permanentes /%postname%/): 12 plugins desde ZIP (Etapa 2 1.0.0, Core 1.3.0, TIMEUP 1.0.1, DATA-VIEWER 1.0.1, DATA-LINK 1.0.0, REPORTS 1.0.0)
- Actualización desde ZIP sobre el sitio de la Etapa 3 con datos (Core 1.2.0 → 1.3.0, TIMEUP y DATA-VIEWER 1.0.0 → 1.0.1, REPORTS 1.0.0 nuevo; 73 registros conservados)

- Comando: `wp eval-file wp-content/plugins/bxc-agency-data-viewer/tests/integration.php`
- **Instalación limpia: 83 correctas, 0 fallidas** (2.ª ejecución, idempotencia: 83 correctas, 0 fallidas)
- **Actualización: 83 correctas, 0 fallidas**

```
1. Alta y validación
  ✓ HTTP sin cifrar rechazado por defecto (exige HTTPS)
  ✓ Red privada rechazada (SSRF) → 400
  ✓ Esquema no válido → 400
  ✓ Identificador no UUID → 400
  ✓ KEYPASS obligatoria al crear → 400
  ✓ KEYPASS con formato no válido → 400
  ✓ Conexión creada → 201
  ✓ Estado inicial: pendiente de sincronizar
  ✓ La misma instalación no se conecta dos veces → 409

2. Protección de la KEYPASS
  ✓ Guardada cifrada (libsodium)
  ✓ Nunca se devuelve por la API (detalle, listado, alta)
  ✓ Solo se muestra una pista (bxcdl_<kid>_••••)
  ✓ La auditoría registra el cambio sin el valor
  ✓ No aparece en el registro de errores
  ✓ Editar sin indicar KEYPASS conserva la guardada

3. Prueba de conexión
  ✓ Prueba con la credencial guardada → 200
  ✓ Devuelve versión de WordPress, DATA-LINK y API
  ✓ Prueba antes de guardar → 200
  ✓ Prueba al editar sin reescribir la KEYPASS (usa la guardada)
  ✓ Identificador incorrecto → rechazado por el sitio
  ✓ KEYPASS incorrecta → credenciales rechazadas
  ✓ Sitio inaccesible → error claro
  ✓ Sitio sin DATA-LINK → error claro

4. Sincronización
  ✓ Primera sincronización → 200
  ✓ Descarga todos los formularios y eventos del sitio
  ✓ Tráfico inicial (hasta 90 días)
  ✓ Estado conectado con fecha de sincronización
  ✓ Guarda la versión remota
  ✓ Segunda sincronización incremental: sin duplicados
  ✓ Tráfico: solo los últimos días se reemplazan (sin duplicar)
  ✓ Información adicional solo en los 10 más recientes y cifrada
  ✓ Clave única (sitio, id remoto): un reenvío no duplica
  ✓ Historial de sincronizaciones con estadísticas y duración
  ✓ Bloqueo: no se ejecutan dos sincronizaciones a la vez → 409
  ✓ Sincronización manual auditada

5. Integridad de las respuestas
  ✓ Respuesta con firma no válida → datos descartados
  ✓ Respuesta sin formato esperado → error
  ✓ Días fuera del rango solicitado o mal formados se ignoran

6. Errores, reintentos y avisos
  ✓ Sitio inaccesible: estado de error con mensaje
  ✓ Error transitorio: reintento programado con espera
  ✓ Sin aviso en el primer fallo de red
  ✓ Aviso al tercer fallo consecutivo
  ✓ Fallos registrados en el historial
  ✓ Credencial rechazada: aviso crítico inmediato
  ✓ Credencial rechazada: sin reintentos inútiles
  ✓ Ante un fallo se conservan los datos anteriores
  ✓ El panel general muestra la alerta
  ✓ Recuperación: vuelve a conectado y avisa del restablecimiento

7. Informes
  ✓ Informe individual → 200
  ✓ Totales de tráfico coinciden con la caché
  ✓ Período anterior del mismo largo
  ✓ Variación porcentual calculada
  ✓ Serie diaria completa (30 días, con ceros)
  ✓ Conversión = formularios / sesiones
  ✓ Formularios por campaña, referente y formulario
  ✓ Últimos 10 registros con información adicional (permiso de datos personales)
  ✓ Actividad: usuarios, inicios de sesión, cambios
  ✓ Fechas no válidas: se usa el período por defecto
  ✓ Panel general: indicadores consolidados
  ✓ Panel general: fila por sitio con mini serie de 14 días
  ✓ Resumen para el dashboard del núcleo

8. Permisos
  ✓ Sin permiso: el panel no es accesible → 403
  ✓ Sin permiso: el informe no es accesible → 403
  ✓ Solo lectura: ve el informe → 200
  ✓ Sin permiso de datos personales: información adicional oculta
  ✓ Solo lectura: no puede sincronizar → 403
  ✓ Solo lectura: no puede probar ni revocar → 403
  ✓ Solo lectura: no puede editar ni eliminar → 403
  ✓ Con permiso de datos personales: información adicional visible
  ✓ Rol desarrollador: acceso completo

9. Tarea de optimización (TASKS)
  ✓ Tarea creada → 201
  ✓ Con prioridad, sitio y período en la descripción
  ✓ Origen DATA-VIEWER (módulo y sitio) para trazabilidad

10. Revocación, desactivación y eliminación
  ✓ Revocar → credencial eliminada del visor
  ✓ Tras revocar se conservan los datos sincronizados
  ✓ Sin credencial no se sincroniza → 409
  ✓ La revocación queda auditada
  ✓ Instalación desactivada: no se sincroniza → 409
  ✓ Desactivada: no entra en la sincronización horaria
  ✓ Cambiar el identificador vacía la caché (otra instalación)
  ✓ Nueva sincronización completa tras el cambio
  ✓ Eliminar la conexión borra su caché local
  ✓ Limpieza programada de retención local

Resultado: 83 correctas, 0 fallidas
```
