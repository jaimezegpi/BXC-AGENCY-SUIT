# Resultado de pruebas — bxc-agency-qr 1.0.0

- Fecha: 2026-11-29
- Entorno: WordPress 6.8.3 · PHP 8.3.6 · MariaDB 10.11.14 · instalación limpia
- Instalación: Core 1.0.0 desde ZIP → actualización a 1.1.0 desde ZIP → 7 módulos desde ZIP (`wp plugin install … --activate`)
- Ejecutado dos veces seguidas sobre la misma base (idempotencia): resultados idénticos.
- Comando: `wp eval-file wp-content/plugins/bxc-agency-qr/tests/integration.php`
- **Resultado: 87 correctas, 0 fallidas** (2.ª ejecución: 87 correctas, 0 fallidas)

```

1. Biblioteca y motor de render
  ✓ Biblioteca con espacio de nombres propio
  ✓ Matriz generada (versión y tamaño coherentes)
  ✓ SVG válido (XML bien formado)
  ✓ PNG del tamaño pedido
  ✓ PNG decodifica al contenido original
  ✓ Estilo clásico: validado y decodificado
  ✓ Estilo colores: validado y decodificado
  ✓ Estilo degradado: validado y decodificado
  ✓ Estilo radial: validado y decodificado
  ✓ Estilo esquinas: validado y decodificado
  ✓ Estilo redondeados: validado y decodificado
  ✓ Estilo puntos: validado y decodificado
  ✓ Estilo classy: validado y decodificado
  ✓ Estilo saneado (valores inválidos → predeterminados)
  ✓ Contraste insuficiente → no legible
  ✓ Colores invertidos → advertencia/no legible
  ✓ Fondo transparente → advertencia, pero decodifica
  ✓ PNG transparente conserva canal alfa
  ✓ Contenido excesivo para la corrección → error claro
  ✓ Logotipo exige corrección H

2. Registros y tipos de contenido
  ✓ Crear QR de URL → 201
  ✓ Hereda UTM de la campaña
  ✓ Validación automática al guardar (decodificado)
  ✓ Campos del registro (tamaño, corrección, formato, fecha)
  ✓ Etiqueta de contenido
  ✓ Tipo text codifica el formato estándar
  ✓ Tipo email codifica el formato estándar
  ✓ Tipo phone codifica el formato estándar
  ✓ Tipo sms codifica el formato estándar
  ✓ Tipo wifi codifica el formato estándar
  ✓ Decodificación del Wi-Fi conserva el escape
  ✓ URL inválida → 400
  ✓ Correo inválido → 400
  ✓ Wi-Fi clave corta → 400
  ✓ Texto vacío → 400
  ✓ Tipo desconocido → 400
  ✓ Texto demasiado largo → 400
  ✓ QR ilegible se guarda marcado como no legible
  ✓ Resumen del módulo advierte QR no legibles
  ✓ Filtro por validación
  ✓ Filtro por tipo de contenido
  ✓ Estadísticas por validación

3. Integración con URL marcada
  ✓ QR usa la URL resultante de la URL marcada
  ✓ Relación QR → URL registrada
  ✓ URL marcada inexistente → 400
  ✓ Cambio en la URL marcada regenera el QR
  ✓ URL marcada eliminada: el QR conserva el destino como URL directa

4. Logotipo
  ✓ Subir logotipo propio → 201
  ✓ Logotipo SVG rechazado
  ✓ Con logotipo se fuerza corrección H (con aviso)
  ✓ QR con logotipo decodifica correctamente
  ✓ SVG incrusta el logotipo como imagen embebida
  ✓ Archivo de otro módulo no se acepta como logotipo
  ✓ Logotipo desde ASSETS (resuelve archivo y valida)
  ✓ ASSETS registra el uso del recurso por el QR
  ✓ Quitar el logotipo libera el uso del recurso

5. Exportación
  ✓ Descarga PNG: binario con cabeceras correctas
  ✓ PNG usa el tamaño del registro
  ✓ PNG descargado decodifica al contenido del registro
  ✓ Descarga SVG como adjunto
  ✓ Cabeceras de seguridad (nosniff, CSP sandbox)
  ✓ Respuesta binaria se envía sin serializar a JSON
  ✓ ZIP con SVG, PNG, información, URL de destino y configuración
  ✓ ZIP sin rutas ni recorridos de directorio
  ✓ Configuración utilizada en JSON
  ✓ URL de destino en el ZIP
  ✓ Información incluye validación
  ✓ PNG del ZIP decodifica
  ✓ ZIP de Wi-Fi no expone la contraseña en texto

6. Vista previa, revalidación y duplicado
  ✓ Vista previa en vivo (SVG + datos, sin guardar)
  ✓ Vista previa con error de contenido → 400
  ✓ Revalidar actualiza la fecha de verificación
  ✓ Duplicar QR → 201 con mismo contenido
  ✓ Historial registra exportación

7. Vista previa pública
  ✓ Enlace público generado
  ✓ Página pública sin sesión (200, SVG, noindex)
  ✓ PNG público descargable y legible
  ✓ QR archivado → enlace público 404
  ✓ Enlace revocado → 404

8. Permisos
  ✓ Sin acceso: listar → 403
  ✓ Sin acceso: imagen → 403
  ✓ Solo lectura: descargar ZIP → 200
  ✓ Solo lectura: crear → 403
  ✓ Solo lectura: vista previa → 403
  ✓ Solo lectura: subir logotipo → 403
  ✓ Solo lectura: eliminar → 403
  ✓ Eliminar (admin) → 200

Resultado: 87 correctas, 0 fallidas
```
