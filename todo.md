Linear: Lumitools (https://linear.app/estains/project/lumitools-9735bfb6a46a)

# Lumitools — Tasks

## Done
- Security baseline: .gitignore, .env.example, gitleaks pre-commit hook + personal-term denylist, GitHub Action secret scan, SECURITY.md
- Project setup: todo.md, memory.md, README.md, Linear project
- Phase 1 decisions: plain HTML/CSS/JS + PHP/SQLite, hosted at estains-tech.com/apps/lumitools/, spec kept local (gitignored)
- M1: PHP API (status, snapshot, templates, tags), DataProvider + MockProvider, SQLite tags/templates, local dev deny rules (case-insensitive)
- M2: installable PWA shell (manifest, service worker, IndexedDB cache, offline banner), Home, Character, Gear sheet with Blood Lord tagging, Settings
- M3: Build Check rules 1-3 with browser test page (29 tests), build.sh to dist/ with private-file check, README setup and deploy steps

## In Progress
- Phase 1 on autopilot: final review and push

## Pending
- Deploy Phase 1 to estains-tech.com/apps/lumitools/ (server env file, api/data/ folder, nginx deny rules; see README)
- Check install + offline on the phone (iPhone Safari and Android)
- Later phases (2-5): Silver Tracker, Goal Coach + Push, Discord Digest, Polish
