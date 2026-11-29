# BXC Agency EMMS 1.0.1

Generador profesional de emailings con editor visual y HTML compatible con Outlook, Gmail y móviles. Módulo de **BXC Agency Suite**; requiere BXC Agency Core.

## Requisitos
- BXC Agency Core **1.1.0** o superior activo.
- WordPress 6.4+ · PHP 8.1+ (extensiones GD y Zip)

## Instalación
1. Instalar y activar primero **BXC Agency Core 1.1.0**.
2. Plugins → Añadir nuevo → Subir plugin → `bxc-agency-emms-1.0.0.zip` → Activar.
3. Abrir `/bxc-agency/emms`. Las capacidades (`bxc_emms_view`, `bxc_emms_edit`, `bxc_emms_delete`) se conceden a los roles Administrador y Developer. Otros usuarios: rol Developer, o asignar esas capacidades con un gestor de roles; el acceso a la suite se controla en *Configuración → Acceso de usuarios*.

## Actualización
Desde GitHub con BXC Agency Core 1.4.0 o superior (*Escritorio > Actualizaciones*, admite actualizaciones automáticas). Manual: subir el ZIP nuevo y aceptar *Reemplazar la versión actual*. Los datos se conservan; la versión instalada queda en la opción `bxc_emms_version`.

## Desinstalación
Desactivar no borra datos. Al **borrar** el plugin, los datos solo se eliminan si la opción `bxc_emms_delete_data` vale `1` (`wp option update bxc_emms_delete_data 1`).

## Funciones
- Emailings (CPT `bxc_emailing`): asunto, preheader, URL general con UTM (herencia de campaña), estados borrador → revisión → aprobado → programado → enviado → archivado.
- **Editor visual**: filas de 1 a 4 columnas (6 distribuciones), bloques texto enriquecido, imagen, botón, separador y espacio; árbol de estructura con subir/bajar/duplicar/eliminar; selección haciendo clic en la vista previa; vista escritorio/móvil; Ctrl+S.
- Plantillas iniciales: en blanco, boletín, promoción. Acción "Crear emailing" desde campañas.
- **HTML de correo**: tablas con anchos explícitos, XHTML, condicionales MSO, botón VML (Outlook), media query responsive (apilado de columnas, imágenes fluidas, ocultar en móvil), preheader oculto, estilos en línea.
- Enlaces: vacíos → URL general; propios → reciben las UTM del emailing; `utm_content` por elemento; `mailto:`/`tel:` sin UTM; destinos no admitidos se anulan.
- **Validación automática**: HTML bien formado, UTF-8, CSS no compatible, scripts/eventos, `<div>`, tablas sin ancho, imágenes (absolutas, https, alt, width), enlaces, tamaño (> 102 KB recorte de Gmail), proporción texto/imagen, asunto y preheader, ancho.
- Miniatura automática (PNG esquemático) al cambiar el diseño.
- Exportación: HTML y ZIP (`index.html` con imágenes locales `images/`, `index-online.html` con URLs absolutas, `LEEME.txt`). Vista pública revocable.

## API REST (`bxc/v1`)
Rutas estándar `/emms/items` (listar, crear, ver, editar, eliminar, duplicar, enlace público, historial): ver `docs/REST.md` del Core.

| Método | Ruta | Capacidad |
|---|---|---|
| POST | `/emms/render` (vista previa en vivo, 240/min) | edit |
| GET | `/emms/stats` | view |
| GET | `/emms/items/{id}/html[?download=1]` | view |
| GET | `/emms/items/{id}/zip` · `/thumbnail` | view |
| POST | `/emms/items/{id}/validate` | edit |

## Pruebas
`wp eval-file wp-content/plugins/bxc-agency-emms/tests/integration.php` (usuario administrador `admin`; crea datos de prueba con sufijo aleatorio). Las secciones que dependen de otros módulos (CAMPAIGNS, ASSETS) asumen que están activos. Resultado de esta versión: `tests/RESULTS.md`.

## Limitaciones conocidas
- No envía correos: exporta HTML/ZIP para la plataforma de envío (Mailchimp, Brevo, etc.).
- Las imágenes deben estar en un servidor público (recurso de ASSETS compartido o URL https); el validador avisa si no.
- Sin pruebas en clientes reales (Litmus/Email on Acid); la compatibilidad se basa en técnicas estándar verificadas por el validador.
- La miniatura es esquemática (no captura del render).
