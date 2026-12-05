# Lumitools

A personal, mobile-first PWA companion for a Lumivara Online character. It reads the character's real data from the game's public explorer and shows what the game doesn't: where Silver goes (spend by kind, derived farm income, daily trend), a Build Check for the worn gear, a search over every spare piece with the best spare per slot, each piece's location and trade history, and Goal Coach (Silver, gear refine, level and checklist goals with time estimates). The Digest screen shows the Discord posts that a scheduled job saved, and flags the ones that affect your build.

Screens: **Home** (insights, top goal), **Gear** (worn set, Blood Lord tags, search), **Silver** (tracker), **Goals** (Goal Coach), **Settings** (token, data source, refine rates, export). **Digest** is reached from the Digest card on Home (it is not a tab).

## Local dev

1. Serve the project with MAMP and open http://localhost:8888/workplaces/lumitools/public/
2. Copy the env template: `cp .env.example .env` (never commit `.env`; see [SECURITY.md](SECURITY.md)).
3. Make a token: `openssl rand -hex 24`, paste it as `APP_ACCESS_TOKEN` in `.env`.
4. Open the app, go to Settings and paste the same token. The app stores it in local storage only.
5. The app starts on fictional mock data. For real data, set `DATA_PROVIDER=explorer` and `CHARACTER_NAME=<character>` in `.env` (see "Real data" below).
6. Run `./fetch-art.sh` to create the desktop wallpaper and logo (needs `cwebp`: `brew install webp`). The art is gitignored because its licence is personal use only. Run it before `./build.sh`, or `dist/` ships without the art (the desktop layout then shows a plain background).

## Tests

All tests use fictional data only.

- Browser: open `tests/buildcheck.html` and `tests/gearsearch.html` under http://localhost:8888/workplaces/lumitools/. Each shows `N passed, M failed`.
- PHP: `php tests/normalize-test.php` (explorer → snapshot mapping), `php tests/insights-test.php` (gear info, Silver window, daily farm), `php tests/goals-test.php` (Goal Coach progress, refine cost, estimates, validation) and `php tests/digest-test.php` (Discord Digest matching and validation).

## Build

Run `./build.sh`. It rebuilds `dist/` from `public/` and then checks that no env files, databases, tests, design files, docs or personal terms are inside. It also runs gitleaks if installed. `dist/` is gitignored and is the only folder you upload.

## Deploy

> ⚠️ Add the nginx deny rules **before** the first upload. Without them, `api/lib/` and `api/mock/` are public the moment the files land.

First deploy, in this order. Run the commands on the server. `<app folder>` is the server path of `/apps/lumitools/` under the site's web root.

1. **nginx rules.** Open the site's server block (`sudo nano /etc/nginx/sites-enabled/<site>.conf`; `sites-enabled` holds symlinks, so don't use plain `sed -i`) and add, inside the `server { }` block for the domain:

   ```
   # ^~ prefix rules win over regex locations like `location ~ \.php$`,
   # so PHP files in these folders are denied instead of executed.
   location ^~ /apps/lumitools/api/lib/  { deny all; }
   location ^~ /apps/lumitools/api/data/ { deny all; }
   location ^~ /apps/lumitools/api/mock/ { deny all; }
   # Defence in depth, scoped to this app so other apps on the domain are not affected.
   location ~* ^/apps/lumitools/.*\.(sqlite|db)$ { deny all; }
   # The service worker must never be cached (see "Updating the app").
   location = /apps/lumitools/sw.js { add_header Cache-Control "no-cache"; }
   ```

   Then `sudo nginx -t && sudo systemctl reload nginx`.

2. **Env file** outside the web root, readable only by PHP. This generates the token on the server and shows it once, to paste into the app's Settings:

   ```
   sudo mkdir -p /var/www/private
   sudo chown root:www-data /var/www/private
   sudo chmod 750 /var/www/private

   TOKEN=$(openssl rand -hex 24)
   sudo tee /var/www/private/lumitools.env >/dev/null <<EOF
   DATA_PROVIDER=explorer
   CHARACTER_NAME=<your character>
   APP_ACCESS_TOKEN=$TOKEN
   EOF
   sudo chown root:www-data /var/www/private/lumitools.env
   sudo chmod 640 /var/www/private/lumitools.env
   echo "Token for the app's Settings: $TOKEN"; unset TOKEN
   ```

   Then add `CRON_TOKEN` as described in "Daily Silver cron" below. Use a different token from local dev. The API returns 500 ("server not configured") if the token is missing, shorter than 24 characters, or still `change-me`.

