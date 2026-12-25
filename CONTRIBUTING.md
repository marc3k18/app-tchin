# Contributing to Tchin

Thanks for your interest! Tchin is a small personal project, so issues and focused pull requests are the best way to help.

## Ground rules

- **No dependencies.** No framework, no Composer, no npm, no build step. Standard PHP extensions and browser APIs only.
- **Security first.** Every SQL query goes through `q()` (prepared statements), every HTML output through `e()`.
  The Content Security Policy forbids inline scripts: put JavaScript in `public/app.js`.
- **One change per pull request**, with a clear description of what and why.

## Language

- Code, comments, commit messages and documentation are in **English**.
- The user interface, Lexie's prompt and the in-app changelog are in **Québec French**: address the user with "tu",
  and never use em or en dashes.
- URL paths, stored setting keys (`conf_defs()`) and the recipe JSON keys (`nom`, `etapes`, `bouteille_id`, ...)
  stay in French: they are part of the user-facing URLs and of the stored data. Renaming them needs a data migration.

## Code style

- PHP: `declare(strict_types=1);`, 4-space indentation, `snake_case` functions, short focused functions.
- JavaScript: plain ES2022, 2-space indentation, no globals except the few on `window` already in use.
- Routes live in `src/routes/*.php`. They are included in the scope of `public/index.php` and share `$path`, `$post`,
  `$uid` and `$guest`. Each `if ($path === ...)` block must end with an exit (`page()`, `redirect()`, `json_out()`).
- Icons are hand-drawn line SVGs registered in `icon()` (`src/views.php`). Emojis are only used in content.

## Checks

```sh
bash bin/test.sh
```

This needs PHP, Node.js and a MariaDB database with `db/schema.sql` loaded. Point `TCHIN_ENV_FILE` to an environment
file for that database (see `deploy/tchin.env.example`). CI runs the same script on every pull request.

Add a case to `tests/run.php` when you change a pure helper function, and to `tests/routes.php` when you change who can
open a page. The route tests write to the database: run them with `php tests/routes.php` on a database whose name ends
in `_test`, never on a real one.

## Releasing

Follow the checklist in [docs/deployment.md](docs/deployment.md#releasing-a-change): static file versions,
changelog entry, `APP_VERSION` and the service worker `CACHE` must all move together. `bin/test.sh` fails otherwise.

## Database changes

Add a numbered file in `db/migrations/`, regenerate `db/schema.sql` and commit both together.
See [db/migrations/README.md](db/migrations/README.md).
