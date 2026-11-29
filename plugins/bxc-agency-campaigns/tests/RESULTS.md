# Resultado de pruebas — bxc-agency-campaigns 1.0.0

- Fecha: 2026-11-29
- Entorno: WordPress 6.8.3 · PHP 8.3.6 · MariaDB 10.11.14 · instalación limpia
- Instalación: Core 1.0.0 desde ZIP → actualización a 1.1.0 desde ZIP → 7 módulos desde ZIP (`wp plugin install … --activate`)
- Ejecutado dos veces seguidas sobre la misma base (idempotencia): resultados idénticos.
- Comando: `wp eval-file wp-content/plugins/bxc-agency-campaigns/tests/integration.php`
- **Resultado: 50 correctas, 0 fallidas** (2.ª ejecución: 50 correctas, 0 fallidas)

```

1. Registro del módulo
  ✓ Módulo campaigns activo
  ✓ Capacidades concedidas a administrator y developer
  ✓ Servicio campaigns.service disponible

2. Crear y validar campañas
  ✓ Crear campaña → 201
  ✓ Identificador automático CMP-AAAA-NNNN
  ✓ Estado por defecto planificada
  ✓ Moneda normalizada
  ✓ UTM normalizada y utm_campaign derivada del nombre
  ✓ Asociada al cliente (relación)
  ✓ Fin antes de inicio rechazado
  ✓ Presupuesto negativo rechazado
  ✓ Responsable sin acceso rechazado
  ✓ Identificador duplicado rechazado
  ✓ Identificador manual saneado
  ✓ Nombre obligatorio

3. Editar, estados y notificaciones
  ✓ Asignar responsable y activar
  ✓ Responsable notificado
  ✓ Evento campaign.finished emitido una sola vez
  ✓ Código se conserva al editar
  ✓ Filtro por cliente
  ✓ Búsqueda por identificador
  ✓ Búsqueda por etiqueta

4. Asociación de recursos y dashboard
  ✓ Asociar registro de otro módulo → 201
  ✓ Asociación repetida no duplica
  ✓ Módulo inexistente rechazado
  ✓ Módulo con dependencia ausente rechazado
  ✓ Dashboard agrupa por módulo con conteo
  ✓ Registros hidratados por el resolver del módulo
  ✓ Clientes no aparecen como grupo
  ✓ Módulos no instalados omitidos
  ✓ Timeline con hitos, cambios y recursos
  ✓ Timeline ordenado descendente
  ✓ Dashboard incluye responsable y cliente
  ✓ Tareas: null sin módulo TASKS
  ✓ Cliente ve la campaña entre sus recursos
  ✓ Quitar asociación ajena → 404
  ✓ Quitar asociación
  ✓ Conteo actualizado tras quitar

5. Herencia UTM (servicio)
  ✓ UTM por defecto expuestas
  ✓ Servicio attach() idempotente
  ✓ Registro con campaign_id se vincula a la campaña (Core RecordType)
  ✓ campaign_id inexistente rechazado en otros módulos

6. Duplicar, permisos, dashboard global y eliminación
  ✓ Duplicado con nuevo identificador
  ✓ Historial disponible
  ✓ Indicador global "campañas activas" disponible
  ✓ Suscriptor → 403
  ✓ Developer puede listar
  ✓ Sin capacidad de eliminar → 403
  ✓ Eliminar campaña
  ✓ Relaciones de la campaña eliminada limpiadas

Resultado: 50 correctas, 0 fallidas
```
