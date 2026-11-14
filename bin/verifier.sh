#!/bin/bash
# Vérification avant publication de Tchin : syntaxe PHP, puis test de fumée sur Apache local.
# Usage : bin/verifier.sh
# Sort avec un code non nul au premier échec. Rien ne se publie si ce script échoue.
set -u
cd "$(dirname "$0")/.." || exit 1
APP=$(pwd)
BASE=http://127.0.0.1:8080
HOST="Host: tchin.kaifi.ca"
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

ok() { echo "  ok    $*"; }
ko() { echo "  ÉCHEC $*" >&2; exit 1; }
# req CHEMIN : écrit le corps dans $TMP/b et les en-têtes dans $TMP/h, affiche le code HTTP
req() { curl -s -m 15 -o "$TMP/b" -D "$TMP/h" -w '%{http_code}' -H "$HOST" "$BASE$1"; }
attend() { # attend CHEMIN CODE
    local c; c=$(req "$1")
    [ "$c" = "$2" ] || ko "$1 répond $c au lieu de $2"
    ok "$1 répond $2"
}

echo "1. Syntaxe PHP"
n=0
while IFS= read -r -d '' f; do
    out=$(php -l "$f" 2>&1) || ko "$f : $out"
    n=$((n + 1))
done < <(find "$APP/public" "$APP/src" "$APP/bin" "$APP/tests" -name '*.php' -print0)
[ "$n" -gt 0 ] || ko "aucun fichier PHP trouvé"
ok "php -l sur $n fichiers"
if command -v node >/dev/null; then
    for f in "$APP"/public/*.js; do
        node --check "$f" 2>"$TMP/e" || ko "$f : $(head -3 "$TMP/e")"
    done
    ok "node --check sur les fichiers JavaScript"
else
    echo "  (node absent : syntaxe JavaScript non vérifiée)"
fi
php "$APP/tests/run.php" > "$TMP/t" 2>&1 || ko "tests des fonctions : $(cat "$TMP/t")"
ok "tests des fonctions : $(tail -1 "$TMP/t")"

echo "2. Aucune copie de sauvegarde dans l'app"
bak=$(find "$APP/public" "$APP/src" "$APP/bin" -name '*.bak*' -print -quit)
[ -z "$bak" ] || ko "copie de sauvegarde trouvée : $bak (git sert d'historique)"
ok "aucun fichier .bak"

echo "3. Versions des fichiers statiques"
# Les fichiers statiques ont un cache d'un an et le service worker les garde : un numéro oublié laisse l'ancien code sur le téléphone.
vs=$(grep -oE 'app\.(css|js)\?v=[0-9]+' "$APP/src/views.php" | sort -u)
[ "$(echo "$vs" | grep -c .)" = 2 ] || ko "src/views.php doit contenir une version de app.css et une de app.js"
for v in $vs; do
    grep -qF "$v" "$APP/public/sw.js" || ko "$v est dans src/views.php mais pas dans public/sw.js"
done
ver=$(grep -oP "const APP_VERSION = '\K[^']+" "$APP/src/changelog.php")
[ -n "$ver" ] || ko "APP_VERSION introuvable dans src/changelog.php"
grep -qF "tchin-v$ver" "$APP/public/sw.js" || ko "le CACHE de public/sw.js ne contient pas tchin-v$ver"
ok "$(echo $vs) et tchin-v$ver concordent"

echo "4. Test de fumée"
attend /login 200
c=$(req /)
[ "$c" = 302 ] || ko "/ répond $c au lieu de 302"
grep -qiE '^location: (https?://[^/]+)?/login' "$TMP/h" || ko "/ ne redirige pas vers /login"
ok "/ redirige vers /login"
attend /manifest.webmanifest 200
attend /sante 200
[ "$(cat "$TMP/b")" = ok ] || ko "/sante ne répond pas ok"
! grep -qi '^set-cookie' "$TMP/h" || ko "/sante envoie un cookie"
ok "/sante répond ok, sans cookie"
for f in /app.css /app.js /sw.js /print.css /favicon.png /icon-192.png /logo-icon.png /logo-tchin.png /barmaide.svg; do
    attend "$f" 200
done

echo "5. Fichiers non autorisés refusés"
t="$APP/public/zz-verif-$$.php.bak"
echo '<?php // test' > "$t"
c=$(req "/$(basename "$t")")
rm -f "$t"
[ "$c" = 403 ] || [ "$c" = 404 ] || ko "un fichier .bak dans public/ répond $c au lieu de 403 ou 404"
ok "un fichier .bak dans public/ répond $c"

echo "Tout est beau."
