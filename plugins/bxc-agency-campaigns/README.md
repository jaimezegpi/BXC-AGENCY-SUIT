# BXC Agency CAMPAIGNS 1.0.1

Administrador central de campañas: el eje que agrupa URLs, QR, emailings, recursos y tareas de una misma acción de marketing. Módulo de **BXC Agency Suite**; requiere BXC Agency Core.

## Requisitos
- BXC Agency Core **1.1.0** o superior activo.
- WordPress 6.4+ · PHP 8.1+

## Instalación
1. Instalar y activar primero **BXC Agency Core 1.1.0**.
2. Plugins → Añadir nuevo → Subir plugin → `bxc-agency-campaigns-1.0.0.zip` → Activar.
3. Abrir `/bxc-agency/campaigns`. Las capacidades (`bxc_campaigns_view`, `bxc_campaigns_edit`, `bxc_campaigns_delete`) se conceden a los roles Administrador y Developer. Otros usuarios: rol Developer, o asignar esas capacidades con un gestor de roles; el acceso a la suite se controla en *Configuración → Acceso de usuarios*.

## Actualización
Desde GitHub con BXC Agency Core 1.4.0 o superior (*Escritorio > Actualizaciones*, admite actualizaciones automáticas). Manual: subir el ZIP nuevo y aceptar *Reemplazar la versión actual*. Los datos se conservan; la versión instalada queda en la opción `bxc_campaigns_version`.

## Desinstalación
Desactivar no borra datos. Al **borrar** el plugin, los datos solo se eliminan si la opción `bxc_campaigns_delete_data` vale `1` (`wp option update bxc_campaigns_delete_data 1`).

## Funciones
- Campañas (CPT `bxc_campaign`): nombre, código, cliente, objetivos, fechas, presupuesto, responsable, etiquetas, notas y estados (planificada, en preparación, activa, pausada, finalizada, archivada).
- **UTM por defecto** de la campaña: URL, QR y EMMS las heredan (los valores propios prevalecen).
- Panel de campaña: recursos vinculados agrupados por módulo, avance de tareas, línea de tiempo y actividad.
- Vínculos manuales con registros de cualquier módulo activo (`/links`).
- Listado con filtros por estado, cliente y fechas; duplicado, archivo e historial.

## API REST (`bxc/v1`)
Rutas estándar `/campaigns/items` (listar, crear, ver, editar, eliminar, duplicar, enlace público, historial): ver `docs/REST.md` del Core.

| Método | Ruta | Capacidad |
|---|---|---|
| GET | `/campaigns/items/{id}/dashboard` | view |
| POST · DELETE | `/campaigns/items/{id}/links[/{rel}]` | edit |
| GET | `/campaigns/items/{id}/utm` | view |

## Pruebas
`wp eval-file wp-content/plugins/bxc-agency-campaigns/tests/integration.php` (usuario administrador `admin`; crea datos de prueba con sufijo aleatorio). Las secciones que dependen de otros módulos (CAMPAIGNS, ASSETS) asumen que están activos. Resultado de esta versión: `tests/RESULTS.md`.

## Limitaciones conocidas
- Cambiar las UTM por defecto no regenera automáticamente las URLs/QR/emailings ya guardados: se aplican al volver a guardarlos.
