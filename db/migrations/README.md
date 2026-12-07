# Database migrations

One numbered SQL file per schema or privilege change: `0002-short-description.sql`, `0003-...`.

## Applying a migration

The app connects with the `tchin`@`localhost` account, which only has SELECT, INSERT, UPDATE and DELETE.
Migrations are therefore run as root, over the local socket:

    mariadb tchin < db/migrations/0002-description.sql

Then regenerate the schema and commit it together with the migration:

    mariadb-dump --no-data --skip-dump-date --skip-comments tchin | sed -E 's/ AUTO_INCREMENT=[0-9]+//' > db/schema.sql
    git add db && git commit

## Rules

- Do not change existing collations.
- Take a dump first (`umask 077; mariadb-dump --single-transaction tchin > tchin-YYYYMMDD.sql`).
- Apply the migration before deploying the code that depends on it.
- Run `bin/smoke-test.sh` afterwards.

## History

- `0001-app-privileges.sql`: app account reduced to data-only privileges.
