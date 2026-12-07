## What changes

## Why

## Checklist
- [ ] `bash bin/test.sh` passes
- [ ] If `public/app.js` or `public/app.css` changed: `?v=` bumped in `src/views.php` and `public/sw.js`
- [ ] New entry in `src/changelog.php` and `APP_VERSION` bumped (matching `CACHE` in `public/sw.js`)
- [ ] Any schema change comes with a migration in `db/migrations/` and an updated `db/schema.sql`
- [ ] UI text is in Québec French, using "tu", without em or en dashes
