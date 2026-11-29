#!/bin/bash
# Genera los ZIP instalables en dist/ (uno por plugin, con la versión de su cabecera).
set -e
"$(dirname "$0")/tools/sync-updater.sh" --check
cd "$(dirname "$0")/plugins"
mkdir -p ../dist
for d in */; do
  n=${d%/}
  v=$(grep -m1 -E '^\s*\*?\s*Version:' "$n/$n.php" | sed -E 's/.*Version:\s*//' | tr -d '[:space:]')
  rm -f "../dist/$n-$v.zip"
  zip -qr -X "../dist/$n-$v.zip" "$n"
  echo "dist/$n-$v.zip"
done
