#!/bin/bash
# Imprime las notas de la versión de un plugin: su sección del CHANGELOG.md y los requisitos que lee el actualizador.
# Uso: tools/release-notes.sh <slug> <versión>
set -e
cd "$(dirname "$0")/../plugins/$1"
hdr() { grep -m1 -E "^\s*\*?\s*$1:" "$2" | sed -E "s/.*$1:\s*//" | tr -d '[:space:]'; }
req=$(hdr 'Requires at least' "$1.php")
php=$(hdr 'Requires PHP' "$1.php")
tested=$( [ -f readme.txt ] && hdr 'Tested up to' readme.txt || true )
awk -v v="$2" '
  /^## / { if (on) exit; if (index($0, "## " v " ") == 1 || $0 == "## " v) { on = 1; next } }
  on { print }
' CHANGELOG.md | sed -e '/./,$!d'
printf '\n<!-- bxc-meta {"requires":"%s","requires_php":"%s","tested":"%s"} -->\n' "$req" "$php" "$tested"
