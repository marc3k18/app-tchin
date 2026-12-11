#!/bin/bash
# Post-deploy check for Tchin: syntax, unit tests, static file versions, then a smoke test on the local Apache.
# Usage: bin/smoke-test.sh
# Exits with a non-zero code on the first failure.
# The Host header comes from APP_URL in the environment file (TCHIN_ENV_FILE, default /etc/tchin/tchin.env).
set -u
cd "$(dirname "$0")/.." || exit 1
APP=$(pwd)
BASE=http://127.0.0.1:8080
ENV_FILE=${TCHIN_ENV_FILE:-/etc/tchin/tchin.env}
APP_HOST=$(grep -oP '^APP_URL=\s*https?://\K[^/\s]+' "$ENV_FILE" 2>/dev/null)
[ -n "$APP_HOST" ] || { echo "APP_URL not found in $ENV_FILE" >&2; exit 1; }
HOST="Host: $APP_HOST"
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

ok() { echo "  ok    $*"; }
ko() { echo "  FAIL  $*" >&2; exit 1; }
# req PATH: writes the body to $TMP/b and the headers to $TMP/h, prints the HTTP status
req() { curl -s -m 15 -o "$TMP/b" -D "$TMP/h" -w '%{http_code}' -H "$HOST" "$BASE$1"; }
expect() { # expect PATH CODE
    local c; c=$(req "$1")
    [ "$c" = "$2" ] || ko "$1 answers $c instead of $2"
    ok "$1 answers $2"
}

echo "1. Syntax and unit tests"
n=0
while IFS= read -r -d '' f; do
    out=$(php -l "$f" 2>&1) || ko "$f: $out"
    n=$((n + 1))
done < <(find "$APP/public" "$APP/src" "$APP/bin" "$APP/tests" -name '*.php' -print0)
[ "$n" -gt 0 ] || ko "no PHP file found"
ok "php -l on $n files"
if command -v node >/dev/null; then
    for f in "$APP"/public/*.js; do
        node --check "$f" 2>"$TMP/e" || ko "$f: $(head -3 "$TMP/e")"
    done
    ok "node --check on the JavaScript files"
else
    echo "  (node missing: JavaScript syntax not checked)"
fi
php "$APP/tests/run.php" > "$TMP/t" 2>&1 || ko "unit tests: $(cat "$TMP/t")"
ok "unit tests: $(tail -1 "$TMP/t")"

echo "2. No backup copies in the app"
bak=$(find "$APP/public" "$APP/src" "$APP/bin" -name '*.bak*' -print -quit)
[ -z "$bak" ] || ko "backup copy found: $bak (git is the history)"
ok "no .bak file"

echo "3. Static file versions"
# Static files are cached for a year and kept by the service worker: a forgotten bump leaves the old code on the phone.
vs=$(grep -oE 'app\.(css|js)\?v=[0-9]+' "$APP/src/views.php" | sort -u)
[ "$(echo "$vs" | grep -c .)" = 2 ] || ko "src/views.php must contain one version of app.css and one of app.js"
for v in $vs; do
    grep -qF "$v" "$APP/public/sw.js" || ko "$v is in src/views.php but not in public/sw.js"
done
ver=$(grep -oP "const APP_VERSION = '\K[^']+" "$APP/src/changelog.php")
[ -n "$ver" ] || ko "APP_VERSION not found in src/changelog.php"
grep -qF "tchin-v$ver" "$APP/public/sw.js" || ko "CACHE in public/sw.js does not contain tchin-v$ver"
ok "$(echo $vs) and tchin-v$ver match"

echo "4. Smoke test"
expect /login 200
c=$(req /)
[ "$c" = 302 ] || ko "/ answers $c instead of 302"
grep -qiE '^location: (https?://[^/]+)?/login' "$TMP/h" || ko "/ does not redirect to /login"
ok "/ redirects to /login"
expect /manifest.webmanifest 200
expect /sante 200
[ "$(cat "$TMP/b")" = ok ] || ko "/sante does not answer ok"
! grep -qi '^set-cookie' "$TMP/h" || ko "/sante sends a cookie"
ok "/sante answers ok, without a cookie"
c=$(req /api/inventory)
[ "$c" = 401 ] || [ "$c" = 404 ] || ko "/api/inventory without a token answers $c instead of 401 (API on) or 404 (API off)"
! grep -qi '^set-cookie' "$TMP/h" || ko "/api/inventory sends a cookie"
ok "/api/inventory without a token answers $c, without a cookie"
for f in /app.css /app.js /sw.js /print.css /favicon.png /icon-192.png /logo-icon.png /logo-tchin.png /barmaide.svg; do
    expect "$f" 200
done

echo "5. Disallowed files are refused"
t="$APP/public/zz-check-$$.php.bak"
echo '<?php // test' > "$t"
c=$(req "/$(basename "$t")")
rm -f "$t"
[ "$c" = 403 ] || [ "$c" = 404 ] || ko "a .bak file in public/ answers $c instead of 403 or 404"
ok "a .bak file in public/ answers $c"

echo "All good."
