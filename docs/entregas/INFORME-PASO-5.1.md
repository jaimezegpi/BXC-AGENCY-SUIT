# BXC Agency Suite — Entrega paso 5.1: STATS independiente

Fecha: 2026-11-30

## Paquete
| ZIP | Versión | Requiere | Cambio |
|---|---|---|---|
| `bxc-agency-stats-2.1.2.zip` | 2.1.2 | Nada (opcional: Core 1.3.0+) | Funciona sin BXC Agency Core; con el Core se integra en la suite como en 2.0.0 |

Sin cambios de código en el Core ni en otros módulos. Documentación actualizada: `README.md` de la suite y `bxc-agency-core/docs/HOOKS.md`.

## Qué cambia
- **Dos modos, detectados en cada carga**: con Core 1.3.0+ activo, módulo de la suite (sin cambios funcionales respecto a 2.0.0); sin Core (o con uno anterior), plugin independiente.
- **Modo independiente**: panel como página normal del escritorio de WordPress (Escritorio → *Estadísticas*, con el menú y la barra de WordPress intactos y estilos aislados que no alteran su diseño), con la misma interfaz (copia del framework Front-End del Core 1.3.0 en `assets/app/`), menú *Estadísticas* en el escritorio, REST en `bxc/v1`, tareas por WP-Cron, capacidades concedidas a administradores, avisos por correo (caídas de tráfico, envíos fallidos), vista *Actividad* (auditoría, avisos, errores) y los mismos hooks `bxc_event_*`.
- **Sin pérdida de datos al cambiar de modo**: mismas tablas, CPT, metadatos y cifrado (formato y clave del Core). Al detectar el cambio, STATS mueve sus tareas entre WP-Cron y Action Scheduler.
- **Arquitectura**: la clase `Host` concentra todo contacto con el entorno; el resto del código ya no llama al Core directamente (salvo `ReportsSource`, que solo se registra con la suite).
- Se retiró la cabecera `Requires Plugins: bxc-agency-core`.
- Sin la suite no están disponibles: PDF, clientes, campañas de la suite, fuentes de REPORTS y dashboard de la suite (la interfaz los oculta).

- **PHP 7.4.33+** (2.1.2): sin sintaxis exclusiva de PHP 8. Con PHP 7.4 u 8.0 funciona en modo independiente (el Core requiere 8.1+).

## Instalación
1. Plugins → Añadir nuevo → Subir plugin → `bxc-agency-stats-2.1.2.zip` → Activar. Desde 2.0.0 es una actualización directa.
2. Sin el Core: recomendado un cron real del sistema que llame a `wp-cron.php` para envíos puntuales.

## Probado
Primera ejecución real de la suite de STATS (en 2.0.0 quedó pendiente por falta de PHP/WordPress), en un WordPress 7.1.5 aislado con PHP 8.2 y MariaDB 10.4:

| Escenario | Resultado |
|---|---|
| STATS solo | 119/119 |
| STATS + Core + CAMPAIGNS + REPORTS | 111/111 |
| Vuelta a independiente | 119/119 |
| Core `integration.php` con STATS activo | 146/146 |
| Core `cross-modules.php` (Core, CAMPAIGNS, REPORTS, STATS) | 12/12 |

También: `php -l` y `node --check` sin errores; cambio de modo en ambos sentidos con datos conservados; panel independiente revisado en el navegador con datos de demostración (sin errores de consola ni de PHP); desinstalación con borrado sin restos. Detalle en `plugins/bxc-agency-stats/tests/RESULTS.md`.

Correcciones encontradas al ejecutar las pruebas: avisos de PHP al cancelar tareas de Action Scheduler antes de su inicialización (cambio de modo), duplicado `teléfono`/`telefono` en los campos por defecto, y dos comprobaciones de la propia prueba (regla de reescritura escapada; limpieza que correctamente no borra detalle sin consolidar).

## Limitaciones
Las de 2.0.0 (ver README del módulo) más: en modo independiente la puntualidad depende de WP-Cron y los avisos por correo se limitan a caídas de tráfico y envíos fallidos. Pendiente de prueba manual: plugins de formularios reales, entrega SMTP real y PDF con dompdf en servidor.
