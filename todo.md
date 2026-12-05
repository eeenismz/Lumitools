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
- Real data provider: DATA_PROVIDER=explorer reads the explorer's public MCP server (get_character), keeps each job's last snapshot in SQLite (5-min cache, stored copy if the explorer is down, 60s back-off after a failure), second worn ring moved to accessory2, tier from the gear name, area hidden; 28 normalizer tests + 29 Build Check tests pass; SHELL_VERSION v4

- v2 screens (design-system/lumitools-v2.md): tabs Home, Gear, Silver, Settings; Home insights (Silver net and derived farm income, biggest cost, refine cost per attempt, upgrade hint, Build Check); Gear search and best spare per slot; one-tap Blood Lord tagging with Undo; gear sheet History and Where-is-it from the explorer; Silver tracker (spend by kind, player in/out, daily trend via cron-silver); Remove token in Settings; SHELL_VERSION v5; tests: normalize 28, insights 17, gearsearch 41, buildcheck 29 pass
- Deployed v2 and real data to estains-tech.com/apps/lumitools/: DATA_PROVIDER=explorer, SHELL_VERSION v5 live, private folders 403, daily cron-silver job on cron-job.org (checked 2026-12-04)
- Silver Tracker finish: cron-poll route (hourly Silver points), Today hourly chart with gaps, stacked daily bars (farm, player income, spend), leak alerts (> 2x 7-day average and >= 5,000) on Silver and Home; insights tests 40 pass
- Goal Coach: goals in SQLite (Silver, gear refine, level, checklist), Goals tab, Home top goal card, refine success-rate table in Settings, best/expected/worst Silver and days from the median daily farm (Silver only, materials not counted); goals tests 132 pass
- Discord Digest (ingest + screen): token-protected POST for a scheduled digest job (own DIGEST_TOKEN, links limited to Discord and lumivaraonline.com), server-side ⚡ Affects-your-build matching against the job's template, #digest screen with filters and offline cache, Home digest card; digest tests 86 pass
- Export: Settings "Export data" downloads tags, templates, goals, refine rates, Silver days and digest as JSON (no tokens or caches); SHELL_VERSION v6; build check clean
- Final review fixes: Remove token also clears the offline cache, cron-poll replies 502 when no fresh point was saved, README marks the digest source as undecided (Discord ToS)
- Deployed v6 to estains-tech.com/apps/lumitools/: SHELL_VERSION v6 live, goals.js and digest.js served, lib/mock/data 403, new routes 401 without token, digest POST refused (DIGEST_TOKEN not set, as intended) (checked 2026-12-05)

## In Progress
- (nothing)

## Pending
- Check install + offline on the phone (iPhone Safari and Android)
- Add the hourly cron-poll job on cron-job.org (optional, for the Today chart)
- Cloudflare sw.js Cache Rule no longer applies (2026-12-05: cf-cache-status REVALIDATED, max-age=14400; origin still sends no-cache): check the rule is enabled
- Web Push (goal reminders, milestones, leak alerts): decide plain-PHP push vs a Composer library, VAPID keys on the server, test on iPhone
- Discord Digest source: decide an allowed feed (admin-invited bot or manual paste + summaries); paste box needs an AI API key decision
- Not built: best farming sessions (explorer has no area), Apply-to-template from digest, import of exported JSON
