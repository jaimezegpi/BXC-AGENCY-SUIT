# Changelog

## 1.1.0 — 2026-12-01
Retiro de ASSETS (suite paso 6). Requiere Core 1.5.0.
- Foto y logotipo solo por subida al módulo; se retiró el selector de ASSETS (`photo_asset_id`/`logo_asset_id`). Las imágenes ya guardadas desde ASSETS se siguen aceptando.

## 1.0.0 — 2026-11-29
Primera versión (Etapa 2).
- Tarjetas (CPT `bxc_qrcard`): nombre, cargo, empresa, teléfonos, email, web, dirección, redes (WhatsApp → `wa.me`), descripción, foto y logotipo (ASSETS o propio).
- QR con **vCard 3.0 completa**: se guarda en contactos sin conexión a internet.
- Página pública personal sin JavaScript, CSP estricta, 4 diseños y color de acento; botones llamar, email, web, "Agregar a contactos", compartir por WhatsApp/email.
- Descargas SVG, PNG, VCF (con foto) y ZIP (QR, VCF, foto, logotipo, información).
- Validación del QR por decodificación (usa el motor de BXC QR).
