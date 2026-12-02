# Resultado de pruebas — bxc-agency-data-viewer 2.0.0

- Fecha: 2026-12-01
- Entorno: WordPress 6.4.3 · PHP 8.3.6 · MariaDB 10.11.14 · entorno de pruebas aislado con dos sitios: A (Core 1.5.0 + todos los módulos) y B (STATS 2.2.0 sin Core, accesible por HTTP en 127.0.0.1:8082)
- Ejecutado dos veces seguidas sobre la misma base (idempotencia): resultados idénticos.

## Integración (sitio A conectado por HTTP al STATS del sitio B)
- Comando: `BXC_DV_STATS_PATH=/home/user/wp/b wp eval-file wp-content/plugins/bxc-agency-data-viewer/tests/integration.php`
- **Resultado: 83 correctas, 0 fallidas** (2.ª ejecución: 83 correctas, 0 fallidas)

```
1. Alta y validación
  ✓ URL sin esquema → error en «url»
  ✓ UID con formato antiguo (DATA-LINK) → error en «site_uid»
  ✓ Clave con formato no válido → error en «keypass»
  ✓ Sin clave → error en «keypass»
  ✓ HTTP rechazado sin el filtro de pruebas
  ✓ Conexión remota creada por REST
  ✓ URL normalizada y UID en minúsculas
  ✓ Estado inicial «Sin comprobar»
  ✓ Mismo UID dos veces → 409
  ✓ Origen local: URL de este sitio y UID «local», sin clave
  ✓ Segundo origen local → 409

2. Protección de la clave
  ✓ Clave cifrada en la base de datos
  ✓ Clave descifrable solo en el servidor
  ✓ La API nunca devuelve la clave
  ✓ Editar sin escribir la clave la conserva
  ✓ Auditoría sin el valor de la clave

3. Prueba de conexión
  ✓ Prueba correcta con firma verificada
  ✓ Datos del sitio: nombre, URL y versión de STATS
  ✓ Prueba con la clave guardada (sin reescribirla)
  ✓ Clave incorrecta → credenciales rechazadas
  ✓ UID incorrecto → credenciales rechazadas
  ✓ Host privado no autorizado → 400
  ✓ Prueba del origen local

4. Comprobación y resumen
  ✓ Comprobación correcta → Conectado
  ✓ Resumen de 30 días = datos del STATS remoto
  ✓ Minigráfico de 30 días
  ✓ Datos del sitio guardados (versión, zona horaria)
  ✓ Panel: sitio con su resumen en caché
  ✓ Panel: indica si hay STATS local

5. Interfaz de STATS sobre el sitio conectado (proxy de solo lectura)
  ✓ meta: 200 con datos del sitio
  ✓ meta: solo lectura (sin editar ni informes programables)
  ✓ meta: leads no compartidos → sin acceso a leads
  ✓ overview remoto = STATS del sitio
  ✓ timeseries: 7 puntos
  ✓ breakdown por canal
  ✓ breakdown por campaña UTM (verano)
  ✓ heatmap → 200
  ✓ realtime → 200
  ✓ events/items → 200
  ✓ funnels/items → 200
  ✓ schedules/items → 200
  ✓ explore → 200
  ✓ Exportación CSV del sitio (archivo)
  ✓ Informe HTML del sitio
  ✓ Operación no publicada (settings) → rechazada
  ✓ Operación no publicada (activity) → rechazada
  ✓ Operación no publicada (remote) → rechazada
  ✓ Operación no publicada (leads/1/delete) → rechazada
  ✓ Escritura no disponible: el proxy solo acepta GET

6. Leads (datos personales)
  ✓ Leads no compartidos por el sitio → 403
  ✓ Leads compartidos → 200 con el lead del sitio
  ✓ Consulta de leads auditada
  ✓ meta: leads compartidos → acceso a leads
  ✓ Sin permiso de datos personales → 403 en leads
  ✓ Sin permiso de datos personales: meta sin leads
  ✓ Solo lectura: ve las estadísticas
  ✓ Solo lectura: no puede probar, comprobar ni revocar → 403
  ✓ Solo lectura: no puede editar ni eliminar → 403
  ✓ Sin permiso: panel y estadísticas → 403

7. Caché
  ✓ Consulta repetida servida desde caché (1 llamada)
  ✓ Tiempo real nunca en caché
  ✓ Comprobación manual vacía la caché

8. Errores y avisos
  ✓ IP no autorizada en el sitio → error «forbidden»
  ✓ IP autorizada → vuelve a responder
  ✓ Clave rotada en el sitio → error de credenciales
  ✓ Aviso crítico al rechazar credenciales
  ✓ Clave nueva → conectado y error limpio
  ✓ Aviso de conexión restablecida
  ✓ Sitio sin respuesta: error y fallos contados
  ✓ Aviso al tercer fallo (sin repetir)
  ✓ Panel: alerta del sitio con error
  ✓ Proxy con sitio caído → 502 con mensaje

9. Origen local (STATS de este sitio)
  ✓ overview local = API de STATS
  ✓ meta local: solo lectura y leads según permisos
  ✓ Comprobación local → conectado

10. Informes (fuente DATA-VIEWER)
  ✓ Reports: tráfico del sitio conectado

11. Revocación, migración y eliminación
  ✓ Revocar: sin clave y «Sin credencial»
  ✓ Sin clave no se consulta el sitio
  ✓ Conexión sin clave puede archivarse; archivada no consulta
  ✓ Migración desde 1.x: conexión antigua sin credencial y con aviso
  ✓ Versión registrada tras migrar
  ✓ Tareas de sincronización retiradas
  ✓ Eliminación definitiva

Resultado: 83 correctas, 0 fallidas
```
