# BXC Agency Suite — Entrega paso 4

Fecha: 2026-11-29

## Paquetes

| ZIP | Versión | Requiere | Cambio |
|---|---|---|---|
| `bxc-agency-reports-1.0.0.zip` | 1.0.0 (nuevo) | Core 1.3.0 | Módulo de informes |
| `bxc-agency-core-1.3.0.zip` | 1.3.0 (actualiza 1.2.0) | — | Permiso `publish` para enlaces públicos, evento `report.generated`, aviso de enlaces permanentes |
| `bxc-agency-timeup-1.0.1.zip` | 1.0.1 (actualiza 1.0.0) | Core 1.2.0 | Nombre de cliente correcto en vistas; versión registrada al actualizar |
| `bxc-agency-data-viewer-1.0.1.zip` | 1.0.1 (actualiza 1.0.0) | Core 1.2.0 | Igual que TIMEUP |

Sin cambios: módulos del paso 2 (1.0.0) y DATA-LINK 1.0.0. Código fuente en `src/`. Cada plugin incluye `README.md`, `CHANGELOG.md`, `readme.txt`, `tests/` y `tests/RESULTS.md`. Capturas en `capturas-paso-4/` y PDF de muestra en `muestras-paso-4/`.

## Instalación / actualización
1. Requisito: **enlaces permanentes activados** (cualquier estructura distinta de «Simple»). Core 1.3.0 muestra un aviso si faltan.
2. Subir `bxc-agency-core-1.3.0.zip` y elegir *Reemplazar la versión actual*. No hay migraciones de datos.
3. Subir TIMEUP 1.0.1 y DATA-VIEWER 1.0.1 de la misma forma. No cambia el esquema.
4. Instalar y activar REPORTS. La activación crea la tabla `bxc_report_versions` (versión de esquema en `bxc_reports_db_version`).
5. Los administradores reciben los permisos al activar. Los permisos de otros roles se asignan en *Configuración → Permisos*: `bxc_reports_view`, `edit`, `delete` y `publish`.
6. Se recomienda un cron real del sistema, porque la generación en segundo plano usa Action Scheduler o WP-Cron.

## REPORTS 1.0.0
- **Tipos de informe (11):**
  - ejecutivo consolidado
  - campaña
  - email
  - QR
  - tráfico
  - conversiones
  - formularios
  - monitoreo
  - disponibilidad
  - actividad
  - personalizado

  Cada tipo trae secciones iniciales.
- **Diseños (5):** ejecutiva, técnica, marketing, monitoreo y personalizada. Cada uno define colores, densidad y tipo de portada. Las plantillas propias guardan la estructura y la marca.
- **Secciones:**
  - Tipos: resumen ejecutivo automático, datos de módulo (indicadores, gráfico SVG o tabla), texto libre filtrado, imagen de Recursos, conclusiones y salto de página.
  - Máximo 40 secciones.
  - Incluye portada, índice, encabezado y pie con numeración, y una marca de confidencial.
- **Fuentes de datos:**
  - CAMPAIGNS, TASKS, EMMS, QR y URL.
  - TIMEUP: disponibilidad e incidentes.
  - DATA-VIEWER: tráfico, fuentes, formularios y actividad.
  - Cada valor indica si es real, estimado (≈) o no disponible. Nunca se inventan datos.
  - Comparación con el período anterior.
  - Los módulos externos pueden añadir fuentes con el filtro `bxc_reports_sources`.
- **Generación:**
  - Produce un PDF (dompdf incluido) y una versión web.
  - Cada versión guarda sus datos congelados.
  - Los informes grandes se generan en segundo plano, con un reintento y una notificación al terminar.
  - Se conservan las últimas 20 versiones.
  - Una versión que queda en curso más de 30 minutos se marca como error.
- **Vista previa en vivo** en el editor, en un iframe aislado.
- **Enlace para el cliente:** muestra la última versión generada, en web o PDF. Tiene token revocable, CSP estricta y `noindex`.
- **Integraciones:**
  - En CAMPAIGNS: acción «Crear informe» y un grupo «Informes» en el panel de la campaña.
  - En TASKS: tarea de seguimiento cuyo origen es el informe.
  - Logotipo tomado de ASSETS.
  - Indicador «Informes (30 días)» en el dashboard global.
  - Evento `report.generated`, notificaciones y auditoría (generado y descargado).
- **Seguridad:**
  - La generación usa los permisos de quien la pide, también en segundo plano. Sin permiso sobre un módulo, su sección sale como «No disponible».
  - Escape total del contenido; el texto libre pasa por `wp_kses`.
  - dompdf trabaja sin acceso remoto y sin PHP embebido.
  - Los archivos se guardan en almacenamiento privado.
  - Límites de frecuencia para generar y previsualizar.

