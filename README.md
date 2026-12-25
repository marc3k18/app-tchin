# Tchin

[![CI](https://github.com/marc3k18/app-tchin/actions/workflows/ci.yml/badge.svg)](https://github.com/marc3k18/app-tchin/actions/workflows/ci.yml)
[![Version](https://img.shields.io/github/v/tag/marc3k18/app-tchin?sort=semver&label=version)](https://github.com/marc3k18/app-tchin/tags)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

**Tchin** is a self-hosted home bar inventory app. It tracks your bottles, how much is left in each one,
what they are worth and what needs to be bought again. Lexie, a virtual bartender powered by Google Gemini,
suggests cocktails based on what is actually in your bar and your fridge.

It is built for Québec: product data, prices and promotions come from the [SAQ](https://www.saq.com) catalogue,
and the user interface is in Québec French. The code and documentation are in English.

> Tchin is a personal project. It is not affiliated with, endorsed by or connected to the SAQ or Google.

## Features

- **Inventory**: add bottles by scanning a barcode, pasting a SAQ link or typing a product code. Name, format, alcohol, country, region, producer, colour, taste profile and photo are filled in automatically. Bottles can also be added by hand.
- **Levels and value**: track the fill level of opened bottles, the price paid versus the SAQ price, and the total value of the bar over time.
- **Shopping list**: bottles at or below their threshold go to the "À sec" list.
- **Lexie, the bartender**: a chat that proposes recipes using only the bottles in stock (or tells you what to buy), respects your likes and dislikes, adapts to the time of day and season, and can read its answers aloud.
- **Weekly SAQ refresh**: prices, availability, promotions and customer ratings are refreshed once a week, with a push notification when a favourite or empty bottle goes on sale.
- **Favourites**: rate bottles and cocktails, keep favourite recipes and print a cocktail menu.
- **Statistics**: most valuable and most used bottles, forgotten bottles, value history.
- **Guest link**: a time-limited, read-only link to show your bar (and chat with Lexie) without an account.
- **Security**: passkeys (WebAuthn), Argon2id passwords checked against Have I Been Pwned, Cloudflare Turnstile on login, login and API rate limits, re-confirmation before sensitive actions, strict CSP, CSRF protection on every form.
- **Home Assistant**: an optional read-only inventory API lets the [Tchin integration for Home Assistant](https://github.com/marc3k18/ha-tchin) show the bar as sensors and answer voice questions ("Do I have any gin left?").
- **Installable PWA** with an offline cache for static files and Web Push notifications.
- **Admin page**: users, Lexie's personality and limits, Gemini model, SAQ refresh schedule, security limits; JSON export and import.

## Tech stack

| Layer | Choice |
|---|---|
| Backend | PHP 8.3+ (no framework, no Composer dependencies) |
| Database | MariaDB 10.11+ |
| Frontend | Server-rendered HTML, vanilla JavaScript, one CSS file, service worker |
| AI | Google Gemini API (structured JSON output) |
| Integrations | SAQ public catalogue (GraphQL), Cloudflare Turnstile, Web Push |

There is no build step and no third-party library: WebAuthn, CBOR and Web Push (RFC 8030, 8291, 8292) are implemented
in plain PHP on top of OpenSSL. This is deliberate, to keep the attack surface and the maintenance burden small.

## Getting started

### Requirements

- PHP 8.3 or newer with the `pdo_mysql`, `curl`, `gd`, `openssl` and `mbstring` extensions
- MariaDB 10.11 or newer
- A web server that routes every request that is not a static file to `public/index.php` (an Apache example is in `deploy/apache/`)
- HTTPS on a real host name: passkeys, service workers and Web Push only work over HTTPS
- Cloudflare Turnstile keys for the login page (free; for local development use Cloudflare's
  [test keys](https://developers.cloudflare.com/turnstile/troubleshooting/testing/))
- A Google Gemini API key, for Lexie

### Install

1. Clone the repository, for example into `/var/www/tchin`.
2. Create the database and an app account limited to data access:

   ```sh
   mariadb -e "CREATE DATABASE tchin CHARACTER SET utf8mb4;
               CREATE USER 'tchin'@'localhost' IDENTIFIED BY 'change-me';"
   mariadb tchin < db/schema.sql
   mariadb tchin < db/migrations/0001-app-privileges.sql
   ```

3. Copy `deploy/tchin.env.example` to `/etc/tchin/tchin.env` (or point the `TCHIN_ENV_FILE` environment variable
   to another path), fill in the values and restrict it (`chmod 640`).
4. Make `storage/` writable by the PHP user. It holds the downloaded SAQ photos and the bartender image.
5. Point your web server's document root to `public/`. Reference configurations for Apache, PHP-FPM and cron are in `deploy/`.
6. Create the first admin account. The admin page manages users afterwards; for the very first one, generate a
   password hash and insert it from the `mariadb tchin` client:

   ```sh
   php -r 'echo password_hash($argv[1], PASSWORD_ARGON2ID), PHP_EOL;' 'your-long-password'
   ```

   ```sql
   INSERT INTO users (username, is_admin, pass_hash) VALUES ('admin', 1, '<paste the hash here>');
   ```

7. Install the cron jobs from `deploy/cron/` (weekly SAQ refresh and session cleanup).

See [docs/deployment.md](docs/deployment.md) for the production setup, backups and the release checklist.

### Configuration

Secrets and connection details live in the environment file (`deploy/tchin.env.example` lists every key).
Everything else, from Lexie's personality to the SAQ refresh schedule, is set in the app's admin page.

| Key | Purpose |
|---|---|
| `APP_URL` | Public URL of the app, e.g. `https://tchin.example.com` (passkeys, push, guest links) |
| `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` | MariaDB connection |
| `GEMINI_API_KEY`, `GEMINI_MODEL` | Gemini access for Lexie (can be overridden in the admin page) |
| `TURNSTILE_SITEKEY`, `TURNSTILE_SECRET` | Cloudflare Turnstile on the login page |
| `TRUST_CLOUDFLARE` | `1` when the app is only reachable through Cloudflare: the visitor IP is read from `CF-Connecting-IP`. Leave empty otherwise |
| `API_TOKEN` | Optional. Secret (32+ characters) that turns on the read-only inventory API used by the [Home Assistant integration](https://github.com/marc3k18/ha-tchin). See [Inventory API](#inventory-api) |

### Inventory API

Setting `API_TOKEN` in the environment file turns on one read-only endpoint, used by the
[Home Assistant integration](https://github.com/marc3k18/ha-tchin):

```sh
curl -H "Authorization: Bearer $API_TOKEN" https://tchin.example.com/api/inventory          # every bottle
curl -H "Authorization: Bearer $API_TOKEN" "https://tchin.example.com/api/inventory?stock=1"  # in stock only
```

The JSON answer has a `summary` (bottles, units, value at SAQ price and at price paid, bottles to buy) and a
`bottles` list with every stored field (name, category, taste tag, alcohol, quantity, prices, ratings, notes...)
plus derived flags (`to_buy`, `to_taste`) and the bottle's `url`. Empty fields are left out.

- Without `API_TOKEN` (or with one shorter than 32 characters) the endpoint answers 404.
- No session or cookie is used, and nothing can be written.
- A wrong token answers 401 and is written to the login log as `api token`; after the admin page's attempt limit,
  that IP gets 429 for the lock duration. These entries do not count against the web login.
- At most 600 requests per hour.
- The Apache virtual host needs `CGIPassAuth On` so PHP receives the `Authorization` header (see `deploy/apache/tchin.conf`).

## Development

```sh
bash bin/test.sh
```

runs the PHP and JavaScript syntax checks, the unit tests in `tests/run.php` (helpers, SAQ parsing, Lexie guards,
WebAuthn and Web Push cryptography) and the static file version checks.
The unit tests need a database with the schema loaded (they read settings, never write); CI does the same with a
MariaDB service container. After a deployment, `bin/smoke-test.sh` also checks the live app through the local web server.

See [CONTRIBUTING.md](CONTRIBUTING.md) for conventions and the release checklist.

### Versions

Tchin uses [semantic versioning](https://semver.org). The version is `APP_VERSION` in `src/changelog.php`, shown in
the app's footer, and every release is tagged `vX.Y.Z` ([tags](https://github.com/marc3k18/app-tchin/tags)). The detailed changelog shown to users (in French) is
`changelog()` in the same file, at `/changelog` in the app.

### Project layout

| Path | Role |
|---|---|
| `public/index.php` | Entry point: `/sante` health check, routing to `src/routes/*.php`, login and guest checks |
| `public/app.js`, `public/app.css`, `public/sw.js` | User interface and service worker |
| `src/bootstrap.php` | `env()`, `db()`, `q()`, `setting()`, session, CSRF, `user()`, quotas, passwords, login attempts |
| `src/config.php` | Admin-editable settings: `conf_defs()`, `conf()`, `conf_save()`, `conf_form()` |
| `src/views.php` | `page()` (HTML layout and CSP), HTML components, line icons (`icon()`), export and import |
| `src/changelog.php` | In-app changelog and `APP_VERSION` |
| `src/routes/public.php` | PWA manifest, public photos `/p/ID-HASH.jpg` |
| `src/routes/api.php`, `src/api.php` | Read-only inventory API `/api/inventory` (token, no session) |
| `src/routes/auth.php` | `/login`, passkey login, `/logout`, `/changelog`, `/invite/TOKEN` |
| `src/routes/account.php` | `/confirmer`, passkeys, password, push, guest link, `/export`, `/compte` |
| `src/routes/bar.php` | `/scan/lookup`, `/` (showcase), `/recherche`, `/qty`, `/ajouter`, `/acheter` |
| `src/routes/bottle.php` | `/niveau`, `/prix/ID`, `/photo/ID`, `/aromes`, `/note`, `/b/ID` |
| `src/routes/lexie.php` | `/barmaide-img`, `/cuisine`, `/lexie`, `/lexie/nouveau`, `/cocktails` |
| `src/routes/favorites.php` | `/vote`, `/favoris` (add, remove, print) |
| `src/routes/stats.php` | `/stats` |
| `src/admin.php` | `/admin` and all its actions |
| `src/lexie.php`, `src/gemini.php` | Gemini conversation, JSON schema, guards |
| `src/saq.php`, `src/scan.php` | SAQ product data, search and barcodes |
| `src/push.php`, `src/webauthn.php` | Web Push and WebAuthn, without libraries |
| `bin/refresh-saq.php` | Weekly SAQ refresh (cron) |
| `bin/test.sh`, `bin/smoke-test.sh`, `tests/run.php`, `tests/routes.php` | Checks, unit tests, route tests (access rights) |
| `db/schema.sql`, `db/migrations/` | Database schema and migrations |
| `deploy/` | Reference server configuration (no secrets) |

URL paths, stored setting keys and the recipe JSON format keep their French names: they are part of the
user-facing app and of the stored data.

## Security

Please report vulnerabilities privately as described in [SECURITY.md](SECURITY.md).

## License

Tchin is released under the [MIT License](LICENSE).

The app calls external services, each under its own terms: the Google Gemini API (Lexie), the SAQ's public
product pages and catalogue API, and Cloudflare (Turnstile). The repository contains no third-party code.
