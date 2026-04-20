#!/usr/bin/env bash
# Erzeugt eine distributierbare ZIP mit Quellcode + install.sh / install.bat / INSTALL.txt.
# vendor/ und .env sind ausgeschlossen — Zielsystem führt ./install.sh aus.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"
cd "$ROOT"

STAMP="${1:-$(date +%Y%m%d)}"
PKG_NAME="mrss-ingest-${STAMP}"
OUT_DIR="$ROOT/dist"
OUT_ZIP="$OUT_DIR/${PKG_NAME}.zip"
EXCLUDES_FILE="$SCRIPT_DIR/release-exclude.txt"

mkdir -p "$OUT_DIR"

if ! command -v rsync >/dev/null 2>&1; then
    echo "rsync wird benötigt." >&2
    exit 1
fi

TMP="$(mktemp -d)"
cleanup() { rm -rf "$TMP"; }
trap cleanup EXIT

DEST="$TMP/$PKG_NAME"
mkdir -p "$DEST"

rsync -a \
    --exclude-from="$EXCLUDES_FILE" \
    "$ROOT/" "$DEST/"

chmod +x "$DEST/install.sh" 2>/dev/null || true

(
    cd "$TMP"
    rm -f "$OUT_ZIP"
    zip -r -q "$OUT_ZIP" "$PKG_NAME"
)

echo "ZIP erstellt: $OUT_ZIP"
ls -lh "$OUT_ZIP"
