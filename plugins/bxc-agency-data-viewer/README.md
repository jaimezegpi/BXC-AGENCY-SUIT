# BXC Agency DATA-VIEWER 1.0.2

Centro de análisis de los datos de los sitios de clientes conectados con BXC DATA-LINK. Módulo de **BXC Agency Suite**; requiere BXC Agency Core.

## Requisitos
- BXC Agency Core **1.2.0** o superior activo.
- WordPress 6.4+ · PHP 8.1+ (libsodium, cURL)

## Instalación
1. Actualizar **BXC Agency Core a 1.2.0** (subir `bxc-agency-core-1.2.0.zip` → *Reemplazar la versión actual*).
2. Plugins → Añadir nuevo → Subir plugin → `bxc-agency-data-viewer-1.0.0.zip` → Activar.
3. Abrir `/bxc-agency/dataviewer`. Las capacidades (`bxc_dataviewer_view`, `bxc_dataviewer_edit`, `bxc_dataviewer_delete`, `bxc_dataviewer_personal`) se conceden a los roles Administrador y Developer; el acceso a la suite se controla en *Configuración → Acceso de usuarios*.

## Actualización
Desde GitHub con BXC Agency Core 1.4.0 o superior (*Escritorio > Actualizaciones*, admite actualizaciones automáticas). Manual: subir el ZIP nuevo y aceptar *Reemplazar la versión actual*. Los datos se conservan; versión instalada en `bxc_dataviewer_version`, esquema en `bxc_dataviewer_db_version` (migraciones automáticas con `dbDelta`).

## Desinstalación
Desactivar no borra datos. Al **borrar** el plugin, los datos solo se eliminan si `bxc_dataviewer_delete_data` vale `1` (`wp option update bxc_dataviewer_delete_data 1`).

## Funciones
- Conexiones (CPT `bxc_dlsite`) con sitios que tienen **BXC DATA-LINK**: nombre, URL (HTTPS), identificador de instalación, KEYPASS, cliente, campaña, estado (activa, desactivada, archivada), etiquetas y observaciones.
- KEYPASS cifrada con libsodium; nunca se devuelve por la API ni se registra (solo una pista `bxcdl_<kid>_••••`). Editar sin indicarla la conserva. Revocación local que conserva los datos.
- Consultas firmadas HMAC-SHA256 (nonce, marca de tiempo) y respuestas firmadas por el sitio: una respuesta alterada se descarta.
- Sincronización horaria e incremental (caché local): tráfico de los últimos días reemplazado en bloque, formularios y actividad por cursor con clave única (sin duplicados). Inicial: 90 días. Bloqueo por sitio, historial de sincronizaciones, reintentos con espera creciente en errores transitorios, aviso al 3.er fallo (inmediato si las credenciales son rechazadas) y aviso de restablecimiento.
- Panel general: período (7/30/90 días, 12 meses o personalizado), indicadores con variación respecto al período anterior, tráfico consolidado, formularios por día, tabla de sitios con estado y mini serie, campañas, alertas y últimas sincronizaciones.
- Informe por sitio: formularios y conversiones (por día, campaña, referente y formulario; últimos 10 con información adicional), tráfico (visitas, sesiones, páginas vistas, comparación con el período anterior, páginas, referentes, campañas), actividad administrativa (usuarios, inicios de sesión, cambios, cambios críticos) y sincronización.
- Datos personales (información adicional de los últimos 10 formularios) solo con la capacidad `bxc_dataviewer_personal`; cifrados en la caché.
- Tarea de optimización en TASKS desde el informe (cliente, campaña, período y origen).
- Indicador global "Formularios (30 d)" en el dashboard del Core.

## API REST (`bxc/v1`)
Rutas estándar `/dataviewer/items` (listar, crear, ver, editar, eliminar, duplicar, historial): ver `docs/REST.md` del Core.

| Método | Ruta | Capacidad |
|---|---|---|
| GET | `/dataviewer/overview?from&to&client_id` | view |
| POST | `/dataviewer/test` (sin guardar; con `id` usa la KEYPASS guardada) | edit |
| POST | `/dataviewer/items/{id}/test` · `/sync` · `/revoke` · `/task` | edit |
| GET | `/dataviewer/items/{id}/report?from&to` · `/syncs` | view |

## Pruebas
`wp eval-file wp-content/plugins/bxc-agency-data-viewer/tests/integration.php` (usuario `admin`). Requiere un sitio con DATA-LINK accesible: variables `BXC_DL_URL`, `BXC_DL_UID` y `BXC_DL_KEYPASS`. Resultado de esta versión: `tests/RESULTS.md`.

## Limitaciones conocidas
- Los informes muestran la caché local: los datos tienen hasta 1 hora de antigüedad (o sincronización manual).
- El tráfico es propio de DATA-LINK (sin cookies, sin muestreo de terceros); no es comparable 1:1 con Google Analytics.
- Contact Form 7 es el único proveedor de formularios en esta versión. La integración con CF7 se probó con objetos simulados (descarga de CF7 bloqueada en el entorno de pruebas).
- HTTP sin cifrar solo con el filtro `bxc_dataviewer_allow_http` (entornos de prueba).
