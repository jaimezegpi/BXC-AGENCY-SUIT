# BXC DATA-LINK 1.1.0

Conector para sitios de clientes: recoge tráfico (sin cookies), formularios de Contact Form 7 y actividad administrativa, y los entrega de forma segura a **BXC Agency DATA-VIEWER**.

## Requisitos
- WordPress 6.4+ · PHP 7.4+ (OpenSSL) · MySQL 5.7+/MariaDB 10.3+
- **HTTPS** en el sitio (obligatorio para la API).
- Contact Form 7 (opcional, para formularios).
- No requiere BXC Agency Core.

## Instalación
1. En el sitio del cliente: Plugins → Añadir nuevo → Subir plugin → `bxc-agency-datalink-1.0.0.zip` → Activar.
2. Ajustes → BXC DATA-LINK → *Generar KEYPASS*. Copiarla (se muestra una sola vez) junto con el **identificador de instalación**.
3. Opcional: campos adicionales de formulario autorizados, lista de IP permitidas, retención, exclusión de usuarios conectados.
4. En la suite: *Datos de clientes* → *Conectar sitio* → URL, identificador y KEYPASS → *Probar conexión* → *Conectar sitio*.

## Actualización
**Desde 1.1.0, desde GitHub:** aparece en *Escritorio > Actualizaciones* cuando se publica una versión nueva; admite actualizaciones automáticas. No necesita el Core (trae su propio actualizador). Repositorio privado: `define( 'BXC_GITHUB_TOKEN', '…' );` en wp-config.php del sitio cliente.

Manual: subir el ZIP nuevo y aceptar *Reemplazar la versión actual*. Migraciones automáticas (`bxc_dl_db_version`); credenciales y datos se conservan.

## Desinstalación
Desactivar detiene la recolección y el mantenimiento. **Borrar** el plugin elimina tablas `bxc_dl_*`, opciones, credenciales, transitorios y tareas programadas.

## Funciones
- Plugin **independiente** (no requiere la suite) que se instala en el sitio del cliente y expone sus datos a DATA-VIEWER.
- **Tráfico sin cookies**: script ligero (`sendBeacon`), huella diaria anónima (hash con sal del sitio), sesión por pestaña, sin IP ni agente guardados, solo la ruta de la página (sin parámetros). Respeta Do Not Track y Global Privacy Control; excluye bots, navegadores automatizados y, opcionalmente, usuarios conectados. Visitas, sesiones, páginas vistas, páginas, referentes y campañas UTM por día.
- **Formularios de Contact Form 7**: envíos correctos y fallidos, formulario, página, referente y UTM (campo oculto `_bxc_dl` con la atribución de la visita). Información adicional solo de campos autorizados, nunca campos sensibles (contraseñas, tarjetas, RUT…), cifrada (AES-256-GCM) y conservada solo en los 10 registros más recientes.
- **Actividad administrativa**: inicios y cierres de sesión, intentos fallidos, acceso al escritorio, publicación/modificación/papelera/eliminación de contenido, plugins y temas (instalación, actualización, activación), actualizaciones de WordPress, opciones clave (valor anterior y nuevo, salvo privadas), usuarios y roles.
- **API firmada** `bxc-datalink/v1` (`ping`, `traffic`, `forms`, `activity`, `report`): HMAC-SHA256 sobre método, ruta, consulta, marca de tiempo (±5 min), nonce de un solo uso y cuerpo; respuestas firmadas; HTTPS obligatorio; lista de IP opcional; límite por minuto; bloqueo de la IP tras 10 fallos; registro de conexiones; mensajes de error genéricos.
- **KEYPASS** `bxcdl_<kid>_<secreto>` (256 bits) mostrada una sola vez; secreto cifrado en la base; rotación con período de gracia (0–168 h) y revocación inmediata.
- Ajustes → BXC DATA-LINK: identificador, URL de la API, credenciales, estadísticas de 30 días, registro de conexiones, recolección, privacidad y retención (formularios 395 d, actividad 180 d, tráfico 760 d por defecto; mantenimiento diario).

## API (`/wp-json/bxc-datalink/v1` o `?rest_route=/bxc-datalink/v1/…`)
| Método | Ruta | Acceso |
|---|---|---|
| POST | `/collect` | público (siempre 204, máx. 4 KB, 120/min por IP) |
| GET | `/ping` | firmado |
| GET | `/traffic?from&to` (máx. 400 días) | firmado |
| GET | `/forms?since_id&limit` · `/activity?since_id&limit` | firmado |
| GET | `/report?from&to` | firmado |

Cabeceras: `X-BXC-Site`, `X-BXC-Key` (kid), `X-BXC-Timestamp`, `X-BXC-Nonce`, `X-BXC-Signature` = `hex(HMAC-SHA256(secreto, "MÉTODO\nRUTA\nQUERY_ORDENADA\nTS\nNONCE\nsha256(cuerpo)"))`. Respuesta: `{payload, timestamp, signature = HMAC(secreto, nonce\nts\npayload)}`.

## Pruebas
`wp eval-file wp-content/plugins/bxc-agency-datalink/tests/integration.php` en el sitio cliente (usuario `admin`). Respalda y restaura tablas, opciones y credenciales. Resultado: `tests/RESULTS.md`.

## Limitaciones conocidas
- Solo Contact Form 7 como fuente de formularios. Integración probada con objetos simulados de CF7 (descarga de CF7 bloqueada en el entorno de pruebas): conviene una prueba manual con CF7 real antes de producción.
- El tráfico con bloqueadores de scripts o JavaScript desactivado no se registra.
- La huella diaria cuenta como visitante distinto a la misma persona en dos dispositivos o tras cambiar de red.
- Sitios detrás de proxy/CDN: para que la lista de IP y el bloqueo usen la IP real, definir el filtro `bxc_datalink_client_ip`.
- HTTP sin cifrar solo con `BXC_DATALINK_ALLOW_HTTP` o el filtro `bxc_datalink_allow_insecure` (pruebas).
