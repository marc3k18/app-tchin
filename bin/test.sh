#!/bin/bash
# Offline checks for Tchin: syntax, unit tests, static file versions.
# Run before every commit (the author's deploy tool runs it on commit and before publishing).
# Only checks the files in this working copy: no request to the live app, nothing written to the database
# (tests/run.php reads the database when needed, never writes). The live check is bin/smoke-test.sh, after deploying.
# Usage: bash bin/test.sh   (ends with "All tests passed.", non-zero exit code on the first failure)
set -uo pipefail
cd "$(dirname "$0")/.." || exit 1
ok() { printf '  ok    %s\n' "$*"; }
ko() { printf '  FAIL  %s\n' "$*" >&2; exit 1; }

echo "1. Syntax"
n=0
while IFS= read -r -d '' f; do
    out=$(php -l "$f" 2>&1) || ko "$f: $out"
    n=$((n + 1))
done < <(find public src bin tests -name '*.php' -print0)
[ "$n" -gt 0 ] || ko "no PHP file found"
ok "php -l on $n files"
command -v node >/dev/null || ko "node is missing: install the nodejs package to check the JavaScript"
for f in public/*.js; do node --check "$f" 2>/dev/null || ko "JavaScript syntax: $f"; done
ok "node --check on the JavaScript files"

echo "2. Unit tests"
out=$(php tests/run.php 2>&1) || ko "unit tests: $out"
! printf '%s\n' "$out" | grep -qE '(Notice|Warning|Deprecated):' || ko "PHP warning during the tests: $(printf '%s\n' "$out" | grep -m3 -E '(Notice|Warning|Deprecated):')"
ok "unit tests: $(printf '%s\n' "$out" | tail -1)"

echo "3. Static file versions"
vs=$(grep -oE 'app\.(css|js)\?v=[0-9]+' src/views.php | sort -u)
[ "$(printf '%s\n' "$vs" | grep -c .)" = 2 ] || ko "src/views.php must contain one version of app.css and one of app.js"
for v in $vs; do
    grep -qF "$v" public/sw.js || ko "$v is in src/views.php but not in public/sw.js"
done
ver=$(grep -oP "const APP_VERSION = '\K[^']+" src/changelog.php)
[ -n "$ver" ] || ko "APP_VERSION not found in src/changelog.php"
grep -qF "tchin-v$ver" public/sw.js || ko "CACHE in public/sw.js does not contain tchin-v$ver"
ok "$(echo $vs) and tchin-v$ver match"

echo "All tests passed."
