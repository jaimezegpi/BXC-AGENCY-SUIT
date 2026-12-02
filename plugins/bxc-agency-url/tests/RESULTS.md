# Resultado de pruebas — bxc-agency-url 1.1.0

- Fecha: 2026-12-01
- Entorno: WordPress 6.4.3 · PHP 8.3.6 · MariaDB 10.11.14 · entorno de pruebas aislado con dos sitios: A (Core 1.5.0 + todos los módulos) y B (STATS 2.2.0 sin Core, accesible por HTTP en 127.0.0.1:8082)
- Ejecutado dos veces seguidas sobre la misma base (idempotencia): resultados idénticos.

## Integración (sitio A)
- Comando: `wp eval-file wp-content/plugins/bxc-agency-url/tests/integration.php`
- **Resultado: 38 correctas, 0 fallidas** (2.ª ejecución: 38 correctas, 0 fallidas)

```
1. Composición de UTM
  ✓ Crear URL → 201
  ✓ utm_source propio normalizado
  ✓ utm_medium propio
  ✓ Valores UTM normalizados
  ✓ Conserva parámetros existentes
  ✓ Parámetro personalizado incluido
  ✓ Clave personalizada utm_ descartada
  ✓ Estado inicial sin verificar
  ✓ Etiquetas guardadas
  ✓ Vista previa /utm/compose sin herencia de campaña

2. Validación
  ✓ Rechaza URL «javascript:alert(1)» → 400
  ✓ Rechaza URL «ftp://example.com/x» → 400
  ✓ Rechaza URL «no es url» → 400
  ✓ Rechaza URL «» → 400
  ✓ Nombre obligatorio
  ✓ URL muy larga: guardada con advertencia o rechazada

3. Verificación de destino (SSRF)
  ✓ Verificar → 200
  ✓ IP loopback bloqueada (no verificable)
  ✓ Resultado guardado en el registro
  ✓ localhost bloqueado
  ✓ Red privada bloqueada
  ✓ Dominio inexistente → error
  ✓ Filtro por estado de verificación
  ✓ Estadísticas por estado
  ✓ Evento url.checked emitido

4. Cambio de destino, duplicado e historial
  ✓ Cambiar destino reinicia la verificación
  ✓ Editar sin cambiar destino conserva estado
  ✓ Duplicar → 201 y sin verificación
  ✓ Historial registra verificación y cambio de URL
  ✓ Servicio url.service → final_url
  ✓ Sin campo de campaña en el registro

5. Permisos
  ✓ Sin acceso: listar → 403
  ✓ Sin acceso: verificar → 403
  ✓ Solo lectura: listar → 200
  ✓ Solo lectura: crear → 403
  ✓ Solo lectura: eliminar → 403
  ✓ Eliminar (admin) → 200
  ✓ Resumen del módulo

Resultado: 38 correctas, 0 fallidas
```
