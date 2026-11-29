# Changelog

## 1.0.2 — 2026-11-29
- Cabecera `Update URI`: el plugin se actualiza desde GitHub Releases mediante BXC Agency Core 1.4.0 o superior (actualizador nativo y actualizaciones automáticas). Sin cambios funcionales ni de datos.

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