## Pruebas
- **Entorno:** WP 6.8.3, PHP 8.3.6 y MariaDB 10.11.
- **Pasada de actualización:** sitio del paso 3 con datos, actualizado desde ZIP. Se conservaron los 73 registros.
- **Pasada de instalación limpia:** WordPress nuevo con los 12 plugins instalados desde ZIP. Se ejecutó dos veces seguidas con resultados idénticos.

| Suite | Limpia | Actualización |
|---|---|---|
| **REPORTS** | **160/160** | **160/160** |
| Core | 146/146 | 146/146 |
| CAMPAIGNS · ASSETS · TASKS · URL | 50 · 75 · 90 · 40 (todas OK) | ídem |
| QR · QR-CARD · EMMS | 87 · 55 · 81 (todas OK) | ídem |
| TIMEUP · DATA-VIEWER · DATA-LINK | 137 · 83 · 102 (todas OK) | ídem |
| **Cruzadas (12 plugins)** | **42/42** | **42/42** |
| **Total** | **1148/1148** | **1148/1148** |

**Qué cubre REPORTS:**
- Períodos y bordes de fecha.
- Validación y sanitización, incluido XSS en títulos, textos y colores.
- Cada fuente con datos reales sembrados, comparándola con el valor esperado.
- Fuentes no disponibles: módulo inactivo, falta de permiso o requisito faltante.
- Generación inmediata y en segundo plano, reintento y notificación.
- Permisos de descarga y auditoría.
- Vista previa.
- Enlace público: revocación y cabeceras.
- Retención y versiones atascadas.
- Plantillas.
- Integraciones con CAMPAIGNS, TASKS, ASSETS y Core.
- Volumen: un informe anual con 3 sitios × 365 días se genera en 0,26 s y ocupa 7 páginas.
- Eliminación en cascada.

**Pruebas cruzadas, sección 5:**
- Informe de campaña con datos de todos los módulos activos que genera su PDF.
- Evento global.
- Panel de la campaña.
- Indicador del dashboard.
- Borrado en cascada.

**Interfaz verificada en navegador**, sin errores de consola:
- Lista.
- Nuevo informe.
- Editor con vista previa.
- Detalle: versiones, vista previa y enlace.
- Plantillas.
- Dashboard.

Los PDF de muestra van en `muestras-paso-4/`. Ocupan de 3 a 5 páginas y se generan en menos de 0,3 s.

## Corregido durante la integración
- **Core 1.3.0:** el permiso para publicar enlaces públicos ahora puede ser propio de cada módulo. Antes se usaba el permiso de edición.
- **Core 1.3.0:** si los enlaces permanentes están en «Simple», la suite y los enlaces públicos responden 404. Esto se detectó en la instalación limpia. Ahora hay un aviso en el escritorio y una fila de diagnóstico.
- **TIMEUP y DATA-VIEWER 1.0.1:** el nombre de cliente salía vacío en algunas vistas, porque usaban la clave `name` en lugar de `trade_name`.
- **TIMEUP y DATA-VIEWER 1.0.1:** al actualizar el plugin no se registraba la versión nueva.

## Limitaciones conocidas
- La suite no envía correos ni redirige enlaces o QR. Por eso no mide aperturas, clics ni escaneos, y los informes los muestran como «No disponible». Las sesiones atribuidas por UTM sí se informan cuando hay sitios conectados con DATA-VIEWER.
- El tiempo sin servicio es una estimación: inspecciones fallidas × intervalo. Los visitantes también son una estimación: únicos diarios sumados.
- El PDF se maqueta con tablas, porque dompdf no soporta flexbox ni grid. Las fuentes incluidas son DejaVu Sans y las 14 estándar. Las imágenes solo pueden ser PNG, JPEG o GIF (máximo 1600 px); SVG y WebP no se incrustan.
- Las tablas tienen un límite de 200 filas por sección. El período máximo es de 730 días.
- El enlace del cliente muestra la última versión generada, no datos en vivo.
- Los módulos del paso 2 (ASSETS, TASKS, CAMPAIGNS, URL, QR, QR-CARD y EMMS) no actualizan su opción `bxc_{modulo}_version` al subir una versión futura. No afecta al funcionamiento actual, porque su esquema no cambió. Se corregirá en su próxima versión.
- La licencia de REPORTS es GPL-3.0-or-later, porque incluye php-svg-lib (LGPL-3) dentro de dompdf.
- La interfaz está solo en español.
- Siguen vigentes las limitaciones de los pasos 2 y 3, por ejemplo que Contact Form 7 se probó con objetos simulados.

## Pendiente
- Crear el repositorio en GitHub y subir `src/` con historial inicial. Falta que usted cree el repositorio vacío y me indique su nombre.
- Antes de producción: un envío real de CF7 en un sitio cliente y una revisión visual de los PDF con datos y logotipos reales.
