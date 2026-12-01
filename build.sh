#!/bin/bash
# Genera los ZIP instalables en dist/ (uno por plugin, con la versión de su cabecera).
set -e
cd "$(dirname "$0")/plugins"
# DATA-VIEWER incluye una copia de la interfaz de STATS (tools/sync-stats-ui.sh): deben coincidir.
for f in stats-ui.js stats.css; do
  cmp -s "bxc-agency-stats/assets/$f" "bxc-agency-data-viewer/assets/$f" || { echo "ERROR: bxc-agency-data-viewer/assets/$f difiere de STATS. Ejecute bxc-agency-data-viewer/tools/sync-stats-ui.sh" >&2; exit 1; }
done
mkdir -p ../dist
for d in */; do
  n=${d%/}
  v=$(grep -m1 -E '^\s*\*?\s*Version:' "$n/$n.php" | sed -E 's/.*Version:\s*//' | tr -d '[:space:]')
  rm -f "../dist/$n-$v.zip"
  zip -qr -X "../dist/$n-$v.zip" "$n"
  echo "dist/$n-$v.zip"
done
