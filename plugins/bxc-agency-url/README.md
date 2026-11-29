# BXC Agency URL 1.0.1

Generador de URLs marcadas con UTM. Módulo de **BXC Agency Suite**; requiere BXC Agency Core.

## Requisitos
- BXC Agency Core **1.1.0** o superior activo.
- WordPress 6.4+ · PHP 8.1+

## Instalación
1. Instalar y activar primero **BXC Agency Core 1.1.0**.
2. Plugins → Añadir nuevo → Subir plugin → `bxc-agency-url-1.0.0.zip` → Activar.
3. Abrir `/bxc-agency/url`. Las capacidades (`bxc_url_view`, `bxc_url_edit`, `bxc_url_delete`) se conceden a los roles Administrador y Developer. Otros usuarios: rol Developer, o asignar esas capacidades con un gestor de roles; el acceso a la suite se controla en *Configuración → Acceso de usuarios*.

## Actualización
Desde GitHub con BXC Agency Core 1.4.0 o superior (*Escritorio > Actualizaciones*, admite actualizaciones automáticas). Manual: subir el ZIP nuevo y aceptar *Reemplazar la versión actual*. Los datos se conservan; la versión instalada queda en la opción `bxc_url_version`.

## Desinstalación
Desactivar no borra datos. Al **borrar** el plugin, los datos solo se eliminan si la opción `bxc_url_delete_data` vale `1` (`wp option update bxc_url_delete_data 1`).

## Funciones
- URLs (CPT `bxc_url`): URL original, UTM, parámetros personalizados, herencia de UTM de campaña, URL final calculada.
- Normalización de valores UTM y advertencias (falta `utm_source`, longitud, duplicados).
- Verificación de destino con protección SSRF (bloquea loopback, redes privadas, localhost); estados alcanzable / redirige / error / no verificable.
- Historial, duplicado, filtros por estado de verificación y campaña; copia rápida.
- Acción "Generar QR" (si QR está activo). Cambios en la URL actualizan los QR vinculados.

## API REST (`bxc/v1`)
Rutas estándar `/url/items` (listar, crear, ver, editar, eliminar, duplicar, enlace público, historial): ver `docs/REST.md` del Core.

| Método | Ruta | Capacidad |
|---|---|---|
| POST | `/url/items/{id}/check` | edit |
| GET | `/url/stats` | view |

## Pruebas
`wp eval-file wp-content/plugins/bxc-agency-url/tests/integration.php` (usuario administrador `admin`; crea datos de prueba con sufijo aleatorio). Las secciones que dependen de otros módulos (CAMPAIGNS, ASSETS) asumen que están activos. Resultado de esta versión: `tests/RESULTS.md`.

## Limitaciones conocidas
- La verificación hace una petición HEAD/GET desde el servidor: destinos que bloquean bots pueden aparecer como error.
