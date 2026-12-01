# Resultado de pruebas — bxc-agency-reports 1.1.0

- Fecha: 2026-12-01
- Entorno: WordPress 6.4.3 · PHP 8.3.6 · MariaDB 10.11.14 · entorno de pruebas aislado con dos sitios: A (Core 1.5.0 + todos los módulos) y B (STATS 2.2.0 sin Core, accesible por HTTP en 127.0.0.1:8082)
- Ejecutado dos veces seguidas sobre la misma base (idempotencia): resultados idénticos.

## Integración (sitio A)
- Comando: `wp eval-file wp-content/plugins/bxc-agency-reports/tests/integration.php`
- **Resultado: 154 correctas, 0 fallidas** (2.ª ejecución: 154 correctas, 0 fallidas)

```
1. Instalación y registro
  ✓ Módulo registrado y activo
  ✓ Tabla de versiones creada
  ✓ Versión de esquema registrada
  ✓ Versión del módulo registrada
  ✓ Administrador con los 4 permisos
  ✓ Requiere Core ≥ 1.5.0
  ✓ Motor PDF disponible (dompdf incluido)
  ✓ Dompdf con espacio de nombres propio (sin conflicto con otros plugins)
  ✓ Catálogo: 13 fuentes (EMMS, QR, URL, TIMEUP, DATA-VIEWER, STATS)
  ✓ Sin fuentes de módulos retirados (campañas, tareas, actividad de DATA-LINK)
  ✓ Fuentes sin funciones expuestas al catálogo
  ✓ Metadatos REST: tipos, diseños, períodos y fuentes

2. Datos de prueba
  ✓ Cliente creado
  ✓ URL, QR y emailing del cliente
  ✓ Monitor con 30 días de historial e incidente crítico
  ✓ Sitio conectado a STATS (respuestas simuladas)
  ✓ Logotipo y foto grande subidos a REPORTS
  ✓ Subida de imagen por REST (reports/image) → media_id

3. Períodos
  ✓ Últimos 30 días: 30 días hasta hoy
  ✓ Período anterior de igual duración, contiguo
  ✓ Mes anterior (febrero, 28 días)
  ✓ Trimestre anterior
  ✓ Fecha imposible en personalizado se descarta (vuelve a 30 días)
  ✓ Máximo 730 días
  ✓ Preajuste «campaña» retirado → últimos 30 días
  ✓ Etiqueta en español

4. Alta, estructura y validación
  ✓ Informe creado → 201
  ✓ Secciones por defecto del tipo
  ✓ Estado inicial: borrador; período por defecto 30 días con comparación
  ✓ Ruta y nombre de cliente en la respuesta
  ✓ Los 10 tipos tienen estructura válida (sin «actividad»)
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
  ✓ Serie diaria completa (30 puntos, sesiones y visitantes)
  ✓ Tabla por sitio
  ✓ Conversiones: 9 (+50 %); tasa 9/360 = 2,5 %
  ✓ Leads compartidos: 4 (solo el conteo)
  ✓ Canales y campañas UTM (25 + 7 = 32 sesiones)
  ✓ Un sitio sin respuesta → datos parciales con nota
  ✓ Disponibilidad ponderada exacta ((2880-10)/2880 = 99,65 %)
  ✓ Tiempo medio exacto (200 ms)
  ✓ Caída estimada: 10 × 15 min = 150 min (marcada estimación)
  ✓ Detalle por monitor
  ✓ Incidentes: 1 crítico resuelto en 30 min
  ✓ Emailing enviado en el período: 1
  ✓ Aperturas y clics: «No disponible» con motivo (nunca inventados)
  ✓ QR: escaneos no disponibles; datos parciales
  ✓ URL: inventario y clics no disponibles
  ✓ URL: sesiones atribuidas por fuente y campaña UTM en los sitios (google/verano = 11)
  ✓ Fuente desconocida → no disponible
  ✓ Fuente de CAMPAIGNS (retirado) → desconocida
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
  ✓ Logotipo subido incrustado
  ✓ Imagen grande reducida e incrustada (≤ 1600 px)
  ✓ Gráficos SVG incrustados
  ✓ Índice y marca «Confidencial»
  ✓ Instantánea de datos congelada (sin imágenes embebidas)
  ✓ Instantánea: período y cliente
  ✓ Fecha de datos registrada en la versión
  ✓ Informe pasa a «Generado»
  ✓ Evento report.generated emitido (sin campaña)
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
  ✓ Informes generados recientes por cliente
  ✓ Acción «tarea de seguimiento» retirada → 404
  ✓ Indicador global «Informes (30 días)» del Core
  ✓ Resumen del módulo cuenta versiones de 30 días
  ✓ Duplicar informe (sin versiones)

14. Rendimiento y volumen
  ✓ Informe anual con muchas secciones de datos → segundo plano automático
  ✓ Generación anual (3 sitios × 365 días) correcta
  ✓ Tiempo < 20 s
  ✓ Memoria pico < 256 MB
    · 0.29 s · 7 páginas · 48 KB
  ✓ Gráfico anual con 365 puntos
  ✓ Tabla con los 3 sitios

15. Eliminación
  ✓ Eliminar informe
  ✓ Sus versiones y archivos se eliminan

Resultado: 154 correctas, 0 fallidas
```
