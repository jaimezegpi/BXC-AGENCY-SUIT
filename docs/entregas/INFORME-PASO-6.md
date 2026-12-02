# Informe — Paso 6: retiro de 4 módulos y DATA-VIEWER sobre STATS

## Resultado
- Retirados de la suite: **CAMPAIGNS, TASKS, ASSETS y DATA-LINK** (código, referencias en el Core y dependencias en los demás módulos).
- **DATA-VIEWER 2.0.0** se conecta con **STATS 2.2.0** de cada sitio y muestra, en solo lectura, toda la interfaz de STATS: resumen, adquisición, comportamiento, audiencia, eventos, embudos, tiempo real, registros, informes, envíos programados y leads (si el sitio los comparte).
- Pruebas: **1079 correctas, 0 fallidas**, dos ejecuciones idénticas. DATA-VIEWER probado contra un STATS real en otro WordPress por HTTP firmado.

## Base
Rama `claude/project-thread-0az2am` desde `main` (Core 1.3.1, STATS 2.1.2). No se partió de los PR abiertos #1 (actualizador desde GitHub, Core 1.4.x) ni #3 (DATA-LINK 1.1.1): no están fusionados y el #3 queda sin objeto al retirar DATA-LINK. Las versiones nuevas quedan por encima de las de esos PR (Core 1.5.0, módulos 1.1.0) para no chocar. Si se fusiona el #1 antes, habrá que resolver conflictos en cabeceras y CHANGELOG (cabecera `Update URI` y actualizador).

## Versiones
| Plugin | Antes | Ahora |
|---|---|---|
| Core | 1.3.1 | **1.5.0** |
| STATS | 2.1.2 | **2.2.0** |
| DATA-VIEWER | 1.0.1 | **2.0.0** |
| EMMS, QR, QR-CARD, URL | 1.0.0 | **1.1.0** |
| TIMEUP | 1.0.1 | **1.1.0** |
| REPORTS | 1.0.0 | **1.1.0** |
| CAMPAIGNS, TASKS, ASSETS, DATA-LINK | 1.0.0 | retirados |

Todos los módulos requieren Core 1.5.0. STATS sigue funcionando sin el Core (PHP 7.4+).

## Cómo funciona la conexión DATA-VIEWER ↔ STATS
1. En el sitio: *Estadísticas → Ajustes → Conexión con DATA-VIEWER → Generar clave*. Muestra URL, UID (`st-…`) y la clave `bxcst_…` una sola vez. Opciones: compartir leads (apagado por defecto), IP permitidas, rotar, revocar.
2. En la suite: *Datos de clientes → Conectar sitio* → pegar URL, UID y clave → *Probar conexión*. También se puede conectar el STATS del propio sitio de la agencia (origen «Este sitio», sin clave).
3. Cada consulta va firmada (HMAC-SHA256, ±5 min, nonce de un solo uso) y la respuesta también. El sitio solo responde operaciones de lectura de una lista blanca, con los permisos del usuario que generó la clave. Límite 240/min por IP y bloqueo 15 min tras 10 fallos.
4. La interfaz es la misma biblioteca de STATS (`stats-ui.js`) en modo remoto: sin ajustes, sin crear ni editar eventos, embudos o envíos, sin cambiar ni borrar leads.

