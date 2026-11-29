# BXC Agency QR-CARD 1.0.1

Tarjetas digitales de presentación con QR vCard y página pública personal. Módulo de **BXC Agency Suite**; requiere BXC Agency Core.

## Requisitos
- BXC Agency Core **1.1.0** o superior activo.
- WordPress 6.4+ · PHP 8.1+ (extensión GD)

## Instalación
1. Instalar y activar primero **BXC Agency Core 1.1.0** y **BXC Agency QR**.
2. Plugins → Añadir nuevo → Subir plugin → `bxc-agency-qr-card-1.0.0.zip` → Activar.
3. Abrir `/bxc-agency/qrcard`. Las capacidades (`bxc_qrcard_view`, `bxc_qrcard_edit`, `bxc_qrcard_delete`) se conceden a los roles Administrador y Developer. Otros usuarios: rol Developer, o asignar esas capacidades con un gestor de roles; el acceso a la suite se controla en *Configuración → Acceso de usuarios*.

## Actualización
Desde GitHub con BXC Agency Core 1.4.0 o superior (*Escritorio > Actualizaciones*, admite actualizaciones automáticas). Manual: subir el ZIP nuevo y aceptar *Reemplazar la versión actual*. Los datos se conservan; la versión instalada queda en la opción `bxc_qrcard_version`.

## Desinstalación
Desactivar no borra datos. Al **borrar** el plugin, los datos solo se eliminan si la opción `bxc_qrcard_delete_data` vale `1` (`wp option update bxc_qrcard_delete_data 1`).

## Funciones
- Tarjetas (CPT `bxc_qrcard`): nombre, cargo, empresa, teléfonos, email, web, dirección, redes (WhatsApp → `wa.me`), descripción, foto y logotipo (ASSETS o propio).
- QR con **vCard 3.0 completa**: se guarda en contactos sin conexión a internet.
- Página pública personal sin JavaScript, CSP estricta, 4 diseños y color de acento; botones llamar, email, web, "Agregar a contactos", compartir por WhatsApp/email.
- Descargas SVG, PNG, VCF (con foto) y ZIP (QR, VCF, foto, logotipo, información).
- Validación del QR por decodificación (usa el motor de BXC QR).

## API REST (`bxc/v1`)
Rutas estándar `/qrcard/items` (listar, crear, ver, editar, eliminar, duplicar, enlace público, historial): ver `docs/REST.md` del Core.

| Método | Ruta | Capacidad |
|---|---|---|
| POST | `/qrcard/preview` | edit |
| POST | `/qrcard/image` | edit |
| GET | `/qrcard/items/{id}/download?format=svg|png|vcf` | view |
| GET | `/qrcard/items/{id}/zip` | view |
| POST | `/qrcard/items/{id}/validate` | edit |

## Pruebas
`wp eval-file wp-content/plugins/bxc-agency-qr-card/tests/integration.php` (usuario administrador `admin`; crea datos de prueba con sufijo aleatorio). Las secciones que dependen de otros módulos (CAMPAIGNS, ASSETS) asumen que están activos. Resultado de esta versión: `tests/RESULTS.md`.

## Limitaciones conocidas
- Con todos los datos, el QR vCard es denso (versión 15–16): imprimir a 3 cm o más.
- Requiere BXC QR activo; sin él, el módulo queda inactivo con aviso.
