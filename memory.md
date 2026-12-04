# Memory

## Decisions
- 2026-12-04 Public repo, so personal game data stays out of git: the tracked character name comes from `CHARACTER_NAME` on the backend, mock data uses a fictional character, and a gitignored `.personal-denylist` makes the pre-commit hook block any staged line containing listed personal terms (gitleaks only finds secrets, not names).
- 2026-12-04 CI secret scan downloads the pinned gitleaks binary instead of using `gitleaks-action`, so no third-party action or license key is needed.
- 2026-12-04 Stack: plain HTML/CSS/JS PWA (hand-written service worker, IndexedDB) + PHP 7.4/SQLite backend on the droplet at estains-tech.com/apps/lumitools/. Build Check runs in the browser so it works offline.
- 2026-12-04 Blood Lord 6-piece set counts these armor slots: armor, head, face, mouth, garment, shoes.
- 2026-12-04 The spec (lumivara-pwa-spec.md) holds personal game data (character name, serials, Silver, storage), so it is gitignored and stays local.
- 2026-12-04 nginx deny rules for api/lib, api/data and api/mock use `^~` prefix locations, because a regex location like `location ~ \.php$` listed earlier would otherwise run PHP files in lib/ instead of denying them.

## Rejected Approaches
- 2026-12-04 Spec's suggested stack (Vite + React + TypeScript + Tailwind, Cloudflare Workers/D1/Pages): outside Rule 1; plain JS + PHP/SQLite covers Phase 1.

## Gotchas
- 2026-12-04 gitleaks ignores fake secrets that contain `EXAMPLE` or have low entropy (e.g. `abcd...0123`). To test the hook, use random high-entropy fakes or it looks like the scanner is broken.
- 2026-12-04 On macOS the file system ignores case, so local `.htaccess` deny rules must use `(?i)`: without it `.ENV` and `api/Data/lumitools.sqlite` were readable through MAMP. Not an issue on the server (nginx + ext4 are case-sensitive).
- 2026-12-04 The service worker serves the shell cache-first, so `SHELL_VERSION` in public/sw.js must be bumped with every shell file change, or phones keep the old files. sw.js itself must bypass Cloudflare's cache (see README).
- 2026-12-04 Headless Chrome with `--virtual-time-budget` cannot open IndexedDB, so the app renders no data that way; test it in real time (DevTools client or a real browser).
