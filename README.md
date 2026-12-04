# Lumitools

A personal, mobile-first PWA companion for a Lumivara Online character: gear dashboard and build check, Silver tracker, goal coach and Discord digest.

## Local dev

1. Serve the project with MAMP and open http://localhost:8888/workplaces/lumitools/public/
2. Copy the env template: `cp .env.example .env` (never commit `.env`; see [SECURITY.md](SECURITY.md)).
3. Make a token: `openssl rand -hex 24`, paste it as `APP_ACCESS_TOKEN` in `.env`.
4. Open the app, go to Settings and paste the same token. The app stores it in local storage only.

## Tests

Open http://localhost:8888/workplaces/lumitools/tests/buildcheck.html. The page shows `N passed, M failed`. The tests use fictional fixtures only.

## Build

Run `./build.sh`. It rebuilds `dist/` from `public/` and then checks that no env files, databases, tests, design files, docs or personal terms are inside. It also runs gitleaks if installed. `dist/` is gitignored and is the only folder you upload.

## Deploy

Upload the contents of `dist/` (not the folder itself) to `/apps/lumitools/` on the server.

One-time server setup:

1. Create the env file at `/var/www/private/lumitools.env` with the same keys as `.env.example` and real values. Set `chmod 640` and owner `root:www-data`, so only PHP can read it. Keep it outside the web root.
2. Create `api/data/` inside the app folder, owned by `www-data`. The SQLite file is created there at first run. The deploy never touches this folder.
3. Add the deny rule to the nginx server block that serves the app (in `/etc/nginx/sites-enabled/`, edited with `sudo nano`):

   ```
   # ^~ prefix rules win over regex locations like `location ~ \.php$`,
   # so PHP files in these folders are denied instead of executed.
   location ^~ /apps/lumitools/api/lib/  { deny all; }
   location ^~ /apps/lumitools/api/data/ { deny all; }
   location ^~ /apps/lumitools/api/mock/ { deny all; }
   ```

4. Test and reload: `sudo nginx -t && sudo systemctl reload nginx`.
5. Check that the private folders return 403: `curl -sI https://<your-domain>/apps/lumitools/api/lib/config.php` (repeat for `data` and `mock`).

When deploying with `rsync --delete`, exclude `api/data/` so the server's database folder is never removed.

## Updating the app

- Whenever a shell file changes (anything in `public/` the service worker precaches), bump `SHELL_VERSION` in `public/sw.js`. Otherwise phones keep serving the old cached files.
- Cloudflare caches CSS and JS at the edge for up to 4 hours. Purge the cache after a deploy, or wait for the edge copy to expire.

## Secret scan

1. Install the scanner: `brew install gitleaks`.
2. Turn on the pre-commit secret scan: `git config core.hooksPath .githooks`.
