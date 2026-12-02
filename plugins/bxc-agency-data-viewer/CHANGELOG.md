# Changelog

## 2.0.1 — 2026-12-02
Corrección. Sin cambios de esquema.
- Panel con «Cannot read properties of undefined (reading 'sites')» tras actualizar desde 1.x: el navegador o una caché del hosting seguía sirviendo el `dataviewer.js` de 1.x junto al PHP de 2.0. El script pasa a `assets/viewer.js` (URL nueva, sin coincidencias en cachés) y el panel explica el caso inverso (PHP antiguo en caché) en vez de fallar.
- Las respuestas del panel y del proxy de STATS se envían con `Cache-Control: no-store`. El resumen incluye `version`.

## 2.0.0 — 2026-12-01
Reescrito sobre **BXC STATS** (suite paso 6). Requiere Core 1.5.0 y, en cada sitio, STATS 2.2.0+. Sustituye a DATA-LINK (retirado).
- Conexión firmada con el STATS del sitio (URL + UID `st-…` + clave `bxcst_…` generada en *Estadísticas → Ajustes*), o con el STATS de este mismo sitio (origen local, sin clave).
- Interfaz completa de STATS por sitio en solo lectura (misma biblioteca `stats-ui.js`) sobre el proxy `GET /dataviewer/items/{id}/stats/{op}`.
- Panel con resumen de 30 días, estado y alertas; comprobación horaria y manual; avisos de fallo y restablecimiento; caché corta por consulta.
- Leads solo si el sitio los comparte y con `bxc_dataviewer_personal`; consultas auditadas.
- Retirado: sincronización y tablas de caché propias, informe por sitio de 1.x, registro de actividad administrativa, campaña de la conexión y tarea de optimización (TASKS). Rutas `/items/{id}/report`, `/syncs`, `/sync`, `/test`, `/task` → 404.
- Migración: las conexiones de 1.x quedan «Sin credencial» con aviso; se retiran sus tareas programadas. Tablas `bxc_dv_*` conservadas hasta desinstalar.
- Fuentes de REPORTS reescritas (en REPORTS 1.1.0).

## 1.0.1 — 2026-11-29
Corrección (Etapa 4). Sin cambios de esquema.
- Panel general: el nombre del cliente de cada sitio no se mostraba (se leía un campo inexistente del cliente). Ahora usa el nombre comercial.
- La opción de versión instalada (`bxc_dataviewer_version`) se actualiza también al actualizar el plugin (antes solo al activarlo).

## 1.0.0 — 2026-11-29
Primera versión (Etapa 3).
- Conexiones (CPT `bxc_dlsite`) con sitios que tienen **BXC DATA-LINK**: nombre, URL (HTTPS), identificador de instalación, KEYPASS, cliente, campaña, estado (activa, desactivada, archivada), etiquetas y observaciones.
- KEYPASS cifrada con libsodium; nunca se devuelve por la API ni se registra (solo una pista `bxcdl_<kid>_••••`). Editar sin indicarla la conserva. Revocación local que conserva los datos.
- Consultas firmadas HMAC-SHA256 (nonce, marca de tiempo) y respuestas firmadas por el sitio: una respuesta alterada se descarta.
- Sincronización horaria e incremental (caché local): tráfico de los últimos días reemplazado en bloque, formularios y actividad por cursor con clave única (sin duplicados). Inicial: 90 días. Bloqueo por sitio, historial de sincronizaciones, reintentos con espera creciente en errores transitorios, aviso al 3.er fallo (inmediato si las credenciales son rechazadas) y aviso de restablecimiento.
- Panel general: período (7/30/90 días, 12 meses o personalizado), indicadores con variación respecto al período anterior, tráfico consolidado, formularios por día, tabla de sitios con estado y mini serie, campañas, alertas y últimas sincronizaciones.
- Informe por sitio: formularios y conversiones (por día, campaña, referente y formulario; últimos 10 con información adicional), tráfico (visitas, sesiones, páginas vistas, comparación con el período anterior, páginas, referentes, campañas), actividad administrativa (usuarios, inicios de sesión, cambios, cambios críticos) y sincronización.
- Datos personales (información adicional de los últimos 10 formularios) solo con la capacidad `bxc_dataviewer_personal`; cifrados en la caché.
- Tarea de optimización en TASKS desde el informe (cliente, campaña, período y origen).
- Indicador global "Formularios (30 d)" en el dashboard del Core.
