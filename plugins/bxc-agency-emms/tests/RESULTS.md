# Resultado de pruebas — bxc-agency-emms 1.0.0

- Fecha: 2026-11-29
- Entorno: WordPress 6.8.3 · PHP 8.3.6 · MariaDB 10.11.14 · instalación limpia
- Instalación: Core 1.0.0 desde ZIP → actualización a 1.1.0 desde ZIP → 7 módulos desde ZIP (`wp plugin install … --activate`)
- Ejecutado dos veces seguidas sobre la misma base (idempotencia): resultados idénticos.
- Comando: `wp eval-file wp-content/plugins/bxc-agency-emms/tests/integration.php`
- **Resultado: 81 correctas, 0 fallidas** (2.ª ejecución: 81 correctas, 0 fallidas)

```

1. Diseño y saneamiento
  ✓ Crear emailing → 201
  ✓ Ajustes por defecto completados
  ✓ Anchos de columna normalizados a 100 %
  ✓ Tipo de bloque desconocido descartado
  ✓ Texto enriquecido sin <script>, <div> ni eventos
  ✓ Enlace javascript: eliminado
  ✓ Enlaces de bloque: mailto/tel válidos, javascript rechazado
  ✓ Límites: 40 filas, 4 columnas, 30 bloques
  ✓ Ancho acotado y color inválido reemplazado
  ✓ Etiquetas guardadas

2. URL general, UTM y enlaces
  ✓ URL general hereda UTM de la campaña
  ✓ HTML generado y guardado en el registro
  ✓ Enlace de texto vacío → URL general con UTM
  ✓ Enlace propio recibe UTM y conserva sus parámetros
  ✓ Destino no admitido en texto queda sin enlace
  ✓ mailto se mantiene sin UTM
  ✓ Botón sin enlace usa la URL general con utm_content propio
  ✓ Enlaces con target _blank y estilo en línea
  ✓ Imagen con enlace "Sin enlace" no se envuelve en <a>
  ✓ Cambiar UTM regenera el HTML
  ✓ Auditoría registra cambio de URL general
  ✓ URL general inválida → 400
  ✓ Sin URL general: botón con "#" y advertencia de enlace

3. Compatibilidad del HTML
  ✓ Doctype XHTML y UTF-8
  ✓ Condicionales MSO (DPI y tabla fantasma)
  ✓ Botón a prueba de Outlook (VML)
  ✓ Sin flexbox, grid, position ni float
  ✓ Sin <script>, <form>, <iframe> ni eventos
  ✓ Media query responsive para columnas
  ✓ Preheader oculto incluido
  ✓ HTML final sin marcadores del editor
  ✓ Imagen con width, alt y display:block
  ✓ Fuente del diseño aplicada
  ✓ Validación: estado válido
  ✓ Emailing sin contenido → validación con error
  ✓ Falta asunto y preheader → advertencias
  ✓ Imagen sin alt → advertencia
  ✓ Validador detecta flex, script, ruta relativa y falta de width
  ✓ Validador advierte recorte de Gmail (>102 KB)
  ✓ Ancho mayor de 640 px → advertencia
  ✓ Filtro por validación

4. Vista previa del editor
  ✓ Render en vivo → 200 con HTML de vista previa
  ✓ Render devuelve diseño saneado y validación
  ✓ Render con URL inválida → 400
  ✓ Render no crea registros

5. Miniatura
  ✓ Miniatura PNG generada al guardar
  ✓ Miniatura recortada al contenido (160–420 px)
  ✓ Cambio sin diseño no regenera la miniatura
  ✓ Cambio de diseño regenera la miniatura y elimina la anterior

6. Imágenes de la biblioteca (ASSETS)
  ✓ Imagen de ASSETS usa su URL pública absoluta
  ✓ Imagen no compartida → advertencia
  ✓ ASSETS registra el uso por el emailing
  ✓ ZIP: index.html, index-online.html, LEEME e imágenes
  ✓ ZIP sin recorridos de directorio
  ✓ index.html usa rutas locales images/…
  ✓ index-online.html conserva URLs absolutas
  ✓ Imágenes del ZIP legibles
  ✓ Miniatura dibuja la imagen local de la biblioteca
  ✓ Eliminar emailing libera el uso del recurso

7. Exportación HTML
  ✓ HTML para la ficha (JSON)
  ✓ Descarga HTML como adjunto con nosniff
  ✓ ZIP sin imágenes de biblioteca → 200
  ✓ Revalidar → 200 con fecha
  ✓ Duplicar → 201 con el mismo diseño
  ✓ Duplicado tiene su propia miniatura
  ✓ Estadísticas por estado y validación

8. Vista pública
  ✓ Enlace público generado
  ✓ Vista pública sin sesión: HTML idéntico al guardado
  ✓ Cabeceras: noindex y CSP restrictiva
  ✓ Emailing archivado → 404
  ✓ Emailing enviado sigue visible
  ✓ Enlace revocado → 404
  ✓ Resumen del módulo cuenta enviados

9. Permisos y eliminación
  ✓ Sin acceso: listar → 403
  ✓ Sin acceso: render → 403
  ✓ Solo lectura: ver HTML y ZIP → 200
  ✓ Solo lectura: editar → 403
  ✓ Solo lectura: render → 403
  ✓ Solo lectura: eliminar → 403
  ✓ Eliminar (admin) → 200
  ✓ Eliminar borra la miniatura derivada

Resultado: 81 correctas, 0 fallidas
```
