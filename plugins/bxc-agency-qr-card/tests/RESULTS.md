# Resultado de pruebas — bxc-agency-qr-card 1.1.0

- Fecha: 2026-12-01
- Entorno: WordPress 6.4.3 · PHP 8.3.6 · MariaDB 10.11.14 · entorno de pruebas aislado con dos sitios: A (Core 1.5.0 + todos los módulos) y B (STATS 2.2.0 sin Core, accesible por HTTP en 127.0.0.1:8082)
- Ejecutado dos veces seguidas sobre la misma base (idempotencia): resultados idénticos.

## Integración (sitio A)
- Comando: `wp eval-file wp-content/plugins/bxc-agency-qr-card/tests/integration.php`
- **Resultado: 54 correctas, 0 fallidas** (2.ª ejecución: 54 correctas, 0 fallidas)

```
1. vCard
  ✓ Estructura vCard 3.0
  ✓ Campos N y FN
  ✓ Escape de coma, punto y coma y saltos de línea
  ✓ Teléfonos, correo, web y dirección
  ✓ Redes sociales (X-SOCIALPROFILE)
  ✓ Líneas plegadas a 75 octetos sin romper UTF-8
  ✓ vCard del QR compacta (sin NOTE ni REV)

2. Registros
  ✓ Crear tarjeta → 201
  ✓ Nombre completo como título
  ✓ Redes saneadas (WhatsApp → wa.me, inválidas descartadas)
  ✓ QR contiene la vCard y se valida decodificando
  ✓ El PNG del QR decodifica a la vCard (sin conexión)
  ✓ Diseño y acento guardados
  ✓ Sin datos de contacto → 400
  ✓ Nombre obligatorio → 400
  ✓ Correo inválido → 400
  ✓ Sitio web inválido → 400
  ✓ Diseño desconocido → clásico
  ✓ Estilo de QR aplicado y sin logotipo
  ✓ Datos excesivos para el QR → 400

3. Fotografía y logotipo
  ✓ Subir fotografía → 201
  ✓ SVG rechazado como imagen
  ✓ Tarjeta con foto y logotipo (URLs de vista)
  ✓ La foto no se incluye en el QR
  ✓ VCF incluye foto JPEG en base64
  ✓ VCF incluye información adicional
  ✓ Imagen de otro módulo rechazada
  ✓ Fotografía de la antigua biblioteca ASSETS sigue siendo válida

4. Descargas
  ✓ QR SVG descargable
  ✓ QR PNG descargable del tamaño pedido
  ✓ VCF descargable como adjunto
  ✓ ZIP completo (SVG, PNG, VCF, foto, logotipo, información)
  ✓ ZIP sin rutas
  ✓ PNG del ZIP decodifica a la vCard

5. Página pública
  ✓ Enlace público generado
  ✓ Página pública 200 con datos y QR
  ✓ Acciones: llamar, correo, agregar a contactos, compartir
  ✓ Sin scripts y con CSP restrictiva
  ✓ Descarga pública del VCF
  ✓ Fotografía servida en la página pública
  ✓ QR PNG público decodifica
  ✓ Enlace revocado → 404

6. Vista previa, duplicado e historial
  ✓ Vista previa del QR sin guardar
  ✓ Duplicar → 201
  ✓ Revalidar → 200
  ✓ Historial registra exportación
  ✓ Dependencia declarada: requiere QR

7. Permisos
  ✓ Sin acceso: listar → 403
  ✓ Sin acceso: VCF → 403
  ✓ Solo lectura: ZIP → 200
  ✓ Solo lectura: crear → 403
  ✓ Solo lectura: publicar → 403
  ✓ Solo lectura: subir imagen → 403
  ✓ Eliminar (admin) → 200

Resultado: 54 correctas, 0 fallidas
```
