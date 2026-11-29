# Resultado de pruebas — bxc-agency-reports 1.0.0

- Fecha: 2026-11-29
- Entorno: WordPress 6.8.3 · PHP 8.3.6 · MariaDB 10.11.14
- Instalación limpia (WordPress nuevo, enlaces permanentes /%postname%/): 12 plugins desde ZIP (Etapa 2 1.0.0, Core 1.3.0, TIMEUP 1.0.1, DATA-VIEWER 1.0.1, DATA-LINK 1.0.0, REPORTS 1.0.0)
- Actualización desde ZIP sobre el sitio de la Etapa 3 con datos (Core 1.2.0 → 1.3.0, TIMEUP y DATA-VIEWER 1.0.0 → 1.0.1, REPORTS 1.0.0 nuevo; 73 registros conservados)

- Comando: `wp eval-file wp-content/plugins/bxc-agency-reports/tests/integration.php`
- **Instalación limpia: 160 correctas, 0 fallidas** (2.ª ejecución, idempotencia: 160 correctas, 0 fallidas)
- **Actualización: 160 correctas, 0 fallidas**
- Incluye volumen: informe anual (3 sitios × 365 días) en 0,26 s, 7 páginas.

```
1. Instalación y registro
  ✓ Módulo registrado y activo
  ✓ Tabla de versiones creada
  ✓ Versión de esquema registrada
  ✓ Versión del módulo registrada
  ✓ Administrador con los 4 permisos
  ✓ Requiere Core ≥ 1.3.0
  ✓ Motor PDF disponible (dompdf incluido)
  ✓ Dompdf con espacio de nombres propio (sin conflicto con otros plugins)
  ✓ Catálogo con 12 fuentes de los 7 módulos
  ✓ Fuentes sin funciones expuestas al catálogo
  ✓ Metadatos REST: tipos, diseños, períodos y fuentes

2. Datos de prueba
  ✓ Cliente creado
  ✓ Campaña con fechas, presupuesto y UTM
  ✓ URL, QR y emailing en la campaña
  ✓ Tareas: una terminada a tiempo y una vencida
  ✓ Monitor con 30 días de historial e incidente crítico
  ✓ Sitio conectado con 60 días de tráfico y 9 formularios
  ✓ Logotipo del cliente y foto grande en Recursos

3. Períodos
  ✓ Últimos 30 días: 30 días hasta hoy
  ✓ Período anterior de igual duración, contiguo
  ✓ Mes anterior (febrero, 28 días)
  ✓ Trimestre anterior
  ✓ Fecha imposible en personalizado se descarta (vuelve a 30 días)
  ✓ Máximo 730 días
  ✓ Fechas de la campaña
  ✓ Etiqueta en español
  ✓ «Fechas de la campaña» sin campaña → 400

4. Alta, estructura y validación
  ✓ Informe creado → 201
  ✓ Secciones por defecto del tipo
  ✓ Estado inicial: borrador; período por defecto 30 días con comparación
  ✓ Ruta y nombre de cliente en la respuesta
  ✓ Los 11 tipos tienen estructura válida
  ✓ Diseño desconocido → se usa el diseño por defecto
  ✓ Título obligatorio → 400
  ✓ Secciones inválidas descartadas (tipo, fuente)
  ✓ Visualización no válida → «all»; indicadores saneados
  ✓ Texto libre: sin script, sin eventos, sin javascript:
  ✓ Máximo 40 secciones
  ✓ Marca: colores solo #rrggbb; textos sin HTML
  ✓ Edición de estructura
  ✓ Listado filtrado por tipo
  ✓ Filtro por otro tipo lo excluye

5. Fuentes de datos con datos reales
  ✓ Tráfico: datos reales con fecha de actualización
  ✓ Sesiones = suma exacta (30 × 12 = 360)
  ✓ Variación vs. anterior (+20 %)
  ✓ Visitantes marcados como estimación
  ✓ Páginas por sesión (900/360 = 2,5)
  ✓ Serie diaria completa (30 puntos + período anterior)
  ✓ Formularios: 9 envíos; conversión 9/360 = 2,5 %
  ✓ Formularios con campaña UTM: 3
  ✓ Nunca incluye datos personales
  ✓ Fuentes: campañas y referentes
  ✓ Disponibilidad ponderada exacta ((2880-10)/2880 = 99,65 %)
  ✓ Tiempo medio exacto (200 ms)
  ✓ Caída estimada: 10 × 15 min = 150 min (marcada estimación)
  ✓ Detalle por monitor
  ✓ Incidentes: 1 crítico resuelto en 30 min
  ✓ Tareas: 1 completada en el período, 1 vencida
  ✓ Cumplimiento de plazos 50 %
  ✓ Campaña: duración 20 días y presupuesto
  ✓ Campaña: recursos asociados por módulo (≥ 4)
  ✓ Emailing enviado en el período: 1
  ✓ Aperturas y clics: «No disponible» con motivo (nunca inventados)
  ✓ Sesiones atribuidas por UTM de la campaña (25, excluye otras)
  ✓ QR: escaneos no disponibles; datos parciales
  ✓ URL: inventario y clics no disponibles
  ✓ Fuente desconocida → no disponible
  ✓ Fuente que exige campaña sin campaña → no disponible con motivo
  ✓ Cliente sin sitios → no disponible
  ✓ Sin inspecciones en el período → no disponible (no 0 %)
  ✓ Usuario sin permiso del módulo de origen → no disponible
  ✓ Error en una fuente queda aislado y registrado
  ✓ Fuentes de terceros mal formadas se ignoran

6. Generación (inmediata)
  ✓ Generación inmediata → 201 y versión 1 lista
  ✓ PDF con páginas y tamaño
  ✓ Tiempo de generación razonable (< 10 s)
  ✓ Archivo PDF válido
  ✓ Archivos guardados como privados
  ✓ HTML sin scripts ni manejadores de eventos
  ✓ Título y subtítulo guardados sin etiquetas
  ✓ Renderizador escapa todo texto de datos
  ✓ Texto libre conserva formato permitido
  ✓ Valores de fuentes escapados (nombre de URL e incidente)
  ✓ Marca de datos: «No disponible» y leyenda
  ✓ Fecha de actualización de los datos visible
  ✓ Logotipo del cliente (ASSETS) incrustado
  ✓ Imagen grande reducida e incrustada (≤ 1600 px)
  ✓ Gráficos SVG incrustados
  ✓ Índice y marca «Confidencial»
  ✓ Instantánea de datos congelada (sin imágenes embebidas)
  ✓ Instantánea: período de la campaña y cliente heredado
  ✓ Fecha de datos registrada en la versión
  ✓ Informe pasa a «Generado»
  ✓ Evento report.generated emitido
  ✓ Auditoría de la generación
  ✓ Notificación al usuario que generó
  ✓ Nueva generación → versión 2 (las anteriores se conservan)
  ✓ Registro informa última versión y conteo
  ✓ Generación en curso → 409 (no duplica)
  ✓ Versión atascada > 30 min pasa a error y libera

7. Generación en segundo plano
  ✓ Modo segundo plano → 202 en cola
  ✓ Listado de versiones muestra la pendiente
  ✓ Tarea programada genera la versión
  ✓ Modo automático: volumen alto → segundo plano
  ✓ En segundo plano se aplican los permisos de quien lo pidió
  ✓ Tras la tarea se restaura el usuario actual
  ✓ Peso estimado crece con secciones y duración

8. Descargas y permisos
  ✓ Descarga PDF: tipo y adjunto
  ✓ Versión web en línea con CSP estricta
  ✓ Descarga auditada
  ✓ Detalle de versión con instantánea
  ✓ Versión inexistente → 404
  ✓ Solo lectura: ve y descarga
  ✓ Solo lectura: no genera ni previsualiza
  ✓ Solo lectura: no elimina versiones ni crea plantillas
  ✓ Solo lectura: no publica enlace
  ✓ Editor sin permiso de publicación → 403 al publicar
  ✓ Editor puede previsualizar
  ✓ Sin acceso a la suite → 403 en todo
  ✓ Anónimo → 401

9. Vista previa
  ✓ Vista previa sin guardar (HTML) con datos actuales
  ✓ Vista previa escapa el título
  ✓ Vista previa no crea versiones
  ✓ Vista previa de un informe con cambios sin guardar
  ✓ Vista previa de informe inexistente → 404

10. Enlace público
  ✓ Enlace público creado (publicación)
  ✓ Muestra la última versión generada
  ✓ Variante /pdf entrega el PDF
  ✓ Token inválido o variante desconocida → no se sirve
  ✓ Enlace revocado deja de funcionar
  ✓ Informe archivado no se sirve públicamente
  ✓ Informe archivado no se genera → 409

11. Versiones y retención
  ✓ Retención: solo las últimas 3 versiones
  ✓ Numeración continua tras la retención
  ✓ Archivos de versiones borradas eliminados (sin huérfanos)
  ✓ Eliminar una versión
  ✓ Versión eliminada: sus archivos ya no existen

12. Plantillas
  ✓ Plantilla personalizada creada
  ✓ Plantilla sin nombre → 400
  ✓ Plantilla editada
  ✓ Guardar informe como plantilla (estructura y marca, sin cliente)
  ✓ Catálogo con diseños, tipos y plantillas propias
  ✓ Eliminar plantilla
  ✓ Diseño «custom» usa colores de marca

13. Integraciones con otros módulos
  ✓ Relación informe ↔ cliente
  ✓ Panel de campaña: grupo «Informes» con el informe
  ✓ Informes generados recientes por campaña
  ✓ Tarea de seguimiento en TASKS con origen el informe
  ✓ Tarea: origen resuelto (título y ruta del informe)
  ✓ Indicador global «Informes (30 días)» del Core
  ✓ Resumen del módulo cuenta versiones de 30 días
  ✓ Duplicar informe (sin versiones)

14. Rendimiento y volumen
  ✓ Informe anual con 9 secciones de datos → segundo plano automático
  ✓ Generación anual (3 sitios × 365 días) correcta
  ✓ Tiempo < 20 s
  ✓ Memoria pico < 256 MB
    · 0.25 s · 7 páginas · 49 KB
  ✓ Gráfico anual con 365 puntos
  ✓ Tabla limitada (15 páginas más vistas)

15. Eliminación
  ✓ Eliminar informe
  ✓ Sus versiones y archivos se eliminan

Resultado: 160 correctas, 0 fallidas
```
