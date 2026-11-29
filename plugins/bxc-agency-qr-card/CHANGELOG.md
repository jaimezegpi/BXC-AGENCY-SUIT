# Changelog

## 1.0.1 — 2026-11-29
- Cabecera `Update URI`: el plugin se actualiza desde GitHub Releases mediante BXC Agency Core 1.4.0 o superior (actualizador nativo y actualizaciones automáticas). Sin cambios funcionales ni de datos.

## 1.0.0 — 2026-11-29
Primera versión (Etapa 2).
- Tarjetas (CPT `bxc_qrcard`): nombre, cargo, empresa, teléfonos, email, web, dirección, redes (WhatsApp → `wa.me`), descripción, foto y logotipo (ASSETS o propio).
- QR con **vCard 3.0 completa**: se guarda en contactos sin conexión a internet.
- Página pública personal sin JavaScript, CSP estricta, 4 diseños y color de acento; botones llamar, email, web, "Agregar a contactos", compartir por WhatsApp/email.
- Descargas SVG, PNG, VCF (con foto) y ZIP (QR, VCF, foto, logotipo, información).
- Validación del QR por decodificación (usa el motor de BXC QR).
