# BXC Agency Suite — Entrega paso 3

Fecha: 2026-11-29

## Paquetes

| ZIP | Versión | Requiere | Dónde se instala |
|---|---|---|---|
| `bxc-agency-core-1.2.0.zip` | 1.2.0 (actualiza 1.1.0) | — | Sitio de la agencia |
| `bxc-agency-timeup-1.0.0.zip` | 1.0.0 | Core 1.2.0 | Sitio de la agencia |
| `bxc-agency-data-viewer-1.0.0.zip` | 1.0.0 | Core 1.2.0 | Sitio de la agencia |
| `bxc-agency-datalink-1.0.0.zip` | 1.0.0 | — (independiente) | Sitio de cada cliente |

Código fuente: `src/`. Cada plugin incluye `README.md`, `CHANGELOG.md`, `readme.txt`, `tests/integration.php` y `tests/RESULTS.md`. Capturas: `capturas-paso-3/`.

## Instalación / actualización
1. Sitio de la agencia: subir `bxc-agency-core-1.2.0.zip` → *Reemplazar la versión actual*. Sin migraciones de datos. Los módulos del paso 2 siguen funcionando sin cambios.
2. Instalar y activar TIMEUP y DATA-VIEWER. Crean sus tablas al activarse (`bxc_timeup_*`, `bxc_dv_*`; versión de esquema en `bxc_{modulo}_db_version`).
3. Sitio de cada cliente (HTTPS): instalar DATA-LINK → *Ajustes → BXC DATA-LINK* → *Generar KEYPASS*; copiar identificador y KEYPASS (se muestra una vez).
4. En la suite: *Datos de clientes → Conectar sitio* → URL, identificador, KEYPASS → *Probar conexión* → *Conectar sitio*. Primera sincronización inmediata (90 días), luego cada hora.
5. Recomendado para TIMEUP: cron real del sistema cada minuto (`wp cron event run --due-now`), no depender de visitas.

## Qué hace cada módulo
- **TIMEUP**: 14 comprobaciones por sitio (HTTP, código, tiempo, SSL y vencimiento, redirecciones, DNS, dominio vía RDAP, contenido, HTML, patrones sospechosos, cabeceras de seguridad, conexión, cambios inesperados), cada una con alerta y severidad propias; estados operativo/degradado/caído; incidentes con confirmación, agrupación, reconocimiento, cierre automático y tarea en TASKS; avisos por notificación y correo; panel de mando, detalle, editor con prueba en vivo y bandeja de incidentes.
- **DATA-LINK**: tráfico sin cookies, formularios de Contact Form 7 con atribución UTM/referente y actividad administrativa; API firmada HMAC con nonce, ventana de 5 min, HTTPS, lista de IP, límite y bloqueo; KEYPASS rotable con gracia y revocable; retención configurable.
- **DATA-VIEWER**: conexión cifrada a cada DATA-LINK, sincronización incremental sin duplicados y con respuestas firmadas, panel general con comparación de períodos, informe por sitio (formularios y conversiones, tráfico, actividad, sincronización), datos personales solo con permiso propio, tarea de optimización en TASKS.
- **Core 1.2.0**: `SafeHttp` (salidas HTTP con protección SSRF para TIMEUP y DATA-VIEWER), filtro `bxc_core_http_allowed_private`, `.bxc-scope-dark`.

## Pruebas
Instalación limpia (WP 6.8.3, PHP 8.3.6, MariaDB 10.11): Core 1.1.0 + 7 módulos del paso 2 desde ZIP → Core 1.2.0 desde ZIP → TIMEUP, DATA-VIEWER, DATA-LINK desde ZIP. Segundo WordPress como sitio cliente con DATA-LINK (ZIP) y 60 días de datos de demostración. Dos ejecuciones seguidas, resultados idénticos.

| Suite | Resultado |
|---|---|
| Core | 146/146 |
| CAMPAIGNS · ASSETS · TASKS · URL | 50/50 · 75/75 · 90/90 · 40/40 |
| QR · QR-CARD · EMMS | 87/87 · 55/55 · 81/81 |
| **TIMEUP** | **137/137** |
| **DATA-VIEWER** (contra el sitio cliente real) | **83/83** |
| **DATA-LINK** (instalación limpia y actualización con datos) | **102/102** |
| Cruzadas (11 plugins activos) | 35/35 |
| **Total** | **981/981** |

Cubren, entre otros: SSRF (IP privadas, metadatos de nube, puertos, credenciales en URL, redirecciones), certificado autofirmado, caída, lentitud, bucles de redirección, cambios de contenido y patrones, deduplicación de incidentes y avisos; firma, replay, marca de tiempo, clave rotada/revocada, HTTPS, lista de IP, límite y bloqueo; huella anónima, bots, deduplicación de visitas, solo ruta sin parámetros; información adicional solo en los 10 últimos, cifrada y sin campos sensibles; respuesta alterada descartada; reintentos con espera, aviso al 3.er fallo o inmediato por credencial rechazada, recuperación; permisos (sin acceso, solo lectura, datos personales); que la KEYPASS no aparezca en API, auditoría ni registros.

Interfaz verificada con navegador: panel TIMEUP (escritorio y móvil), detalle, editor, incidentes; DATA-VIEWER panel, alta con prueba de conexión, informe en sus 4 pestañas, móvil; ajustes de DATA-LINK. Flujo completo por interfaz en la instalación limpia: conectar sitio → prueba → sincronización → informe.

## Corregido durante la integración
- TIMEUP: el identificador de inspección se perdía al actualizar el agregado diario; contenido analizado en respuestas de error; incidentes duplicados (HTTP + código); certificado inválido informado como caída (ahora degradado con diagnóstico).
- DATA-LINK: WordPress evalúa dos veces el permiso de una petición REST y el nonce se marcaba como replay (bloqueo en la 2.ª sincronización); `ROW_NUMBER` no existe en MySQL 5.7; un campo sensible guardado por otra vía ya no se usa.
- DATA-VIEWER: aviso de "conexión restablecida" se perdía al guardar una nueva KEYPASS; fechas imposibles (30 de febrero) se aceptaban.

## Limitaciones conocidas
- **Contact Form 7 probado con objetos simulados**: la descarga de CF7 está bloqueada en el entorno. Antes de producción conviene un envío real de prueba en un sitio con CF7.
- TIMEUP observa desde un único punto (el servidor de la agencia) y depende de que el cron se ejecute. Vencimiento de dominio vía RDAP: algunos ccTLD no lo publican (se omite). Contenido, HTML y patrones son heurísticos; páginas muy dinámicas pueden requerir reiniciar la referencia o desactivar esa comprobación.
- DATA-VIEWER muestra la caché local (hasta 1 h de antigüedad). El tráfico de DATA-LINK no es comparable 1:1 con Google Analytics (sin cookies; no cuenta visitas sin JavaScript).
- Sitios cliente detrás de proxy/CDN: definir `bxc_datalink_client_ip` para que la lista de IP y el bloqueo usen la IP real.
- Pruebas en HTTP local mediante filtros de prueba (`bxc_dataviewer_allow_http`, `bxc_datalink_allow_insecure`); en producción ambos extremos exigen HTTPS.
- Interfaz solo en español.

## Pendiente (paso 4)
REPORTS, integraciones cruzadas finales y batería de pruebas global. Se inicia con su aprobación.
