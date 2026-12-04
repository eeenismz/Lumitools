# Memory

## Decisions
- 2026-12-04 Public repo, so personal game data stays out of git: the tracked character name comes from `CHARACTER_NAME` on the backend, mock data uses a fictional character, and a gitignored `.personal-denylist` makes the pre-commit hook block any staged line containing listed personal terms (gitleaks only finds secrets, not names).
- 2026-12-04 CI secret scan downloads the pinned gitleaks binary instead of using `gitleaks-action`, so no third-party action or license key is needed.

- 2026-12-04 Stack: plain HTML/CSS/JS PWA (hand-written service worker, IndexedDB) + PHP 7.4/SQLite backend on the droplet at estains-tech.com/apps/lumitools/. Build Check runs in the browser so it works offline.
- 2026-12-04 Blood Lord 6-piece set counts these armor slots: armor, head, face, mouth, garment, shoes.
- 2026-12-04 The spec (lumivara-pwa-spec.md) holds personal game data (character name, serials, Silver, storage), so it is gitignored and stays local.

## Rejected Approaches
- 2026-12-04 Spec's suggested stack (Vite + React + TypeScript + Tailwind, Cloudflare Workers/D1/Pages): outside Rule 1; plain JS + PHP/SQLite covers Phase 1.

## Gotchas
- 2026-12-04 gitleaks ignores fake secrets that contain `EXAMPLE` or have low entropy (e.g. `abcd...0123`). To test the hook, use random high-entropy fakes or it looks like the scanner is broken.
