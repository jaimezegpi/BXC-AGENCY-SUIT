# BXC Agency QR 1.0.1

Generador de códigos QR con estilos, logotipo y validación automática por decodificación. Módulo de **BXC Agency Suite**; requiere BXC Agency Core.

## Requisitos
- BXC Agency Core **1.1.0** o superior activo.
- WordPress 6.4+ · PHP 8.1+ (extensión GD)

## Instalación
1. Instalar y activar primero **BXC Agency Core 1.1.0**.
2. Plugins → Añadir nuevo → Subir plugin → `bxc-agency-qr-1.0.0.zip` → Activar.
3. Abrir `/bxc-agency/qr`. Las capacidades (`bxc_qr_view`, `bxc_qr_edit`, `bxc_qr_delete`) se conceden a los roles Administrador y Developer. Otros usuarios: rol Developer, o asignar esas capacidades con un gestor de roles; el acceso a la suite se controla en *Configuración → Acceso de usuarios*.

## Actualización
Desde GitHub con BXC Agency Core 1.4.0 o superior (*Escritorio > Actualizaciones*, admite actualizaciones automáticas). Manual: subir el ZIP nuevo y aceptar *Reemplazar la versión actual*. Los datos se conservan; la versión instalada queda en la opción `bxc_qr_version`.

## Desinstalación
Desactivar no borra datos. Al **borrar** el plugin, los datos solo se eliminan si la opción `bxc_qr_delete_data` vale `1` (`wp option update bxc_qr_delete_data 1`).

## Funciones
- Contenidos: URL (con UTM y herencia de campaña), URL marcada del módulo URL, texto, email, teléfono, SMS, Wi-Fi.
- Estilo: módulos cuadrados/redondeados/puntos/clásicos, ojos, colores, degradado lineal/radial, margen, logotipo (ASSETS o propio, PNG/JPG/WebP ≤ 2 MB). Con logotipo se fuerza corrección H.
- **Validación en cada guardado**: contraste, colores invertidos, fondo transparente, densidad y decodificación real del PNG (estados válido / advertencia / inválido).
- Exportación SVG, PNG (128–2048 px) y ZIP (SVG, PNG, información, URL de destino, configuración JSON).
- Vista previa pública revocable (`/bxc-agency/p/qr/{token}`), vista previa en vivo en el editor.
- QR vinculado a una URL marcada se regenera al cambiarla y avisa al autor; si la URL se elimina, pasa a URL directa.

## API REST (`bxc/v1`)
Rutas estándar `/qr/items` (listar, crear, ver, editar, eliminar, duplicar, enlace público, historial): ver `docs/REST.md` del Core.

| Método | Ruta | Capacidad |
|---|---|---|
| POST | `/qr/preview` | edit |
| POST | `/qr/logo` | edit |
| GET | `/qr/stats` | view |
| GET | `/qr/items/{id}/image?format=svg|png&size=&download=` | view |
| GET | `/qr/items/{id}/zip` | view |
| POST | `/qr/items/{id}/validate` | edit |

## Pruebas
`wp eval-file wp-content/plugins/bxc-agency-qr/tests/integration.php` (usuario administrador `admin`; crea datos de prueba con sufijo aleatorio). Las secciones que dependen de otros módulos (CAMPAIGNS, ASSETS) asumen que están activos. Resultado de esta versión: `tests/RESULTS.md`.

## Limitaciones conocidas
- El logotipo SVG no se admite (riesgo de scripts y peor lectura); usar PNG/JPG/WebP.
- Contenidos muy largos (> versión 25) generan advertencia de densidad.
## Librerías de terceros
- **chillerlan/php-qrcode 5.0.5** — MIT / Apache-2.0 — `lib/php-qrcode/` (licencias y NOTICE incluidos).
- **chillerlan/php-settings-container 3.3.0** — MIT — `lib/php-settings-container/`.

Modificación: el espacio de nombres se prefijó a `BXC\Vendor\chillerlan\…` para evitar conflictos con otros plugins que incluyan la misma librería. El código no se alteró en otros aspectos.
