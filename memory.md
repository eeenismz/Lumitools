# Memory

## Decisions
- 2026-12-04 Public repo, so personal game data stays out of git: the tracked character name comes from `CHARACTER_NAME` on the backend, mock data uses a fictional character, and a gitignored `.personal-denylist` makes the pre-commit hook block any staged line containing listed personal terms (gitleaks only finds secrets, not names).
- 2026-12-04 CI secret scan downloads the pinned gitleaks binary instead of using `gitleaks-action`, so no third-party action or license key is needed.
- 2026-12-04 Stack: plain HTML/CSS/JS PWA (hand-written service worker, IndexedDB) + PHP 7.4/SQLite backend on the droplet at estains-tech.com/apps/lumitools/. Build Check runs in the browser so it works offline.
- 2026-12-04 Blood Lord 6-piece set counts these armor slots: armor, head, face, mouth, garment, shoes.
- 2026-12-04 The spec (lumivara-pwa-spec.md) holds personal game data (character name, serials, Silver, storage), so it is gitignored and stays local.
- 2026-12-04 nginx deny rules for api/lib, api/data and api/mock use `^~` prefix locations, because a regex location like `location ~ \.php$` listed earlier would otherwise run PHP files in lib/ instead of denying them.
- 2026-12-04 Real data comes from the explorer's public MCP server (`/api/explorer/mcp`, offered on its "Connect AI" page), not its internal `/api/explorer` JSON: the game's terms (section 11) ban scraping game data and robots.txt blocks `/api/`.
- 2026-12-04 Daily Silver rows are keyed by Thailand date and the cron runs at 23:55 Bangkok; a second run on the same date is skipped, because the farm formula assumes 24 h between rows.
- 2026-12-05 Goal estimates are in days, from the median daily farm of the last 7 saved days (needs 3+ days and a median above 0): the explorer has no play time, so hours can't be measured. Silver only (materials not counted); refine success rates are entered by hand in Settings, and gear goals show no cost until they exist.
- 2026-12-05 The cron and digest tokens must each differ from the app token and from each other (auth.php). Remove token also clears IndexedDB, so no personal data stays readable offline.
- 2026-12-05 Digest ⚡ matches are computed when an item is saved; older items are not re-checked after a template edit.
- 2026-12-05 cron-poll replies 502 when no fresh Silver point was saved, so cron-job.org flags explorer outages instead of showing green.

## Rejected Approaches
- 2026-12-04 Spec's suggested stack (Vite + React + TypeScript + Tailwind, Cloudflare Workers/D1/Pages): outside Rule 1; plain JS + PHP/SQLite covers Phase 1.
- 2026-12-05 Feeding the Digest from a scheduled job that drives the owner's signed-in Discord session: that is user-account automation, which Discord's terms don't allow. Allowed: an admin-invited bot, or pasted posts.
- 2026-12-05 Best farming sessions per area: not built, because the explorer has no area.

## Gotchas
- 2026-12-04 gitleaks ignores fake secrets that contain `EXAMPLE` or have low entropy (e.g. `abcd...0123`). To test the hook, use random high-entropy fakes or it looks like the scanner is broken.
- 2026-12-04 On macOS the file system ignores case, so local `.htaccess` deny rules must use `(?i)`: without it `.ENV` and `api/Data/lumitools.sqlite` were readable through MAMP. Not an issue on the server (nginx + ext4 are case-sensitive).
- 2026-12-04 The service worker serves the shell cache-first, so `SHELL_VERSION` in public/sw.js must be bumped with every shell file change, or phones keep the old files. sw.js itself must bypass Cloudflare's cache (see README).
- 2026-12-04 Headless Chrome with `--virtual-time-budget` cannot open IndexedDB, so the app renders no data that way; test it in real time (DevTools client or a real browser).
- 2026-12-04 `get_character` gives each gear piece's slot type, not the slot it is worn in: two worn rings both say `accessory1`. It also has no area or tier, and leaves `refine` out when it is 0.
- 2026-12-04 The explorer only shows the current job's worn gear, so each job's last snapshot is kept in SQLite; a job never seen shows "No saved gear" until played once.
- 2026-12-04 The explorer reports Silver *now* only, and `where_did_silver_go` gives no starting balance: net and farm income come from Silver points the server saves at each refresh.
- 2026-12-04 Fusion and tier-ups give a piece a new serial, so `find_item` on an old serial says "not held" even when the same item is worn.
- 2026-12-05 Word-boundary regexes on Thai text need \p{M} next to \p{L}\p{N}; without it "ไก" matches inside "ไก่".
- 2026-12-05 `php -S` (MAMP PHP 7.4) serves one request at a time and PHP_CLI_SERVER_WORKERS doesn't help: a slow request in a test harness stalls the app's own fetches and looks like an app hang.
