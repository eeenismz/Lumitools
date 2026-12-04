Linear: Lumitools (https://linear.app/estains/project/lumitools-9735bfb6a46a)

# Lumitools — Tasks

## Done
- Security baseline: .gitignore, .env.example, gitleaks pre-commit hook + personal-term denylist, GitHub Action secret scan, SECURITY.md
- Project setup: todo.md, memory.md, README.md, Linear project
- Phase 1 decisions: plain HTML/CSS/JS + PHP/SQLite, hosted at estains-tech.com/apps/lumitools/, spec kept local (gitignored)
- M1: PHP API (status, snapshot, templates, tags), DataProvider + MockProvider, SQLite tags/templates, local dev deny rules (case-insensitive)
- M2: installable PWA shell (manifest, service worker, IndexedDB cache, offline banner), Home, Character, Gear sheet with Blood Lord tagging, Settings
- M3: Build Check rules 1-3 with browser test page (29 tests), build.sh to dist/ with private-file check, README setup and deploy steps
- Final review fixes: sw.js freshness (precache reload + no-cache steps), placeholder token refused, tag-save race, IndexedDB reconnect, exact server setup commands, PHP Throwable catch, SQLite sidecar files ignored

- Deployed Phase 1 to estains-tech.com/apps/lumitools/: private folders 403, API 401 without token, token accepted in browser
- Cloudflare Cache Rule for sw.js active: cf-cache-status DYNAMIC, Cache-Control no-cache reaches browsers (checked 2026-12-04)
- Desktop layout: 480px column over the game wallpaper with gold edge (>= 600px wide and 500px tall), logo in the left gutter (>= 1000px); phones unchanged; art gitignored and recreated with ./fetch-art.sh; SHELL_VERSION v3

## In Progress
- Real data: ExplorerProvider reads the explorer's public MCP server (get_character), per-job snapshot cache in SQLite, SHELL_VERSION v4 (code + tests done locally, QA running)

## Pending
- Check install + offline on the phone (iPhone Safari and Android)
- Later phases (2-5): Silver Tracker, Goal Coach + Push, Discord Digest, Polish