3. **Upload** the contents of `dist/` (not the folder itself) into `<app folder>`.

4. **Data folder**, after the upload (creating it earlier would make the app folder root-owned and block the upload):

   ```
   sudo mkdir -p <app folder>/api/data
   sudo chown www-data:www-data <app folder>/api/data
   ```

5. **Cloudflare:** add a Cache Rule "URI Path equals `/apps/lumitools/sw.js` → Bypass cache", then purge that URL once.

6. **Check from outside:**
   - `api/lib/config.php`, `api/mock/kensei.json`, `api/data/` → 403
   - `api/index.php?route=status` without a token → 401 (500 means the env file is wrong)
   - `curl -sI .../sw.js` → `cf-cache-status` is `BYPASS` or `DYNAMIC`, not `HIT`

Later deploys: rebuild with `./build.sh`, upload `dist/` again and purge Cloudflare. An FTP upload never deletes files, so remove any file that is no longer in `dist/` from the server by hand (v2 dropped `js/views/character.js`). When deploying with `rsync --delete`, exclude `api/data/` so the server's database folder is never removed.

This release (Settings export, `SHELL_VERSION` v6) adds no removed files, so nothing needs deleting on the server. Its notes:

- `DIGEST_TOKEN` is needed only if the Discord digest job is used (see "Discord Digest" below). The app works without it.
- The hourly `cron-poll` job is optional: without it, the Silver Today chart just waits for points.
- Settings can export all saved data as one JSON file (Settings, "Export data"). Import is not available yet.

## Real data (explorer provider)

With `DATA_PROVIDER=explorer`, the API reads `CHARACTER_NAME` from the Lumivara Explorer's public MCP server (`https://lumivaraonline.com/api/explorer/mcp`, tool `get_character`; the explorer's own "Connect AI" page offers it to any AI client). Notes:

- The server needs PHP's curl extension: `php -m | grep -i curl` (on Ubuntu: `sudo apt install php7.4-curl && sudo systemctl restart php7.4-fpm`).
- The explorer is asked at most once every 5 minutes; in between, the stored copy in SQLite (`snapshots` table) is served. If the explorer is down, the last stored copy is served.
- The explorer only shows the worn gear of the job the character is on now. Each job keeps its last seen gear; a job never seen yet shows "No saved gear" until you play it once.
- The explorer has no area or tier. Area is hidden; tier comes from the Roman numeral in the gear name and is hidden when there is none.

- Gear sheet "Where is it" and "History" use the explorer's `find_item` and `trace_gear` (route `gear-info`), cached 10 minutes.
- The Silver screen uses `where_did_silver_go` (route `silver`, 24 h or 72 h), cached 10 minutes. The explorer only reports Silver *now*, so the server saves the Silver held at every refresh (`silver_points`, 40 days) and measures net and the derived farm income from the point nearest the window start. On the first day those show "collecting history".

### Daily Silver cron (for the 7–30 day trend)

