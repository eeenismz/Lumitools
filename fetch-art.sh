#!/usr/bin/env bash
# Creates the desktop wallpaper and logo in public/img/ from the Lumivara Online originals.
# The art is gitignored (personal-use licence only), so each machine runs this once. Needs cwebp: brew install webp
# Run from anywhere: ./fetch-art.sh
set -euo pipefail

# Work from the project root (the folder this script lives in), whatever the caller's cwd is.
cd "$(dirname "$0")"

OUT="public/img"
BASE="https://lumivaraonline.com/wiki/downloads"

# Check the tool first, so nothing is downloaded for nothing.
if ! command -v cwebp >/dev/null 2>&1; then
  echo "cwebp not found. Install it with: brew install webp"
  exit 1
fi

# Download into a fresh temp folder and delete it on exit, whether the run succeeds or fails.
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

mkdir -p "$OUT"
curl -fsSL --proto "=https" --max-time 60 -o "$TMP/wallpaper.jpg" "$BASE/lumivara-wallpaper-aurelia-1672x941.jpg"
curl -fsSL --proto "=https" --max-time 60 -o "$TMP/logo.png" "$BASE/lumivara-logo-transparent-1387x1011.png"

# Wallpaper: low quality on purpose. It sits under a dark overlay and is upscaled on 1920 screens,
# where blur reads as depth. -sns/-f keep the pixel-art edges from smearing.
cwebp -q 35 -m 6 -sns 100 -f 60 -resize 1024 576 "$TMP/wallpaper.jpg" -o "$OUT/lv-wallpaper-1024.webp"

# Logo: transparent (alpha kept). One 480px file covers 1x and 2x acceptably.
cwebp -q 70 -alpha_q 70 -m 6 -resize 480 350 "$TMP/logo.png" -o "$OUT/lv-logo-480.webp"

echo "Created $OUT/lv-wallpaper-1024.webp and $OUT/lv-logo-480.webp"
