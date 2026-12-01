=== BXC Agency EMMS ===
Requires at least: 6.4
Tested up to: 6.8
Requires PHP: 8.1
Requires Plugins: bxc-agency-core
Stable tag: 1.1.0
License: GPLv2 or later

Generador profesional de emailings con editor visual y HTML compatible con Outlook, Gmail y móviles.

== Description ==
Ver README.md.

== Changelog ==
= 1.1.0 =
Retiro de CAMPAIGNS y ASSETS (suite paso 6). Requiere Core 1.5.0.
- Sin campaña: el emailing ya no tiene campo de campaña ni hereda sus UTM; las UTM se definen en el propio emailing.
- Imágenes del editor por URL (https) o subida al propio módulo; se retiró el selector de la biblioteca ASSETS.
- Exportación ZIP: `index.html` con las URLs absolutas de las imágenes (sin copiar imágenes de ASSETS a `images/`).
- Miniatura: las imágenes se dibujan como marcador (antes se leían de ASSETS).
- Diseños guardados que apuntaban a un recurso de ASSETS conservan la URL; si no la tenían, el bloque queda sin imagen hasta elegir otra.

= 1.0.0 =
Primera versión. Ver CHANGELOG.md.
