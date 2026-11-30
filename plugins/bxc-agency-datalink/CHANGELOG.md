# Changelog

## 1.1.1 — 2026-11-30
- Requisito mínimo PHP 7.4 (antes 8.1). Se retiran de las firmas los tipos unión (`array|\WP_Error`, `\WP_REST_Response|\WP_Error`) y `mixed`; quedan en los docblocks. Sin cambios de comportamiento, datos ni API.
- `tests/php74-compat.php`: comprobador estático de compatibilidad con PHP 7.4 (copia del de STATS).

## 1.1.0 — 2026-11-29
- Actualizaciones desde GitHub Releases en el actualizador nativo de WordPress, con actualizaciones automáticas opcionales. Incluye su propio actualizador (`BXC\DataLink\Updater`, copia del del Core) porque el sitio cliente no tiene el Core. Mismas constantes: `BXC_GITHUB_TOKEN`, `BXC_UPDATER_REPO`, `BXC_UPDATER_AUTO`.
- Sin cambios de datos ni de API.

## 1.0.0 — 2026-11-29
Primera versión (Etapa 3).
- Plugin **independiente** (no requiere la suite) que se instala en el sitio del cliente y expone sus datos a DATA-VIEWER.
- **Tráfico sin cookies**: script ligero (`sendBeacon`), huella diaria anónima (hash con sal del sitio), sesión por pestaña, sin IP ni agente guardados, solo la ruta de la página (sin parámetros). Respeta Do Not Track y Global Privacy Control; excluye bots, navegadores automatizados y, opcionalmente, usuarios conectados. Visitas, sesiones, páginas vistas, páginas, referentes y campañas UTM por día.
- **Formularios de Contact Form 7**: envíos correctos y fallidos, formulario, página, referente y UTM (campo oculto `_bxc_dl` con la atribución de la visita). Información adicional solo de campos autorizados, nunca campos sensibles (contraseñas, tarjetas, RUT…), cifrada (AES-256-GCM) y conservada solo en los 10 registros más recientes.
- **Actividad administrativa**: inicios y cierres de sesión, intentos fallidos, acceso al escritorio, publicación/modificación/papelera/eliminación de contenido, plugins y temas (instalación, actualización, activación), actualizaciones de WordPress, opciones clave (valor anterior y nuevo, salvo privadas), usuarios y roles.
- **API firmada** `bxc-datalink/v1` (`ping`, `traffic`, `forms`, `activity`, `report`): HMAC-SHA256 sobre método, ruta, consulta, marca de tiempo (±5 min), nonce de un solo uso y cuerpo; respuestas firmadas; HTTPS obligatorio; lista de IP opcional; límite por minuto; bloqueo de la IP tras 10 fallos; registro de conexiones; mensajes de error genéricos.
- **KEYPASS** `bxcdl_<kid>_<secreto>` (256 bits) mostrada una sola vez; secreto cifrado en la base; rotación con período de gracia (0–168 h) y revocación inmediata.
- Ajustes → BXC DATA-LINK: identificador, URL de la API, credenciales, estadísticas de 30 días, registro de conexiones, recolección, privacidad y retención (formularios 395 d, actividad 180 d, tráfico 760 d por defecto; mantenimiento diario).