## Cambios de comportamiento
- **Campañas**: URL, QR, EMMS, TIMEUP y REPORTS ya no tienen campo de campaña ni heredan UTM de campaña. Las UTM se escriben en cada pieza. Las campañas UTM medidas por STATS no cambian.
- **Imágenes (sin ASSETS)**: EMMS usa imágenes por URL (https) o subidas; el ZIP exportado ya no copia imágenes a `images/`. QR y QR-CARD solo con logotipo o foto subidos (los ya guardados desde ASSETS siguen funcionando). REPORTS: logotipo e imágenes por subida; se retiró el logotipo automático del cliente. Secciones de imagen antiguas que apuntaban a ASSETS quedan sin imagen.
- **Tareas**: se retiraron «Crear tarea» en incidentes de TIMEUP y «Tarea de seguimiento» en REPORTS.
- **REPORTS**: se retiraron las fuentes de campañas y tareas, el tipo «Actividad» y el período «Fechas de la campaña» (los informes con ese período usan «Últimos 30 días»). Las fuentes de DATA-VIEWER ahora leen STATS: tráfico, canales y campañas UTM, conversiones y número de leads. Las sesiones atribuidas a EMMS/QR/URL se calculan con la fuente y campaña UTM de cada pieza en el STATS de cada sitio.
- **DATA-VIEWER 1.x → 2.0**: las conexiones existentes se conservan pero quedan «Sin credencial» con aviso: hay que instalar STATS 2.2 en cada sitio y pegar la nueva clave. Ya no hay registro de actividad administrativa del sitio (STATS no lo mide). Los datos se consultan en vivo con caché corta (3 min; 1 h para períodos cerrados) en vez de sincronizar.
- **Core**: retirados el selector de recursos (`BXC.pickAsset`), la herencia de UTM y los indicadores y eventos de los módulos retirados. Si CAMPAIGNS, TASKS o ASSETS siguen activos, el Core no los carga y muestra un aviso para desactivarlos.

## Actualización de una instalación existente
1. Subir **Core 1.5.0** (*Reemplazar la versión actual*).
2. Subir los módulos nuevos (EMMS, QR, QR-CARD, URL, TIMEUP, REPORTS 1.1.0; STATS 2.2.0; DATA-VIEWER 2.0.0).
3. Desactivar y eliminar CAMPAIGNS, TASKS y ASSETS. Al eliminarlos sus datos se conservan en la base salvo que se haya activado su opción de borrado (`bxc_{modulo}_delete_data`).
4. En cada sitio cliente: instalar STATS 2.2.0, generar la clave y actualizar la conexión en DATA-VIEWER. Después desactivar y eliminar DATA-LINK (su desinstalación borra sus tablas).

## Pruebas
WordPress 6.4.3, PHP 8.3.6, MariaDB 10.11. Sitio A con Core y módulos; sitio B con STATS sin Core, accesible por HTTP. Dos ejecuciones seguidas con resultados idénticos.

| Suite | Resultado |
|---|---|
| Core | 146 / 0 |
| Cruzadas | 40 / 0 |
| EMMS | 74 / 0 |
| QR | 86 / 0 |
| QR-CARD | 54 / 0 |
| URL | 38 / 0 |
| TIMEUP | 136 / 0 |
| STATS (con Core) | 130 / 0 |
| STATS (sin Core, sitio B) | 138 / 0 |
| REPORTS | 154 / 0 |
| DATA-VIEWER (A → STATS de B) | 83 / 0 |
| **Total** | **1079 / 0** |

DATA-VIEWER cubre: alta y validación, clave cifrada y nunca expuesta, prueba de conexión (clave o UID erróneos, host privado), comprobación y resumen, todas las operaciones del proxy (incluidas exportación CSV e informe HTML), operaciones no publicadas rechazadas, leads compartidos o no, permisos por rol, caché, IP no autorizada, clave rotada en el sitio, sitio caído y avisos, origen local, fuente de REPORTS, revocación, archivo y migración desde 1.x.

Revisión en navegador (Playwright): panel de DATA-VIEWER, detalle de sitio, interfaz de STATS del sitio remoto y del local, ajustes de STATS con la tarjeta de conexión (con y sin Core), EMMS, QR, QR-CARD, URL, TIMEUP y REPORTS sin errores de JavaScript. Se corrigieron dos fallos visuales encontrados ahí (texto «null» en la tarjeta de conexión; enlace «Ver leads» cuando el sitio no los comparte). Capturas en `capturas-paso-6/`.

Compatibilidad PHP 7.4 de STATS: verificación estática correcta (37 archivos). La ejecución en un PHP 7.4.33 real sigue pendiente (el entorno tiene PHP 8.3).

## Pendiente o a considerar
- PR #1 (actualizador desde GitHub) y PR #3 (DATA-LINK 1.1.1): el #3 queda obsoleto; el #1 necesita integrarse con esta rama.
- `src/` en la carpeta del proyecto no se actualizó (estaba en Core 1.3.0); el código vigente está en el repositorio.