1. Make a token on the server and add it to the env file: `echo "CRON_TOKEN=$(openssl rand -hex 24)" | sudo tee -a /var/www/private/lumitools.env >/dev/null`, then `sudo grep CRON_TOKEN /var/www/private/lumitools.env` to copy it.
2. In cron-job.org, create a job: URL `https://estains-tech.com/apps/lumitools/api/index.php?route=cron-silver`, method GET, once a day at 23:55 (Asia/Bangkok; the run is saved under that date, so don't schedule it just after midnight), header `X-Cron-Token: <the token>`.
3. Run it once with "Test run": the reply is `{"ok":true,"day":"YYYY-MM-DD"}`. Each run saves the 24 h before it under that Thailand date; farm income per day appears from the second day. A second run on the same date is skipped (`"skipped"` in the reply), because farm income assumes 24 h between rows. The cron token must differ from the app token.

#### Hourly Silver points (for today's chart)

The explorer only reports Silver now, so today's hourly chart needs a Silver point every hour. Add a second cron-job.org job:

- URL `https://estains-tech.com/apps/lumitools/api/index.php?route=cron-poll`, method GET, every hour (Asia/Bangkok), header `X-Cron-Token: <the same CRON_TOKEN>`.
- Each run refreshes the snapshot (at most every 5 minutes, so it also saves a point) and replies `{"ok":true,"at":"...","silver":N}` with the newest point.
- Without it, the Today section stays on "Needs hourly polling (cron-poll)" until two points exist for the day.

#### Silver leak alert

A kind is flagged as a leak when its 24 h spend is at least 5,000 Silver AND more than 2 times its daily average over the last 7 saved days (a day without the kind counts as 0). A kind with no usual spend is flagged when it is at least 5,000 (ratio shown as none). Needs 3 saved days; the Silver screen shows the alert at the top, and Home shows the top leak on the 24 h window. The rule lives in `lumi_silver_leaks()` (`public/api/lib/insights.php`).

To switch the server: edit `/var/www/private/lumitools.env` with `sudo nano`, set `DATA_PROVIDER=explorer` and `CHARACTER_NAME=<your character>`. No reload is needed (PHP reads the file on every request).

Test the mapping with `php tests/normalize-test.php` (fictional fixture only).

## Goal Coach

The Goals screen tracks four kinds of goal. Progress comes from the saved character data. Estimates are Silver only: materials are not counted.

- **Silver**: an amount of Silver. Progress is Silver now over the amount.
- **Gear refine**: one refine level on one gear slot of one job. The start is the refine worn when the goal was made. Progress runs from that start to the target.
- **Level**: base level or job level. Progress only, no estimate.
- **Checklist**: 1 to 30 items you tick by hand. Progress only, no estimate.

How the time estimate works (Silver and gear goals):

- Daily farm = the median of the farm figure for the last 7 saved days (needs 3 days with a figure, and a median above 0). Farm comes from the daily Silver cron.
- Silver needed for a refine = attempts x Silver per attempt. Silver per attempt is the total refine spend divided by the refine attempts in the saved days (or the newest cached 24 h window when no saved day has refines yet).
- Attempts for each level, from the refine worn now up to the target: best = 1 try, expected = 1 / chance, worst = the 90th-percentile number of tries. The chance is the level's success rate.
- Days = Silver needed / daily farm, rounded up to 0.1 day. The date shown is the Thailand date of the expected days from now.

Refine success rates are entered by hand in Settings (one box per level, +1 to +20, blank = unknown). The gear estimate says "Add refine success rates in Settings" until every level it needs has a rate. Without 3 days of saved Silver history there is no day estimate.

## Discord Digest

The Digest screen shows items that an external scheduled job saved. The job reads `#kensei` and `#ironfist` in the owner's own browser session and saves a short summary of each new post. The app never calls Discord, never holds a Discord token, and makes no AI calls. Nothing here scrapes Discord.

### Setup

1. Make a token that differs from the app and cron tokens: `openssl rand -hex 24`.
2. Add it to the env file as `DIGEST_TOKEN=<token>`. On the server, the same way as the cron token: `echo "DIGEST_TOKEN=$(openssl rand -hex 24)" | sudo tee -a /var/www/private/lumitools.env >/dev/null`, then `sudo grep DIGEST_TOKEN /var/www/private/lumitools.env` to copy it into the scheduled job. Locally, put it in `.env`.
3. The job sends it as the `X-Digest-Token` header. The app token is refused on this route. Without a usable `DIGEST_TOKEN` (missing, shorter than 24 characters, or `change-me`) the reply is 500 "server not configured".

### POST contract

`POST https://estains-tech.com/apps/lumitools/api/index.php?route=digest` with `X-Digest-Token` and `Content-Type: application/json`. The body holds 1 to 50 items:

| Field | Rule |
|-------|------|
| `id` | 1 to 64 letters, digits, `_` or `-`. Use the Discord message ID: sending the same id again updates that item |
| `channel` | `kensei` or `ironfist` |
| `author` | 1 to 40 characters, no control characters |
| `postedAt` | UTC ISO 8601 such as `2026-12-04T09:15:00Z`, not more than 1 day in the future |
| `summary` | 1 to 3 lines, each 1 to 280 characters, no control characters |
| `link` | starts with `https://discord.com/channels/` or `https://lumivaraonline.com/`, at most 300 characters, no spaces |
| `tags` | any of `skill`, `passive`, `stat`, `gear`, `patch` (may be empty) |

Example body (fictional):

```json
{
  "items": [
    {
      "id": "mock-100200300",
      "channel": "kensei",
      "author": "Mock Scout",
      "postedAt": "2026-12-04T09:15:00Z",
      "summary": ["Oboro Ranbu now hits twice per cast.", "Katana crit damage is up."],
      "link": "https://discord.com/channels/111111111111111111/222222222222222222/333333333333333333",
      "tags": ["skill", "patch"]
    }
  ]
}
```

Send it with curl (keep the token in an environment variable, not in the command history):

```
curl -X POST "https://estains-tech.com/apps/lumitools/api/index.php?route=digest" \
  -H "X-Digest-Token: $DIGEST_TOKEN" -H "Content-Type: application/json" \
  --data-binary @digest.json
```

The reply is `{"ok":true,"saved":1,"affectsBuild":1}`. Every item is checked before anything is saved: one bad item means nothing is saved, and the reply is 400 with the item index and field, for example `{"error":"items[1].channel must be kensei or ironfist"}`. A wrong token gets 401.

### Matching rule

When an item is saved, the server checks it against the build template for the item's channel (the Kensei or Iron Fist template). A name counts when it appears in the summary as whole words, ignoring case:

- skill names, carried passives, weapon types and the set name always count;
- stat names (for example `str`, `agi`) count only for items tagged `stat`;
- a name inside a longer word does not count (`Vigorous` does not match `Vigor`);
- the other job's template is never used.

Matched names are stored with the item and shown as "⚡ Affects your build". Templates are read at save time, so editing a template does not re-check older items. Items posted more than 60 days ago are deleted on every POST.

### Instruction text for the scheduled Claude task

Paste this into the scheduled task. Put the token in the task's own secret or environment setting, not in the instruction text:

```
Read the Discord channels #kensei and #ironfist in the owner's own browser session. The owner is already signed in: do not use any Discord token, API, bot or self-bot, and do not scrape anything outside that session.
Only read posts newer than the last run (keep the last run time in your own notes).
For each new post, write 1 to 3 short plain-English bullet lines (each under 280 characters), pick tags from skill, passive, stat, gear, patch, and note the author, the post time in UTC (ISO 8601 ending in Z) and the post's Discord link (https://discord.com/channels/...). Use the Discord message ID as the id.
Send all the new posts in one request: POST https://estains-tech.com/apps/lumitools/api/index.php?route=digest with the header X-Digest-Token set to the DIGEST_TOKEN value and a JSON body {"items":[...]} of 1 to 50 items.
If the reply is 400, fix only the item named in the error and send again.
Do not post anything on Discord, and skip any post you cannot read rather than guessing.
```

## Updating the app

- Whenever a shell file changes (anything in `public/` the service worker precaches), bump `SHELL_VERSION` in `public/sw.js`. Otherwise phones keep serving the old cached files.
- Cloudflare caches CSS and JS at the edge for up to 4 hours. Purge the cache after a deploy, or wait for the edge copy to expire.
- `sw.js` must never be cached, or phones can miss a new version. Deploy steps 1 (nginx `no-cache`) and 5 (Cloudflare Bypass rule) handle it; both are needed, because Cloudflare's browser cache TTL overrides the origin's `no-cache` on `.js` files.
- nginx: an `add_header` inside a location replaces any server-level `add_header` lines for that location. If the site later gets security headers, repeat them in the `sw.js` location.

## Secret scan

1. Install the scanner: `brew install gitleaks`.
2. Turn on the pre-commit secret scan: `git config core.hooksPath .githooks`.
