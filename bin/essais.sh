#!/bin/bash
# Essais du code de Tchin : syntaxe, tests des fonctions, versions des fichiers statiques.
# Lancé par « projet-git commit tchin » et « projet-git publier tchin » dans la copie de travail (/root/travail/tchin).
# Ne teste que les fichiers du dossier où il se trouve : aucune requête sur l'application en ligne, rien d'écrit dans la base
# (tests/run.php lit la base au besoin, n'écrit rien). La vérification de l'application en ligne, c'est bin/verifier.sh,
# après la publication.
# Usage : bash bin/essais.sh   (finit par « Essais réussis. », code de sortie non nul au premier échec)
set -uo pipefail
cd "$(dirname "$0")/.." || exit 1
ok() { printf '  ok    %s\n' "$*"; }
ko() { printf '  ÉCHEC %s\n' "$*" >&2; exit 1; }

echo "1. Syntaxe"
n=0
while IFS= read -r -d '' f; do
    out=$(php -l "$f" 2>&1) || ko "$f : $out"
    n=$((n + 1))
done < <(find public src bin tests -name '*.php' -print0)
[ "$n" -gt 0 ] || ko "aucun fichier PHP trouvé"
ok "php -l sur $n fichiers"
command -v node >/dev/null || ko "node absent : installe le paquet nodejs pour vérifier le JavaScript"
for f in public/*.js; do node --check "$f" 2>/dev/null || ko "syntaxe JavaScript : $f"; done
ok "node --check sur les fichiers JavaScript"

echo "2. Tests des fonctions"
out=$(php tests/run.php 2>&1) || ko "tests des fonctions : $out"
! printf '%s\n' "$out" | grep -qE '(Notice|Warning|Deprecated):' || ko "avertissement PHP pendant les tests : $(printf '%s\n' "$out" | grep -m3 -E '(Notice|Warning|Deprecated):')"
ok "tests des fonctions : $(printf '%s\n' "$out" | tail -1)"

echo "3. Versions des fichiers statiques"
vs=$(grep -oE 'app\.(css|js)\?v=[0-9]+' src/views.php | sort -u)
[ "$(printf '%s\n' "$vs" | grep -c .)" = 2 ] || ko "src/views.php doit contenir une version de app.css et une de app.js"
for v in $vs; do
    grep -qF "$v" public/sw.js || ko "$v est dans src/views.php mais pas dans public/sw.js"
done
ver=$(grep -oP "const APP_VERSION = '\K[^']+" src/changelog.php)
[ -n "$ver" ] || ko "APP_VERSION introuvable dans src/changelog.php"
grep -qF "tchin-v$ver" public/sw.js || ko "le CACHE de public/sw.js ne contient pas tchin-v$ver"
ok "$(echo $vs) et tchin-v$ver concordent"

echo "Essais réussis."
