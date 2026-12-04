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

One-time server setup. Run these on the droplet. `<app folder>` is the server path of `/apps/lumitools/` under the site's web root.

1. Create the private folder outside the web root, owned by root and readable only by PHP:

   ```
   sudo mkdir -p /var/www/private
   sudo chown root:www-data /var/www/private
   sudo chmod 750 /var/www/private
   ```

2. Create the env file and fill in the keys from `.env.example` with real values:

   ```
   sudo nano /var/www/private/lumitools.env
   sudo chown root:www-data /var/www/private/lumitools.env
   sudo chmod 640 /var/www/private/lumitools.env
   ```

   Generate `APP_ACCESS_TOKEN` on the server with `openssl rand -hex 24`. Use a different token from local dev. The token must be at least 24 characters, and the server returns 500 ("server not configured") if it is empty, shorter than 24 characters, or still `change-me`.

3. Create the SQLite folder inside the app folder, owned by `www-data`. The database file is created there on first run. The deploy never touches this folder:

   ```
   sudo mkdir -p <app folder>/api/data
   sudo chown www-data:www-data <app folder>/api/data
   ```

4. Add the deny rules to the nginx server block that serves the app (in `/etc/nginx/sites-enabled/`, edited with `sudo nano`):

   ```
   # ^~ prefix rules win over regex locations like `location ~ \.php$`,
   # so PHP files in these folders are denied instead of executed.
   location ^~ /apps/lumitools/api/lib/  { deny all; }
   location ^~ /apps/lumitools/api/data/ { deny all; }
   location ^~ /apps/lumitools/api/mock/ { deny all; }
   # Defence in depth: no database file is ever served, even if one lands outside api/data/.
   location ~* \.(sqlite|db)$ { deny all; }
   ```

5. Test and reload: `sudo nginx -t && sudo systemctl reload nginx`.
6. Check that the private folders return 403: `curl -sI https://<your-domain>/apps/lumitools/api/lib/config.php` (repeat for `data` and `mock`).

When deploying with `rsync --delete`, exclude `api/data/` so the server's database folder is never removed.

## Updating the app

- Whenever a shell file changes (anything in `public/` the service worker precaches), bump `SHELL_VERSION` in `public/sw.js`. Otherwise phones keep serving the old cached files.
- Cloudflare caches CSS and JS at the edge for up to 4 hours. Purge the cache after a deploy, or wait for the edge copy to expire.
- `sw.js` must never be cached, or phones can miss a new version. Two places need it:
  (a) nginx, in the same server block as the deny rules: `location = /apps/lumitools/sw.js { add_header Cache-Control "no-cache"; }`. Then `sudo nginx -t && sudo systemctl reload nginx`.
  (b) Cloudflare Cache Rule: URI Path equals `/apps/lumitools/sw.js` → Bypass cache. Cloudflare's browser cache TTL overrides the origin's `no-cache` on `.js` files, so the origin header alone is not enough.

## Secret scan

1. Install the scanner: `brew install gitleaks`.
2. Turn on the pre-commit secret scan: `git config core.hooksPath .githooks`.
