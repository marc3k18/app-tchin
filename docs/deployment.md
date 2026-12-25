# Deployment and operations

This guide describes a production setup like the one Tchin runs on: a small Debian container, Apache bound to
localhost, a dedicated PHP-FPM pool and a Cloudflare Tunnel in front. Adapt paths and names to your own server.

## Reference architecture

| Component | Setup |
|---|---|
| Host | Debian, unprivileged container or VM, ideally on an isolated network segment |
| Web server | Apache 2.4 (`mpm_event`, `proxy_fcgi`), listening on `127.0.0.1:8080` only (`deploy/apache/tchin.conf`) |
| PHP | PHP-FPM with OPcache and a pool dedicated to Tchin: own user, socket, `open_basedir`, `disable_functions` (`deploy/php/tchin.conf`) |
| Database | MariaDB, database `tchin`, app account limited to SELECT, INSERT, UPDATE, DELETE (no DDL) |
| Exposure | Cloudflare Tunnel (`cloudflared`) only; nothing listens on a public interface. Set `TRUST_CLOUDFLARE=1` in the environment file so the visitor IP comes from `CF-Connecting-IP` |
| Code | `/var/www/tchin`, owned by root, group of the PHP user, read-only for PHP |
| Writable by PHP | `/var/www/tchin/storage/` only (SAQ photos, bartender image) |
| Secrets | `/etc/tchin/tchin.env` (mode 640, root and the PHP group). Template: `deploy/tchin.env.example` |
| Inventory API (optional) | `API_TOKEN` in the environment file (`openssl rand -hex 32`) and `CGIPassAuth On` in the virtual host, so the [Home Assistant integration](https://github.com/marc3k18/ha-tchin) can read `/api/inventory` |

## Reference configuration files

The files in `deploy/` are reference copies without secrets. Edit the real file on the server, then copy it back here.

| Copy in the repository | File on the server |
|---|---|
| `deploy/apache/tchin.conf` | `/etc/apache2/sites-enabled/tchin.conf` |
| `deploy/php/tchin.conf` | `/etc/php/<version>/fpm/pool.d/tchin.conf` |
| `deploy/cron/tchin-saq` | `/etc/cron.d/tchin-saq` |
| `deploy/cron/tchin-sessions` | `/etc/cron.d/tchin-sessions` |
| `deploy/cron/tchin-sessions-cleanup` | `/usr/local/sbin/tchin-sessions-cleanup` |
| `deploy/logrotate/tchin` | `/etc/logrotate.d/tchin` |
| `deploy/tchin.env.example` | `/etc/tchin/tchin.env` (key names only: never commit the real file) |

## Scheduled jobs

| Job | When | What it does |
|---|---|---|
| `tchin-saq` | Every 15 minutes, as the PHP user | Runs `bin/refresh-saq.php`, which only runs once a week (again 15 minutes later if it crashed), on the day and at the time chosen in the admin page. Dry run: `runuser -u tchin -- php bin/refresh-saq.php --dry` |
| `tchin-sessions` | Daily at 4:23, as root | Deletes anonymous PHP sessions older than 24 hours |
| Database dump | Daily (your backup tool) | `mariadb-dump --single-transaction tchin \| gzip` into a rotating backup folder |

PHP also deletes sessions idle for longer than `session.gc_maxlifetime` (30 days in the pool file).
That is why the "Durée d'une connexion" setting is capped at 30 days.

## Releasing a change

1. Work in a separate working copy, never directly in the deployed folder.
2. If `public/app.js` or `public/app.css` changes, bump the `?v=` number in `src/views.php` (`page()`) **and** in the
   `STATIC` list of `public/sw.js`. Static files are cached for a year and kept by the service worker: without a bump,
   phones keep the old version.
3. Add the release at the top of `changelog()` in `src/changelog.php`, update `APP_VERSION`, and set `CACHE` in
   `public/sw.js` to `tchin-v` followed by that version.
4. Run `bash bin/test.sh` (syntax, unit tests, version consistency) and commit.
5. Apply any database migration first, as root (see `db/migrations/README.md`).
6. Deploy, reset permissions (`root:<php group>`, files 640, folders 750), then run `bin/smoke-test.sh`.
   It must end with "All good." Tag the release `v<version>` and push the tag.

## Backup and restore

- **Database dump**: restore with `gunzip -c tchin-N.sql.gz | mariadb tchin`. Take a dump of the current state first:
  `umask 077; mariadb-dump --single-transaction tchin > tchin-YYYYMMDD.sql`.
- **Full snapshot**: a container or VM snapshot covers code, database, photos and configuration.
- **JSON export** (admin page): a readable copy, not a full backup. Import restores bottles, cocktails and price
  history. It does not restore movements, statistics, the value history, settings or photos.
