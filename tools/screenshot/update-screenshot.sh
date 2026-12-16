#!/usr/bin/env bash
#
# Rigenera nexus-commerce/screenshot.png leggendo la versione da style.css.
# Da eseguire a OGNI bump di versione (vedi PROJECT_RULES.md, sezione 10.8).
#
# Primo utilizzo: installa playwright-core (nessun browser da scaricare,
# usa il Chromium già presente in ~/Library/Caches/ms-playwright).
set -euo pipefail

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(cd "$DIR/../.." && pwd)"
THEME="$ROOT/nexus-commerce"

VERSION="$(sed -n 's/^Version:[[:space:]]*//p' "$THEME/style.css" | head -1 | tr -d '[:space:]')"
if [ -z "$VERSION" ]; then
	echo "ERRORE: header 'Version:' non trovato in $THEME/style.css" >&2
	exit 1
fi

if [ ! -d "$DIR/node_modules/playwright-core" ]; then
	echo "Installo playwright-core (solo la prima volta)..."
	(cd "$DIR" && npm install --no-audit --no-fund)
fi

cd "$DIR"
node render.js template.html "$THEME/screenshot.png" "$VERSION"
echo "screenshot.png aggiornato a v$VERSION"