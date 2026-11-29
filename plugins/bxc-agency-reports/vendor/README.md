# Librerías de terceros (REPORTS)

Copiadas sin cambios funcionales; el espacio de nombres se prefijó a `BXC\\Vendor\\…` para evitar conflictos con otros plugins. Ajustes derivados del prefijo: nombres de clase construidos dinámicamente en `FontLib/Font.php` y `FontLib/TrueType/File.php`, e índice del tipo de fuente en `TrueType/File::getFontType()`.
Se eliminaron fuentes no usadas (solo quedan las 14 estándar y DejaVu Sans) y `installed-fonts.dist.json` se ajustó a ellas.

| Paquete | Versión | Licencia |
|---|---|---|
| dompdf/dompdf | 3.1.6 | LGPL-2.1 |
| dompdf/php-font-lib | 1.0.2 | LGPL-2.1-or-later |
| dompdf/php-svg-lib | 1.0.2 | LGPL-3.0-or-later |
| masterminds/html5 | 2.12.0 | MIT |
| sabberworm/php-css-parser | 9.5.0 | MIT |

Fuentes incluidas: las 14 fuentes PDF estándar (métricas AFM) y DejaVu Sans normal y negrita (licencia libre de Bitstream Vera/DejaVu).
