# Resultado de pruebas — bxc-agency-assets 1.0.0

- Fecha: 2026-11-29
- Entorno: WordPress 6.8.3 · PHP 8.3.6 · MariaDB 10.11.14 · instalación limpia
- Instalación: Core 1.0.0 desde ZIP → actualización a 1.1.0 desde ZIP → 7 módulos desde ZIP (`wp plugin install … --activate`)
- Ejecutado dos veces seguidas sobre la misma base (idempotencia): resultados idénticos.
- Comando: `wp eval-file wp-content/plugins/bxc-agency-assets/tests/integration.php`
- **Resultado: 75 correctas, 0 fallidas** (2.ª ejecución: 75 correctas, 0 fallidas)

```

1. Registro del módulo
  ✓ Módulo assets activo
  ✓ Capacidades concedidas
  ✓ Servicio assets.service disponible
  ✓ Taxonomías registradas

2. Organización: carpetas, colecciones, categorías
  ✓ Crear carpeta → 201
  ✓ Subcarpetas anidadas
  ✓ Nombre obligatorio
  ✓ Padre inexistente rechazado
  ✓ Ciclo de carpetas rechazado
  ✓ Renombrar carpeta
  ✓ Colección y categoría creadas
  ✓ Listado de carpetas

3. Importación de archivos
  ✓ Imagen importada como recurso
  ✓ Nombre derivado del archivo
  ✓ Metadatos técnicos (MIME, peso, dimensiones)
  ✓ Tipo detectado: imagen
  ✓ Miniatura generada (no se usa el original en galerías)
  ✓ PNG compartido por defecto (URL pública directa)
  ✓ Responsable = usuario que sube
  ✓ Carpeta, colección, categoría y cliente asignados
  ✓ PDF importado: tipo pdf, privado
  ✓ SVG: tipo gráfico y nunca público
  ✓ SVG: publicar rechazado
  ✓ Ejecutable rechazado
  ✓ Sin archivo no se crea recurso
  ✓ Carga múltiple: 2 creados, 1 error por archivo
  ✓ Carga múltiple respeta carpeta destino
  ✓ Archivo no subido por HTTP rechazado
  ✓ Sin archivos → 400

4. Búsqueda, filtros y orden
  ✓ Búsqueda por nombre
  ✓ Búsqueda por etiqueta
  ✓ Filtro por carpeta (sin incluir subcarpetas)
  ✓ Filtro por colección
  ✓ Filtro por categoría
  ✓ Filtro por tipo
  ✓ Filtro por cliente
  ✓ Orden por nombre
  ✓ Paginación desde servidor
  ✓ Estadísticas por tipo y espacio usado

5. Edición, renombrar, archivar, acciones masivas
  ✓ Renombrar recurso
  ✓ Metadatos técnicos no editables
  ✓ Nombre sincronizado con el Media Manager
  ✓ Carpeta inexistente rechazada
  ✓ Dejar privado mueve el archivo a almacenamiento protegido
  ✓ Publicar devuelve URL directa y miniatura
  ✓ Mover en lote
  ✓ Agregar a colección en lote
  ✓ Archivar en lote (ocultos por defecto)
  ✓ Restaurar en lote
  ✓ Acción masiva inválida → 400

6. Uso desde otros módulos y dependencias
  ✓ Registrar uso (testmod#900 usa el recurso)
  ✓ Uso idempotente
  ✓ sync_usage asigna conjunto exacto
  ✓ sync_usage libera los no usados
  ✓ Dónde se usa (hidratado por el módulo)
  ✓ Uso por REST desde otro módulo
  ✓ Uso por REST con módulo inválido → 403
  ✓ Servicio get(): URL, miniatura, dimensiones
  ✓ Servicio path(): archivo local para exportaciones
  ✓ Eliminar con dependencias → 409 con detalle
  ✓ Recurso intacto tras 409

7. Duplicar referencias y eliminación
  ✓ Duplicar referencia (mismo archivo)
  ✓ Referencias visibles en la ficha
  ✓ Eliminar referencia conserva el archivo compartido
  ✓ Eliminar con confirmación explícita (force)
  ✓ Archivo físico y miniatura eliminados
  ✓ Relaciones de uso limpiadas
  ✓ Auditoría de eliminación con dependencias

8. Eliminar carpetas y permisos
  ✓ Eliminar carpeta: subcarpetas suben de nivel
  ✓ Eliminar carpeta nunca borra recursos
  ✓ Eliminar colección la quita de los recursos
  ✓ Suscriptor → 403
  ✓ Developer puede listar y subir
  ✓ Sin capacidad de eliminar → 403
  ✓ Indicador global "Recursos disponibles"

Resultado: 75 correctas, 0 fallidas
```
