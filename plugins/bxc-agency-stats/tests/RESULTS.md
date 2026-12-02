# Resultado de pruebas — bxc-agency-stats 2.2.0

- Fecha: 2026-12-01
- Entorno: WordPress 6.4.3 · PHP 8.3.6 · MariaDB 10.11.14 · entorno de pruebas aislado con dos sitios: A (Core 1.5.0 + todos los módulos) y B (STATS 2.2.0 sin Core, accesible por HTTP en 127.0.0.1:8082)
- Ejecutado dos veces seguidas sobre la misma base (idempotencia): resultados idénticos.

## Modo suite (sitio A, con Core 1.5.0)
- Comando: `wp eval-file wp-content/plugins/bxc-agency-stats/tests/integration.php`
- **Resultado: 130 correctas, 0 fallidas** (2.ª ejecución: 130 correctas, 0 fallidas)

```
1. Clasificación
  ✓ Bot detectado
  ✓ Navegador real no es bot
  ✓ Dispositivo móvil
  ✓ Canal orgánico por referente
  ✓ Canal pagado por gclid
  ✓ Canal email por utm_medium
  ✓ Canal social pagado
  ✓ Ruta sin parámetros

2. Recolección y validación
  ✓ Bot descartado
  ✓ Host ajeno descartado
  ✓ Sesión inválida descartada
  ✓ IP excluida
  ✓ IP excluida por CIDR
  ✓ Página vista registrada
  ✓ Misma página vista (pv) deduplicada
  ✓ Segunda página en la sesión
  ✓ Sesión con 2 páginas y atribución de la entrada
  ✓ Sin IP ni UA guardados
  ✓ Interacción registrada
  ✓ Interacción no retrocede
  ✓ Evento automático aceptado
  ✓ Propiedades sensibles descartadas
  ✓ Evento no declarado ignorado

3. Eventos configurables (REST)
  ✓ Evento creado
  ✓ Clave normalizada
  ✓ Clave reservada rechazada
  ✓ Clave duplicada rechazada
  ✓ Selector obligatorio
  ✓ Regex inválida rechazada
  ✓ Hook de alta frecuencia rechazado
  ✓ Hook «bxc_*» bloqueado
  ✓ Configuración JS sin eventos de servidor
  ✓ Conversión registrada
  ✓ Una vez por sesión (servidor)
  ✓ Sesión con conversión y valor
  ✓ Evento de servidor atribuido por huella
  ✓ Hit de servidor en la sesión del visitante
  ✓ Bus de eventos: stats.conversion emitido

4. Leads
  ✓ Lead guardado
  ✓ Datos personales cifrados en la base
  ✓ Atribución del lead (campaña de la sesión)
  ✓ Lead descifrado con mapeo de campos
  ✓ Campo sensible nunca guardado
  ✓ Búsqueda por correo exacto (hash)
  ✓ Sin permiso no se listan leads
  ✓ Leads por REST con permiso
  ✓ Cambio de estado

5. Consultas e informes
  ✓ Sesiones de hoy = 2
  ✓ Páginas vistas = 3
  ✓ Conversiones (cotizar + registro + lead) = 3
  ✓ Tasa de rebote 50 %
  ✓ Leads en el resumen
  ✓ Desglose por canal
  ✓ Segmento por dispositivo
  ✓ Segmento por página vista
  ✓ Segmento por evento
  ✓ Páginas con título
  ✓ Serie con 7 días rellenados
  ✓ Explorador de registros
  ✓ Informe con todas las secciones disponibles
  ✓ HTML del informe escapado
  ✓ CSV con BOM y secciones
  ✓ CSV protegido contra fórmulas
  ✓ XLSX válido (zip)
  ✓ Fuentes registradas para REPORTS
  ✓ Fuente REPORTS devuelve KPIs reales

6. Embudos
  ✓ Embudo creado
  ✓ Embudo de 1 paso rechazado
  ✓ Embudo: 1 → 1 → 1 (100 %)

7. Consolidación y retención
  ✓ Consolidado hasta ayer
  ✓ Agregado total coherente
  ✓ Consolidación idempotente
  ✓ Modo agregado para períodos antiguos
  ✓ Agregados = detalle
  ✓ Desglose desde agregados

8. Envíos programados
  ✓ Envío creado
  ✓ Destinatarios saneados (inválidos fuera)
  ✓ Sin destinatarios rechazado
  ✓ Próxima ejecución: lunes 08:00 futuro
  ✓ Mensual: día 5 a las 09:00
  ✓ Envío correcto
  ✓ Un correo por destinatario
  ✓ Correo HTML con adjuntos
  ✓ Adjuntos temporales eliminados
  ✓ Entrega registrada
  ✓ Despachador encola y reprograma
  ✓ Correo de prueba inválido rechazado (no envía a los destinatarios)

9. Migración desde 1.x
  ✓ Importación iniciada
  ✓ Importación completa
  ✓ Sesión importada (2 páginas + 1 conversión, canal social)
  ✓ Lead importado y cifrado

10. Permisos REST
  ✓ Suscriptor sin acceso al resumen
  ✓ Suscriptor sin acceso a ajustes
  ✓ Resumen REST
  ✓ Desglose REST paginado
  ✓ Exportación CSV REST
  ✓ Ajustes saneados

11. Modo de funcionamiento (suite, con BXC Agency Core)
  ✓ Modo registrado coincide con el detectado
  ✓ meta.core refleja el modo
  ✓ Sin Core no se ofrecen PDF ni REPORTS
  ✓ URL del panel
  ✓ Cifrado propio: ida y vuelta
  ✓ Cifrado compatible con el Core (en ambos sentidos)
  ✓ Respuesta binaria con cabeceras
  ✓ RecordStore: campo obligatorio
  ✓ RecordStore: crea y sanea
  ✓ RecordStore: archivados fuera del listado
  ✓ RecordStore: estado no válido
  ✓ RecordStore: elimina

11b. Conexión remota con DATA-VIEWER (2.2.0)
  ✓ Estado inicial: sin clave ni conexión
  ✓ Clave generada con formato bxcst_<kid>_<secreto> y conexión activa
  ✓ El secreto se guarda cifrado
  ✓ El estado nunca devuelve el secreto
  ✓ ping firmado (respuesta con firma válida)
  ✓ overview remoto: mismos datos que la API local
  ✓ breakdown remoto
  ✓ Lista de eventos configurados remota
  ✓ Exportación remota (binario en base64 con tipo y nombre)
  ✓ Operación fuera de la lista blanca (ajustes) → 404
  ✓ Leads no compartidos → 403
  ✓ Leads compartidos → lista
  ✓ Firma incorrecta → 401
  ✓ Marca de tiempo fuera de ventana → 401
  ✓ UID de sitio incorrecto → 401
  ✓ Nonce reutilizado (replay) → 401
  ✓ IP no autorizada → 403
  ✓ Clave rotada: la anterior deja de funcionar
  ✓ Revocar desactiva la conexión

12. Limpieza
  ✓ Detalle sin consolidar se conserva
  ✓ Detalle antiguo eliminado tras consolidar

Resultado: 130 correctas, 0 fallidas
```

