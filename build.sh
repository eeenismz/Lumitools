#!/usr/bin/env bash
# Rebuilds dist/ from public/ (the folder that deploys), then checks that nothing private got in.
# dist/ is generated: never edit it by hand. Run from anywhere: ./build.sh
set -euo pipefail

# Work from the project root (the folder this script lives in), whatever the caller's cwd is.
cd "$(dirname "$0")"

SRC="public"
DST="dist"

# Step 1: copy public/ -> dist/. --delete removes files in dist/ that no longer exist in public/.
# Excluded paths are never copied and are protected from --delete:
#   .htaccess, .DS_Store        local junk / dev-only Apache rules (the server uses nginx rules)
#   api/data/                   SQLite folder on the server; www-data-owned, created by hand
#   *.sqlite, *.db              local databases
#   _harness*, _qa*             local test harnesses
# api/mock/ is kept on purpose: the mock provider needs it until the real sync exists.
rsync -a --delete \
  --exclude '.htaccess' \
  --exclude '.DS_Store' \
  --exclude 'api/data/' \
  --exclude '*.sqlite' \
  --exclude '*.db' \
  --exclude '_harness*' \
  --exclude '_qa*' \
  "$SRC/" "$DST/"

echo "Built $DST/ from $SRC/"

# Warning only (not a failure): the desktop art is gitignored, so a fresh clone has no copy until fetch-art.sh runs.
if [ ! -f "$SRC/img/lv-wallpaper-1024.webp" ] || [ ! -f "$SRC/img/lv-logo-480.webp" ]; then
  echo "WARNING: desktop art missing: run ./fetch-art.sh"
fi

echo "Checking $DST/ for files that must not ship..."

problems=0

# Step 2: forbidden file or folder names anywhere in dist/ (env files, databases, tests, design files, docs, git data).
forbidden=$(find "$DST" \( -name '.env*' -o -name '*.sqlite' -o -name '*.db' -o -name '*.md' \
  -o -name tests -o -name design-system -o -name .git \) -print || true)
if [ -n "$forbidden" ]; then
  echo "FAIL: forbidden files or folders in $DST/:"
  echo "$forbidden"
  problems=1
fi

# Step 3: personal terms from the local .personal-denylist (gitignored; one term per line).
# The terms are never printed: only the paths of the files that contain them.
if [ -f .personal-denylist ]; then
  while IFS= read -r term || [ -n "$term" ]; do
    term=${term%$'\r'}              # tolerate Windows line endings
    [ -z "$term" ] && continue      # skip blank lines
    # Content match (fixed string, case-insensitive). Names are shown, the term is not.
    hits=$(grep -rilF -- "$term" "$DST" || true)
    if [ -n "$hits" ]; then
      echo "FAIL: a personal denylist term appears in these files:"
      echo "$hits"
      problems=1
    fi
    # File and folder names too.
    name_hits=$(find "$DST" -print | grep -iF -- "$term" || true)
    if [ -n "$name_hits" ]; then
      echo "FAIL: a personal denylist term appears in these names:"
      echo "$name_hits"
      problems=1
    fi
  done < .personal-denylist
  echo "Denylist check done."
else
  echo "No .personal-denylist file here, denylist check skipped."
fi

# Step 4: secret scan of the built folder, if gitleaks is installed (brew install gitleaks).
if command -v gitleaks >/dev/null 2>&1; then
  if ! gitleaks dir "$DST" --redact --no-banner; then
    echo "FAIL: gitleaks found a possible secret in $DST/"
    problems=1
  fi
else
  echo "gitleaks not installed, secret scan skipped."
fi

# Final verdict: exit 1 so a failing check can never be mistaken for a clean build.
if [ "$problems" -ne 0 ]; then
  echo "BUILD CHECK FAILED: do not upload $DST/"
  exit 1
fi
echo "BUILD CHECK OK: $DST/ is clean"
