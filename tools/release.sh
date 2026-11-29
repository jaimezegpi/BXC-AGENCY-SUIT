#!/bin/bash
# Publica como GitHub Release cada plugin cuya versión aún no tiene etiqueta.
# Etiqueta {slug}-v{versión}, adjunto dist/{slug}-{versión}.zip (convención que lee el actualizador del Core y DATA-LINK).
# Requiere gh autenticado. Uso: tools/release.sh [commit]   (por defecto HEAD)
set -e
cd "$(dirname "$0")/.."
target=${1:-$(git rev-parse HEAD)}
./build.sh > /dev/null
for dir in plugins/*/; do
  slug=$(basename "$dir")
  ver=$(grep -m1 -E '^\s*\*?\s*Version:' "$dir$slug.php" | sed -E 's/.*Version:\s*//' | tr -d '[:space:]')
  tag="$slug-v$ver"
  if gh release view "$tag" > /dev/null 2>&1; then
    echo "= $tag ya publicada"
    continue
  fi
  name=$(grep -m1 -E '^\s*\*?\s*Plugin Name:' "$dir$slug.php" | sed -E 's/.*Plugin Name:\s*//')
  tools/release-notes.sh "$slug" "$ver" > "dist/$slug-$ver.notes.md"
  gh release create "$tag" "dist/$slug-$ver.zip" --target "$target" --title "$name $ver" --notes-file "dist/$slug-$ver.notes.md"
  echo "+ $tag publicada"
done
