# Resultado de pruebas — bxc-agency-url 1.0.0

- Fecha: 2026-11-29
- Entorno: WordPress 6.8.3 · PHP 8.3.6 · MariaDB 10.11.14 · instalación limpia
- Instalación: Core 1.0.0 desde ZIP → actualización a 1.1.0 desde ZIP → 7 módulos desde ZIP (`wp plugin install … --activate`)
- Ejecutado dos veces seguidas sobre la misma base (idempotencia): resultados idénticos.
- Comando: `wp eval-file wp-content/plugins/bxc-agency-url/tests/integration.php`
- **Resultado: 40 correctas, 0 fallidas** (2.ª ejecución: 40 correctas, 0 fallidas)

```

1. Composición y herencia de campaña
  ✓ Campaña creada con UTM por defecto
  ✓ Crear URL → 201
  ✓ Hereda utm_source de la campaña
  ✓ UTM propia sobrescribe la heredada
  ✓ Valores UTM normalizados
  ✓ Conserva parámetros existentes
  ✓ Parámetro personalizado incluido
  ✓ Clave personalizada utm_ descartada
  ✓ Estado inicial sin verificar
  ✓ Etiquetas guardadas
  ✓ Sin herencia: no aplica UTM de campaña
  ✓ Vista previa /utm/compose informa heredadas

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
  ✓ Asociada a la campaña

5. Permisos
  ✓ Sin acceso: listar → 403
  ✓ Sin acceso: verificar → 403
  ✓ Solo lectura: listar → 200
  ✓ Solo lectura: crear → 403
  ✓ Solo lectura: eliminar → 403
  ✓ Eliminar (admin) → 200
  ✓ Resumen del módulo

Resultado: 40 correctas, 0 fallidas
```
