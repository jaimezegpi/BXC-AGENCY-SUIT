# Changelog

## 1.1.0 — 2026-12-01
Retiro de CAMPAIGNS y ASSETS (suite paso 6). Requiere Core 1.5.0.
- Sin campaña: el emailing ya no tiene campo de campaña ni hereda sus UTM; las UTM se definen en el propio emailing.
- Imágenes del editor por URL (https) o subida al propio módulo; se retiró el selector de la biblioteca ASSETS.
- Exportación ZIP: `index.html` con las URLs absolutas de las imágenes (sin copiar imágenes de ASSETS a `images/`).
- Miniatura: las imágenes se dibujan como marcador (antes se leían de ASSETS).
- Diseños guardados que apuntaban a un recurso de ASSETS conservan la URL; si no la tenían, el bloque queda sin imagen hasta elegir otra.

## 1.0.0 — 2026-11-29
Primera versión (Etapa 2).
- Emailings (CPT `bxc_emailing`): asunto, preheader, URL general con UTM (herencia de campaña), estados borrador → revisión → aprobado → programado → enviado → archivado.
- **Editor visual**: filas de 1 a 4 columnas (6 distribuciones), bloques texto enriquecido, imagen, botón, separador y espacio; árbol de estructura con subir/bajar/duplicar/eliminar; selección haciendo clic en la vista previa; vista escritorio/móvil; Ctrl+S.
- Plantillas iniciales: en blanco, boletín, promoción. Acción "Crear emailing" desde campañas.
- **HTML de correo**: tablas con anchos explícitos, XHTML, condicionales MSO, botón VML (Outlook), media query responsive (apilado de columnas, imágenes fluidas, ocultar en móvil), preheader oculto, estilos en línea.
- Enlaces: vacíos → URL general; propios → reciben las UTM del emailing; `utm_content` por elemento; `mailto:`/`tel:` sin UTM; destinos no admitidos se anulan.
- **Validación automática**: HTML bien formado, UTF-8, CSS no compatible, scripts/eventos, `<div>`, tablas sin ancho, imágenes (absolutas, https, alt, width), enlaces, tamaño (> 102 KB recorte de Gmail), proporción texto/imagen, asunto y preheader, ancho.
- Miniatura automática (PNG esquemático) al cambiar el diseño.
- Exportación: HTML y ZIP (`index.html` con imágenes locales `images/`, `index-online.html` con URLs absolutas, `LEEME.txt`). Vista pública revocable.
