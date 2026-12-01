# Changelog

## 1.1.0 — 2026-12-01
Retiro de CAMPAIGNS (suite paso 6). Requiere Core 1.5.0.
- Sin campaña: la URL ya no tiene campo de campaña ni hereda sus UTM; filtro por campaña retirado del listado.

## 1.0.0 — 2026-11-29
Primera versión (Etapa 2).
- URLs (CPT `bxc_url`): URL original, UTM, parámetros personalizados, herencia de UTM de campaña, URL final calculada.
- Normalización de valores UTM y advertencias (falta `utm_source`, longitud, duplicados).
- Verificación de destino con protección SSRF (bloquea loopback, redes privadas, localhost); estados alcanzable / redirige / error / no verificable.
- Historial, duplicado, filtros por estado de verificación y campaña; copia rápida.
- Acción "Generar QR" (si QR está activo). Cambios en la URL actualizan los QR vinculados.
