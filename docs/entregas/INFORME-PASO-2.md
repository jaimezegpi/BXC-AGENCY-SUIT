# BXC Agency Suite — Entrega paso 2

Fecha: 2026-11-29

## Paquetes

| ZIP | Versión | Requiere |
|---|---|---|
| `bxc-agency-core-1.1.0.zip` | 1.1.0 (actualiza 1.0.0) | — |
| `bxc-agency-campaigns-1.0.0.zip` | 1.0.0 | Core 1.1.0 |
| `bxc-agency-assets-1.0.0.zip` | 1.0.0 | Core 1.1.0 |
| `bxc-agency-tasks-1.0.0.zip` | 1.0.0 | Core 1.1.0 |
| `bxc-agency-url-1.0.0.zip` | 1.0.0 | Core 1.1.0 |
| `bxc-agency-qr-1.0.0.zip` | 1.0.0 | Core 1.1.0 |
| `bxc-agency-qr-card-1.0.0.zip` | 1.0.0 | Core 1.1.0 + QR |
| `bxc-agency-emms-1.0.0.zip` | 1.0.0 | Core 1.1.0 |

Código fuente: `src/`. Cada plugin incluye `README.md` (instalación, actualización, desinstalación, REST, limitaciones), `CHANGELOG.md`, `readme.txt`, `tests/integration.php` y `tests/RESULTS.md`.

## Instalación / actualización
1. Actualizar el Core: subir `bxc-agency-core-1.1.0.zip` → *Reemplazar la versión actual*. Sin migraciones de datos.
2. Instalar y activar los módulos que se usen. Orden recomendado: CAMPAIGNS, ASSETS, TASKS, URL, QR, QR-CARD, EMMS. QR-CARD exige QR activo (WordPress bloquea la activación si falta).
3. Cada módulo aparece en `/bxc-agency` en su grupo del menú.
4. Los módulos son independientes: sin CAMPAIGNS no hay herencia de UTM; sin ASSETS se usan URLs o archivos propios.

## Pruebas
Instalación limpia (WP 6.8.3, PHP 8.3.6, MariaDB 10.11): Core 1.0.0 desde ZIP → 1.1.0 → 7 módulos desde ZIP. Dos ejecuciones seguidas, resultados idénticos.

| Suite | Resultado |
|---|---|
| Core | 146/146 |
| CAMPAIGNS | 50/50 |
| ASSETS | 75/75 |
| TASKS | 90/90 |
| URL | 40/40 |
| QR | 87/87 |
| QR-CARD | 55/55 |
| EMMS | 81/81 |
| Cruzadas (todos activos) | 26/26 |
| Cruzadas (sin ASSETS) | 27/27 |
| **Total** | **677/677** |

Interfaz verificada con navegador (Playwright): listados, editores, fichas, vistas públicas, escritorio y móvil, sin errores de JavaScript. Capturas en `capturas-paso-2/`. Detalle: `src/bxc-agency-core/docs/TEST-RESULTS.md`.

Cubren: CRUD y permisos (sin acceso / solo lectura / edición), herencia de UTM de campaña, validaciones, protección SSRF, decodificación real de QR, vCard, HTML de email (MSO, VML, responsive, sin CSS incompatible), ZIP sin recorridos de directorio, enlaces públicos y revocación por HTTP, uso de recursos entre módulos, eliminación con dependencias, eventos URL→QR, degradación sin ASSETS.

## Corregido durante la integración
- TASKS: adjuntos sin ASSETS no se listaban (lectura errónea de relaciones).
- QR: la métrica del indicador global "QR generados" usaba otra clave y mostraba 0.
- EMMS: enlaces con protocolo no admitido (p. ej. `javascript:`) se convertían en `http://…`; ahora se anulan.
- Core: miniaturas de listados agotaban el límite de peticiones; ahora usan un cubo propio.

## Limitaciones conocidas
- EMMS no envía correos: exporta HTML/ZIP para la plataforma de envío. Compatibilidad validada por reglas, no en clientes reales (Litmus/Email on Acid). Miniatura esquemática.
- Imágenes externas no se pudieron descargar en el entorno de prueba (sin internet): probadas solo con imágenes locales.
- QR-CARD con todos los datos genera QR densos (versión 15–16): imprimir ≥ 3 cm.
- Cambiar las UTM por defecto de una campaña no regenera URLs/QR/emailings ya guardados (se aplican al volver a guardarlos).
- Calendario de TASKS: nombres de días según el idioma del navegador. Sin tareas recurrentes.
- Las pruebas de URL, QR y EMMS incluyen casos de herencia de campaña: con CAMPAIGNS desactivado esos casos fallan (2–4 por suite); el resto funciona.
- Traducciones: interfaz solo en español.

## Siguiente: paso 3
TIMEUP, DATA-LINK, DATA-VIEWER. Pendiente de aprobación.
