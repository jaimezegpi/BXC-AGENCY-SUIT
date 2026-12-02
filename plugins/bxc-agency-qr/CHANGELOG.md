# Changelog

## 1.1.0 — 2026-12-01
Retiro de CAMPAIGNS y ASSETS (suite paso 6). Requiere Core 1.5.0.
- Sin campaña: el QR ya no tiene campo de campaña ni hereda sus UTM.
- Logotipo central solo por subida al módulo; se retiró el selector de ASSETS (`logo_asset_id` se descarta). Los logotipos ya guardados desde ASSETS se siguen aceptando.

## 1.0.0 — 2026-11-29
Primera versión (Etapa 2).
- Contenidos: URL (con UTM y herencia de campaña), URL marcada del módulo URL, texto, email, teléfono, SMS, Wi-Fi.
- Estilo: módulos cuadrados/redondeados/puntos/clásicos, ojos, colores, degradado lineal/radial, margen, logotipo (ASSETS o propio, PNG/JPG/WebP ≤ 2 MB). Con logotipo se fuerza corrección H.
- **Validación en cada guardado**: contraste, colores invertidos, fondo transparente, densidad y decodificación real del PNG (estados válido / advertencia / inválido).
- Exportación SVG, PNG (128–2048 px) y ZIP (SVG, PNG, información, URL de destino, configuración JSON).
- Vista previa pública revocable (`/bxc-agency/p/qr/{token}`), vista previa en vivo en el editor.
- QR vinculado a una URL marcada se regenera al cambiarla y avisa al autor; si la URL se elimina, pasa a URL directa.
