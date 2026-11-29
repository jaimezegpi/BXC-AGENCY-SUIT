# Changelog

## 1.0.1 — 2026-11-29
- Cabecera `Update URI`: el plugin se actualiza desde GitHub Releases mediante BXC Agency Core 1.4.0 o superior (actualizador nativo y actualizaciones automáticas). Sin cambios funcionales ni de datos.

## 1.0.0 — 2026-11-29
Primera versión (Etapa 2).
- Recursos (CPT `bxc_asset`) sobre el Media Manager del Core: tipos imagen, foto, logotipo, PDF, Office, video, audio, ZIP, gráfico, plantilla, descargable.
- Carpetas, colecciones y categorías; etiquetas, proyecto, cliente, campaña y responsable.
- Carga múltiple con arrastrar y soltar, miniaturas automáticas, vista galería/lista, acciones masivas.
- Compartido público opcional (URL pública para emailings); privado por defecto para documentos.
- **Trazabilidad de uso**: cada módulo registra dónde usa un recurso; eliminar un recurso en uso exige confirmación (409).
- Selector de recursos para otros módulos (`BXC.pickAsset`).
