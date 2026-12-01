#!/usr/bin/env sh
# Copia la interfaz de STATS (biblioteca y estilos) dentro de DATA-VIEWER. Ejecutar tras cambiar STATS.
# Uso (desde la raíz del repositorio): sh plugins/bxc-agency-data-viewer/tools/sync-stats-ui.sh
set -e
HERE=$(cd "$(dirname "$0")/.." && pwd)
STATS="$HERE/../bxc-agency-stats/assets"
cp "$STATS/stats-ui.js" "$HERE/assets/stats-ui.js"
cp "$STATS/stats.css" "$HERE/assets/stats.css"
echo "stats-ui.js y stats.css sincronizados desde STATS."
