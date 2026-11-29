# Resultado de pruebas — bxc-agency-timeup 1.0.1

- Fecha: 2026-11-29
- Entorno: WordPress 6.8.3 · PHP 8.3.6 · MariaDB 10.11.14
- Instalación limpia (WordPress nuevo, enlaces permanentes /%postname%/): 12 plugins desde ZIP (Etapa 2 1.0.0, Core 1.3.0, TIMEUP 1.0.1, DATA-VIEWER 1.0.1, DATA-LINK 1.0.0, REPORTS 1.0.0)
- Actualización desde ZIP sobre el sitio de la Etapa 3 con datos (Core 1.2.0 → 1.3.0, TIMEUP y DATA-VIEWER 1.0.0 → 1.0.1, REPORTS 1.0.0 nuevo; 73 registros conservados)

- Comando: `wp eval-file wp-content/plugins/bxc-agency-timeup/tests/integration.php`
- **Instalación limpia: 137 correctas, 0 fallidas** (2.ª ejecución, idempotencia: 137 correctas, 0 fallidas)
- **Actualización: 137 correctas, 0 fallidas**

```
1. Validación y seguridad (SSRF)
  ✓ URL a red privada rechazada → 400
  ✓ URL a metadatos de nube rechazada → 400
  ✓ localhost no permitido sin lista explícita → 400
  ✓ Esquema no http(s) rechazado → 400
  ✓ URL con credenciales rechazada → 400
  ✓ Puerto no estándar no permitido → 400
  ✓ Dominio que no resuelve se acepta (puede estar caído) → 201
  ✓ Crear monitor válido → 201
  ✓ Frecuencia inválida → por defecto (15 min)
  ✓ "Errores de conexión" siempre activo; claves desconocidas descartadas
  ✓ Parámetros acotados (timeout ≤ 30, confirmación ≥ 1)
  ✓ Alertas saneadas (repetición válida, correos válidos, severidad válida)
  ✓ Estado inicial pendiente y próxima inspección inmediata
  ✓ Frecuencia mínima configurable por filtro

2. Motor de inspección
  ✓ Sitio correcto → operativo
  ✓ Ejecuta los 14 controles
  ✓ DNS resuelto y conexión establecida
  ✓ Tiempo de respuesta medido
  ✓ Sitio HTTP: SSL no aplica
  ✓ IP como destino: control de dominio no aplica
  ✓ Primera inspección registra línea base
  ✓ Cabeceras de seguridad ausentes → aviso con puntuación
  ✓ Cabeceras presentes → correcto
  ✓ Sin cambios respecto a la línea base
  ✓ HTTP 503 → caído
  ✓ Página de error no se compara ni altera la línea base
  ✓ HTTP 404 → responde pero código inesperado (caído)
  ✓ Código esperado configurable (404 aceptado)
  ✓ Respuesta lenta → con problemas
  ✓ Tiempo de espera agotado → caído
  ✓ Conexión rechazada → caído con mensaje claro
  ✓ Redirección seguida y registrada
  ✓ Destino final inesperado → fallo de redirección
  ✓ Bucle de redirecciones detectado
  ✓ Redirección hacia red interna bloqueada (SSRF)
  ✓ Texto requerido ausente → fallo de contenido
  ✓ Texto no deseado presente → fallo de contenido
  ✓ Cambio de contenido sobre el umbral → aviso con muestra
  ✓ Cambio de HTML detectado
  ✓ Eventos de cambio generados
  ✓ Marcas de tiempo (epoch) se ignoran automáticamente
  ✓ Contenido dinámico (hora) se detecta como cambio de HTML
  ✓ Patrón ignorado evita falsos cambios
  ✓ Patrones sospechosos: eval+base64, iframe oculto, minero
  ✓ Patrones sospechosos → con problemas
  ✓ Nuevos orígenes de scripts → cambio inesperado
  ✓ Redirección JS a dominio externo detectada
  ✓ Heurística: HTML limpio sin falsos positivos
  ✓ Proporción de cambio: idéntico 0 %, distinto 100 %
  ✓ Códigos esperados: rangos y listas

3. SSL y dominio
  ✓ Certificado autofirmado → fallo SSL
  ✓ Sitio sigue respondiendo → con problemas (no caído)
  ✓ Días restantes del certificado calculados
  ✓ Vencimiento próximo → aviso
  ✓ Datos del certificado (emisor, nombres, fechas)
  ✓ Umbral de aviso SSL configurable
  ✓ Coincidencia de nombres con comodín
  ✓ Dominio registrable
  ✓ Dominio (RDAP): vencimiento y registrador
  ✓ Dominio próximo a vencer → aviso
  ✓ Dominio vencido → fallo
  ✓ Dominio no registrado (RDAP 404) → fallo
  ✓ Dominio: sin NS ni RDAP verificables → sin datos, sin falso fallo
  ✓ RDAP: resultado en caché
  ✓ Dominio inexistente → caído (DNS)

4. Ejecución, almacenamiento y estado
  ✓ Ejecución manual → resultado y registro
  ✓ Estado, última y próxima inspección actualizados
  ✓ Resumen de la última inspección en el registro
  ✓ Inspección guardada con resultados por control
  ✓ Agregado diario actualizado
  ✓ Bloqueo: no ejecuta dos inspecciones simultáneas
  ✓ Disponibilidad calculada (≈ 90 %)
  ✓ Tiempo medio excluye inspecciones sin respuesta
  ✓ Serie: detalle por inspección en 24 h; diaria en 30 días
  ✓ Serie: caídas sin tiempo de respuesta (no distorsionan)
  ✓ Limpieza: detalle y eventos > 90 días eliminados
  ✓ Limpieza: agregado diario se conserva (histórico)

5. Incidentes y alertas
  ✓ Primer fallo: sin incidente (confirmación tras 2)
  ✓ Segundo fallo: incidente abierto
  ✓ Sin incidente duplicado por "código de respuesta"
  ✓ Notificación interna enviada
  ✓ Correo a destinatarios del monitor
  ✓ Evento monitor.down emitido
  ✓ Fallo persistente: sin alerta repetida
  ✓ Recordatorio tras el intervalo configurado
  ✓ Reconocer incidente → 200
  ✓ Reconocido: sin más recordatorios
  ✓ Recuperación: incidente resuelto automáticamente
  ✓ Aviso de recuperación enviado
  ✓ Evento monitor.recovered emitido
  ✓ Cambios de estado registrados (Operativo → Caído → Operativo)
  ✓ Degradación (lentitud) abre incidente de advertencia sin confirmación
  ✓ Recuperación sin aviso si está desactivado
  ✓ Control informativo sin alerta no abre incidente
  ✓ Cambio puntual (HTML) alerta una vez, sin incidente
  ✓ Cambios registrados como eventos con detalle
  ✓ Sin cambios nuevos: no se repite la alerta
  ✓ Reiniciar referencia → 200
  ✓ Duración legible

6. Programación
  ✓ Monitor en pausa: estado pausado y sin próxima inspección
  ✓ Despachador ejecuta solo los monitores vencidos
  ✓ Próxima inspección según frecuencia
  ✓ Segunda pasada inmediata: nada pendiente
  ✓ Modo programado: encola inspección asíncrona
  ✓ Ejecución programada de un monitor en pausa rechazada
  ✓ Ejecución manual de un monitor en pausa permitida (estado sigue en pausa)
  ✓ Reanudar: estado pendiente e inspección inmediata
  ✓ Tareas recurrentes registradas (despacho y limpieza)

7. API REST e informes
  ✓ Catálogo: 14 controles y frecuencias
  ✓ Panel: indicadores, monitores, actividad, próximas, evolución
  ✓ Panel: monitor con disponibilidad y barra de estados
  ✓ Probar configuración sin guardar
  ✓ Probar URL interna rechazada
  ✓ Inspeccionar ahora → 200 con resultado y monitor
  ✓ Informe: períodos, serie, diario, última, incidentes, cambios, errores
  ✓ Informe: diario cubre al menos 30 días
  ✓ Historial de errores paginado
  ✓ Detalle de una inspección
  ✓ Inspección inexistente → 404
  ✓ Eventos filtrados por tipo
  ✓ Incidentes filtrados con nombre del monitor
  ✓ Monitor inexistente → 404
  ✓ Crear tarea desde incidente (TASKS) → prioridad urgente y origen
  ✓ Segunda tarea para el mismo incidente → 409
  ✓ Cerrar incidente manualmente → 200
  ✓ Cerrar incidente ya resuelto → 409
  ✓ Indicadores para el Dashboard (sitios, caídos, alertas críticas)
  ✓ Listado filtrable por estado
  ✓ Auditoría de inspecciones manuales

8. Permisos
  ✓ Sin acceso: panel → 403
  ✓ Sin acceso: inspeccionar → 403
  ✓ Solo lectura: panel, informe e incidentes → 200
  ✓ Solo lectura: inspeccionar / probar → 403
  ✓ Solo lectura: editar / eliminar → 403
  ✓ Solo lectura: gestionar incidentes → 403

9. Eliminación
  ✓ Eliminar monitor → 200
  ✓ Elimina historial, incidentes, eventos y agregados

Resultado: 137 correctas, 0 fallidas
```
