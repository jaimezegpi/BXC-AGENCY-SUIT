#!/bin/bash
# Copia el actualizador del Core a DATA-LINK (plugin independiente) cambiando solo espacio de nombres y clase.
# Uso: tools/sync-updater.sh         → copia
#      tools/sync-updater.sh --check → falla si la copia no coincide (lo usa build.sh)
set -e
cd "$(dirname "$0")/.."
src=plugins/bxc-agency-core/src/Update/GitHubUpdater.php
dst=plugins/bxc-agency-datalink/src/Updater.php
gen() { sed -e 's/^namespace BXC\\Core\\Update;/namespace BXC\\DataLink;/' -e 's/^final class GitHubUpdater /final class Updater /' "$src"; }
if [ "$1" = "--check" ]; then
  gen | cmp -s - "$dst" || { echo "ERROR: $dst no coincide con $src. Ejecute tools/sync-updater.sh" >&2; exit 1; }
else
  gen > "$dst"; echo "$dst actualizado"
fi
