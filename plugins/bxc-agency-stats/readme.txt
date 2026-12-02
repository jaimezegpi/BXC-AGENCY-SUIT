=== BXC Agency STATS ===
Contributors: bxcagency
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Métricas completas del sitio sin terceros: tráfico, campañas UTM, eventos propios, conversiones, embudos, leads, informes y envíos programados por correo.

== Description ==
Funciona solo o integrado en BXC Agency Suite. Sin BXC Agency Core su panel es una página más del escritorio de WordPress (menú Estadísticas); con BXC Agency Core 1.3.0+ se integra como módulo de la suite (permisos, notificaciones, auditoría, clientes, REPORTS y CAMPAIGNS) sin perder datos. Medición sin cookies por defecto, eventos configurables, integración con formularios y WooCommerce, informes CSV/Excel (y PDF con la suite) y envíos automáticos por correo. Sucesor de BXC-Stats 1.x, con importación de sus datos. Documentación completa en README.md.

== Changelog ==
= 2.2.0 =
Conexión firmada con DATA-VIEWER (clave por sitio, leads opcionales, IP permitidas). Retirada la integración con CAMPAIGNS. Ver CHANGELOG.md.

= 2.1.2 =
* Compatible con PHP 7.4.33+ (antes 8.1+). La integración con la suite sigue requiriendo el Core (PHP 8.1+).

= 2.1.1 =
* Sin el Core, el panel es una página normal del escritorio (menú Estadísticas) que no altera su diseño. Corrige la exportación a Excel en REST y WP-Cron.

= 2.1.0 =
* Funciona sin BXC Agency Core (modo independiente con panel propio). Ver CHANGELOG.md.

= 2.0.0 =
* Reescritura completa como módulo de la suite. Ver CHANGELOG.md.
