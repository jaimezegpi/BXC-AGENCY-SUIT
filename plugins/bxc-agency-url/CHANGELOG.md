# Changelog

## 1.0.1 — 2026-11-29
- Cabecera `Update URI`: el plugin se actualiza desde GitHub Releases mediante BXC Agency Core 1.4.0 o superior (actualizador nativo y actualizaciones automáticas). Sin cambios funcionales ni de datos.

## 1.0.0 — 2026-11-29
Primera versión (Etapa 2).
- URLs (CPT `bxc_url`): URL original, UTM, parámetros personalizados, herencia de UTM de campaña, URL final calculada.
- Normalización de valores UTM y advertencias (falta `utm_source`, longitud, duplicados).
- Verificación de destino con protección SSRF (bloquea loopback, redes privadas, localhost); estados alcanzable / redirige / error / no verificable.
- Historial, duplicado, filtros por estado de verificación y campaña; copia rápida.
- Acción "Generar QR" (si QR está activo). Cambios en la URL actualizan los QR vinculados.