## Modo independiente (sitio B, sin Core)
- Comando: `wp eval-file wp-content/plugins/bxc-agency-stats/tests/integration.php`
- **Resultado: 138 correctas, 0 fallidas** (2.ª ejecución: 138 correctas, 0 fallidas)

```
1. Clasificación
  ✓ Bot detectado
  ✓ Navegador real no es bot
  ✓ Dispositivo móvil
  ✓ Canal orgánico por referente
  ✓ Canal pagado por gclid
  ✓ Canal email por utm_medium
  ✓ Canal social pagado
  ✓ Ruta sin parámetros

2. Recolección y validación
  ✓ Bot descartado
  ✓ Host ajeno descartado
  ✓ Sesión inválida descartada
  ✓ IP excluida
  ✓ IP excluida por CIDR
  ✓ Página vista registrada
  ✓ Misma página vista (pv) deduplicada
  ✓ Segunda página en la sesión
  ✓ Sesión con 2 páginas y atribución de la entrada
  ✓ Sin IP ni UA guardados
  ✓ Interacción registrada
  ✓ Interacción no retrocede
  ✓ Evento automático aceptado
  ✓ Propiedades sensibles descartadas
  ✓ Evento no declarado ignorado

3. Eventos configurables (REST)
  ✓ Evento creado
  ✓ Clave normalizada
  ✓ Clave reservada rechazada
  ✓ Clave duplicada rechazada
  ✓ Selector obligatorio
  ✓ Regex inválida rechazada
  ✓ Hook de alta frecuencia rechazado
  ✓ Hook «bxc_*» bloqueado
  ✓ Configuración JS sin eventos de servidor
  ✓ Conversión registrada
  ✓ Una vez por sesión (servidor)
  ✓ Sesión con conversión y valor
  ✓ Evento de servidor atribuido por huella
  ✓ Hit de servidor en la sesión del visitante
  ✓ Bus de eventos: stats.conversion emitido

4. Leads
  ✓ Lead guardado
  ✓ Datos personales cifrados en la base
  ✓ Atribución del lead (campaña de la sesión)
  ✓ Lead descifrado con mapeo de campos
  ✓ Campo sensible nunca guardado
  ✓ Búsqueda por correo exacto (hash)
  ✓ Sin permiso no se listan leads
  ✓ Leads por REST con permiso
  ✓ Cambio de estado

5. Consultas e informes
  ✓ Sesiones de hoy = 2
  ✓ Páginas vistas = 3
  ✓ Conversiones (cotizar + registro + lead) = 3
  ✓ Tasa de rebote 50 %
  ✓ Leads en el resumen
  ✓ Desglose por canal
  ✓ Segmento por dispositivo
  ✓ Segmento por página vista
  ✓ Segmento por evento
  ✓ Páginas con título
  ✓ Serie con 7 días rellenados
  ✓ Explorador de registros
  ✓ Informe con todas las secciones disponibles
  ✓ HTML del informe escapado
  ✓ CSV con BOM y secciones
  ✓ CSV protegido contra fórmulas
  ✓ XLSX válido (zip)

6. Embudos
  ✓ Embudo creado
  ✓ Embudo de 1 paso rechazado
  ✓ Embudo: 1 → 1 → 1 (100 %)

7. Consolidación y retención
  ✓ Consolidado hasta ayer
  ✓ Agregado total coherente
  ✓ Consolidación idempotente
  ✓ Modo agregado para períodos antiguos
  ✓ Agregados = detalle
  ✓ Desglose desde agregados

8. Envíos programados
  ✓ Envío creado
  ✓ Destinatarios saneados (inválidos fuera)
  ✓ Sin destinatarios rechazado
  ✓ Próxima ejecución: lunes 08:00 futuro
  ✓ Mensual: día 5 a las 09:00
  ✓ Envío correcto
  ✓ Un correo por destinatario
  ✓ Correo HTML con adjuntos
  ✓ Adjuntos temporales eliminados
  ✓ Entrega registrada
  ✓ Despachador encola y reprograma
  ✓ Correo de prueba inválido rechazado (no envía a los destinatarios)

9. Migración desde 1.x
  ✓ Importación iniciada
  ✓ Importación completa
  ✓ Sesión importada (2 páginas + 1 conversión, canal social)
  ✓ Lead importado y cifrado

10. Permisos REST
  ✓ Suscriptor sin acceso al resumen
  ✓ Suscriptor sin acceso a ajustes
  ✓ Resumen REST
  ✓ Desglose REST paginado
  ✓ Exportación CSV REST
  ✓ Ajustes saneados

11. Modo de funcionamiento (independiente, sin Core)
  ✓ Modo registrado coincide con el detectado
  ✓ meta.core refleja el modo
  ✓ Sin Core no se ofrecen PDF ni REPORTS
  ✓ URL del panel
  ✓ Cifrado propio: ida y vuelta
  ✓ Respuesta binaria con cabeceras
  ✓ RecordStore: campo obligatorio
  ✓ RecordStore: crea y sanea
  ✓ RecordStore: archivados fuera del listado
  ✓ RecordStore: estado no válido
  ✓ RecordStore: elimina
  ✓ Capacidades concedidas a administradores
  ✓ Eventos: mismos hooks bxc_event_* sin el Core
  ✓ Registro de actividad
  ✓ Ruta REST de actividad
  ✓ Rutas que espera el panel (avisos, preferencias)
  ✓ Tareas recurrentes en WP-Cron
  ✓ Panel dentro del escritorio (admin.php?page=bxc-stats)
  ✓ Sin reglas de reescritura propias
  ✓ Estilos del panel aislados en #bxc-stats-root
  ✓ Sin estilos globales sobre body/html
  ✓ Suscriptor sin acceso a la actividad

11b. Conexión remota con DATA-VIEWER (2.2.0)
  ✓ Estado inicial: sin clave ni conexión
  ✓ Clave generada con formato bxcst_<kid>_<secreto> y conexión activa
  ✓ El secreto se guarda cifrado
  ✓ El estado nunca devuelve el secreto
  ✓ ping firmado (respuesta con firma válida)
  ✓ overview remoto: mismos datos que la API local
  ✓ breakdown remoto
  ✓ Lista de eventos configurados remota
  ✓ Exportación remota (binario en base64 con tipo y nombre)
  ✓ Operación fuera de la lista blanca (ajustes) → 404
  ✓ Leads no compartidos → 403
  ✓ Leads compartidos → lista
  ✓ Firma incorrecta → 401
  ✓ Marca de tiempo fuera de ventana → 401
  ✓ UID de sitio incorrecto → 401
  ✓ Nonce reutilizado (replay) → 401
  ✓ IP no autorizada → 403
  ✓ Clave rotada: la anterior deja de funcionar
  ✓ Revocar desactiva la conexión

12. Limpieza
  ✓ Detalle sin consolidar se conserva
  ✓ Detalle antiguo eliminado tras consolidar

Resultado: 138 correctas, 0 fallidas
```

## PHP 7.4
- `php tests/php74-compat.php bxc-agency-stats.php uninstall.php src/*.php src/Lib/*.php tests/integration.php` → COMPATIBLE con la sintaxis de PHP 7.4 (37 archivos)
- Ejecución en PHP 7.4.33 real: pendiente (el entorno tiene PHP 8.3).
