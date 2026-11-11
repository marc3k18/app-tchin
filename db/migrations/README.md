# Migrations de la base Tchin

Un fichier SQL numéroté par changement de schéma ou de droits : `0002-description-courte.sql`, `0003-...`.

## Appliquer une migration

L'app se connecte avec le compte `tchin`@`localhost`, qui n'a que SELECT, INSERT, UPDATE et DELETE (depuis le 2026-11-11). Les migrations se font donc en root, par le socket, dans le LXC 110 :

    mariadb tchin < /var/www/tchin/db/migrations/0002-description.sql

Ensuite, regénérer le schéma et le commiter avec la migration :

    cd /var/www/tchin
    mariadb-dump --no-data --skip-dump-date --skip-comments tchin | sed -E 's/ AUTO_INCREMENT=[0-9]+//' > db/schema.sql
    git add db && git commit

## Règles

- Ne pas changer les collations existantes.
- Prendre un dump avant (`umask 077; mariadb-dump --single-transaction tchin > /root/tchin-AAAAMMJJ.sql`).
- Lancer `bin/verifier.sh` après.

## Historique

- `0001-droits-tchin.sql` : droits du compte de l'app réduits (déjà appliquée le 2026-11-11, point 5 de la revue).
