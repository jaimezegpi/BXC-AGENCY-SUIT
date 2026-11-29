# BXC Agency ASSETS 1.0.1

Biblioteca central de recursos digitales reutilizables por todos los módulos. Módulo de **BXC Agency Suite**; requiere BXC Agency Core.

## Requisitos
- BXC Agency Core **1.1.0** o superior activo.
- WordPress 6.4+ · PHP 8.1+ (GD o Imagick para miniaturas)

## Instalación
1. Instalar y activar primero **BXC Agency Core 1.1.0**.
2. Plugins → Añadir nuevo → Subir plugin → `bxc-agency-assets-1.0.0.zip` → Activar.
3. Abrir `/bxc-agency/assets`. Las capacidades (`bxc_assets_view`, `bxc_assets_edit`, `bxc_assets_delete`) se conceden a los roles Administrador y Developer. Otros usuarios: rol Developer, o asignar esas capacidades con un gestor de roles; el acceso a la suite se controla en *Configuración → Acceso de usuarios*.

## Actualización
Desde GitHub con BXC Agency Core 1.4.0 o superior (*Escritorio > Actualizaciones*, admite actualizaciones automáticas). Manual: subir el ZIP nuevo y aceptar *Reemplazar la versión actual*. Los datos se conservan; la versión instalada queda en la opción `bxc_assets_version`.

## Desinstalación
Desactivar no borra datos. Al **borrar** el plugin, los datos solo se eliminan si la opción `bxc_assets_delete_data` vale `1` (`wp option update bxc_assets_delete_data 1`).

## Funciones
- Recursos (CPT `bxc_asset`) sobre el Media Manager del Core: tipos imagen, foto, logotipo, PDF, Office, video, audio, ZIP, gráfico, plantilla, descargable.
- Carpetas, colecciones y categorías; etiquetas, proyecto, cliente, campaña y responsable.
- Carga múltiple con arrastrar y soltar, miniaturas automáticas, vista galería/lista, acciones masivas.
- Compartido público opcional (URL pública para emailings); privado por defecto para documentos.
- **Trazabilidad de uso**: cada módulo registra dónde usa un recurso; eliminar un recurso en uso exige confirmación (409).
- Selector de recursos para otros módulos (`BXC.pickAsset`).

## API REST (`bxc/v1`)
Rutas estándar `/assets/items` (listar, crear, ver, editar, eliminar, duplicar, enlace público, historial): ver `docs/REST.md` del Core.

| Método | Ruta | Capacidad |
|---|---|---|
| POST | `/assets/upload` | edit |
| GET | `/assets/items/{id}/usage` | view |
| POST | `/assets/items/{id}/use` | edit |
| POST | `/assets/bulk` | edit |
| GET | `/assets/stats` | view |
| GET · POST · PUT · DELETE | `/assets/{folders|collections|categories}[/{id}]` | view / edit |

## Pruebas
`wp eval-file wp-content/plugins/bxc-agency-assets/tests/integration.php` (usuario administrador `admin`; crea datos de prueba con sufijo aleatorio). Las secciones que dependen de otros módulos (CAMPAIGNS, ASSETS) asumen que están activos. Resultado de esta versión: `tests/RESULTS.md`.

## Limitaciones conocidas
- Sin edición de imágenes (recorte/rotación) en esta versión.
