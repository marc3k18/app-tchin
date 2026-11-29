# Tchin

Tchin est l'inventaire du bar de Marc : les bouteilles, ce qu'il en reste, ce qu'elles valent et ce qu'il faut racheter.
Lexie, la barmaide (Gemini), propose des cocktails avec ce qu'il y a dans le bar et dans le frigo.
Chaque mardi, l'app relit les fiches de la SAQ : prix, disponibilité et promos, avec une notification quand une bouteille suivie est en promo.
C'est une app personnelle installée sur un téléphone Android (PWA), utilisée quelques fois par année. Un lien invité en lecture seule permet de montrer le bar.
Elle est volontairement simple : PHP sans framework, aucune dépendance, aucune étape de compilation.

## Contexte technique

| Élément | Valeur |
|---|---|
| Serveur | kaifi-home-app : LXC 116 sur Proxmox vm02, Debian 13, non privilégié, DMZ VLAN 20 (172.16.20.12). Serveur partagé avec d'autres applications : voir /opt/kaifi/README.md et /opt/kaifi/projets/tchin.md |
| Accès | `pct enter 116` depuis vm02, ou le MCP « kaifi-home-app » (MetaMCP) |
| Web | Apache 2.4 (mpm_event, proxy_fcgi), écoute seulement sur 127.0.0.1:8080 |
| PHP | 8.6 FPM, OPcache actif, pool propre à Tchin (usager tchin, socket /run/php/tchin.sock, open_basedir, disable_functions) |
| Base | MariaDB 11.8, base `tchin`, compte `tchin`@`localhost` limité à SELECT, INSERT, UPDATE, DELETE (aucun DDL) |
| Exposition | Tunnel Cloudflare seulement (cloudflared), https://tchin.kaifi.ca |
| Code | `/var/www/tchin` (dépôt git, propriétaire root, groupe tchin, lecture seule pour PHP) |
| Écriture PHP | Seulement `/var/www/tchin/storage/` (photos SAQ, image de Lexie) |
| Secrets | `/etc/tchin/tchin.env` (640 root:tchin). Modèle sans valeurs : `deploy/tchin.env.exemple` |
| Sauvegardes | Dump quotidien à 2 h 40 par `/opt/kaifi/bin/sauvegarde-bd` dans `/var/backups/apps/tchin/tchin-N.sql.gz` (N = jour de la semaine, 7 jours), plus vzdump Proxmox du LXC 116 |
| Dépendances | Aucune librairie externe. WebAuthn, CBOR et Web Push sont codés à la main. C'est voulu. |

## Carte du code

| Fichier | Rôle |
|---|---|
| `public/index.php` | Point d'entrée, /sante, aiguillage vers `src/routes/*.php`, contrôle de connexion et invité |
| `src/bootstrap.php` | env(), db(), q(), setting(), session, CSRF, user(), quotas, mots de passe, tentatives |
| `src/config.php` | Réglages de l'administration : conf_defs(), conf(), conf_save(), conf_form() |
| `src/views.php` | page() (gabarit HTML + CSP), composants HTML, icônes (icon()), export et import |
| `src/changelog.php` | Journal des changements et `APP_VERSION` |
| `src/routes/publics.php` | Manifeste PWA, photos publiques `/p/ID-HASH.jpg` |
| `src/routes/connexion.php` | /login, clés d'accès à la connexion, /logout, /changelog, /invite/TOKEN |
| `src/routes/compte.php` | /confirmer, clés d'accès, mot de passe, push, lien invité, /export, /compte |
| `src/routes/bar.php` | /scan/lookup, / (vitrine), /recherche, /qty, /ajouter, /acheter |
| `src/routes/fiche.php` | /niveau, /prix/ID, /photo/ID, /aromes, /note, /b/ID (+ save, delete) |
| `src/routes/lexie.php` | /barmaide-img, /cuisine, /lexie, /lexie/nouveau, /cocktails |
| `src/routes/favoris.php` | /vote, /favoris (+ ajouter, supprimer, imprimer) |
| `src/routes/stats.php` | /stats |
| `src/admin.php` | /admin et toutes ses actions |
| `src/lexie.php`, `src/gemini.php` | Conversation avec Gemini, schéma JSON, garde-fous. Modèle par défaut : `GEMINI_MODELE_DEFAUT` |
| `src/saq.php`, `src/scan.php` | Lecture des fiches SAQ, recherche, code-barres |
| `src/push.php`, `src/webauthn.php` | Web Push et WebAuthn sans librairie |
| `bin/refresh-saq.php` | Cron du mardi (lancé aux 15 minutes, ne travaille qu'une fois, au jour et à l'heure choisis dans l'administration) |
| `bin/essais.sh` | Essais du code dans la copie de travail (syntaxe, tests des fonctions, versions), lancés par `projet-git commit` et `projet-git publier` |
| `bin/verifier.sh` | Vérification de l'application en ligne, lancée par `projet-git publier` après la publication |
| `public/app.js`, `public/app.css`, `public/sw.js` | Interface et service worker |
| `db/schema.sql`, `db/migrations/` | Schéma de la base et migrations (voir `db/migrations/README.md`) |
| `deploy/` | Copies de référence de la configuration du serveur (sans secret) |

Les routes sont des fichiers inclus dans la portée de `index.php` : elles partagent `$path`, `$post`, `$uid`, `$guest`. Chaque bloc `if ($path === ...)` se termine par une sortie (`page()`, `redirect()`, `json_out()`).

## Publier un changement

Règle commune à tous les projets du serveur : `/opt/kaifi/README.md`, section « Git, la règle ». On ne modifie jamais un fichier directement dans `/var/www/tchin`.

1. Ouvrir la copie de travail : `/opt/kaifi/bin/projet-git travail tchin`, puis éditer dans `/root/travail/tchin` (en root).
2. Si `public/app.js` ou `public/app.css` change : augmenter le numéro `?v=` dans `src/views.php` (fonction `page()`) ET dans la liste `STATIC` de `public/sw.js`, et changer `CACHE` dans `public/sw.js`. Sinon le téléphone garde l'ancienne version (cache d'un an et service worker).
3. Ajouter l'entrée au journal : nouvelle version en tête du tableau de `src/changelog.php`, et `APP_VERSION`. Le `CACHE` de `public/sw.js` doit contenir `tchin-v` suivi de cette version.
4. Un commit par changement : `/opt/kaifi/bin/projet-git commit tchin "message"`. Il lance `bin/essais.sh` (syntaxe PHP et JavaScript, tests des fonctions de calcul de `tests/run.php`, concordance des numéros de version) et ne valide rien si un essai échoue.
5. Mettre en production : `/opt/kaifi/bin/projet-git publier tchin`. Il relance les essais, publie, remet les permissions (`root:tchin`, fichiers en 640, dossiers en 750), lance `bin/verifier.sh` (doit finir par « Tout est beau. » : mêmes contrôles, plus l'absence de copies `.bak` et un test de fumée sur Apache local) et pose l'étiquette `v` suivie de la version si elle a monté. Revenir en arrière : `/opt/kaifi/bin/projet-git retour tchin`.
6. Textes de l'interface : français québécois, tutoiement, jamais de tiret long ni de tiret moyen.
7. Toute migration de la base se fait en root, selon `db/migrations/README.md` (le compte de l'app ne peut pas faire de DDL), avec l'accord de Marc et avant de publier le code qui en dépend. Publier ensuite avec `projet-git publier tchin --migrations`.

## Les crons

| Fichier | Quand | Ce qu'il fait |
|---|---|---|
| `/etc/cron.d/tchin-saq` (copie : `deploy/cron/tchin-saq`) | Aux 15 minutes, en tchin | `bin/refresh-saq.php` : ne travaille qu'au jour et à l'heure choisis dans l'administration (groupe SAQ), une fois par jour. Journal : `/var/log/tchin-saq.log`. Essai sans rien écrire : `runuser -u tchin -- php bin/refresh-saq.php --dry` |
| `/etc/cron.d/kaifi-sauvegarde-bd` (commun au serveur) | Chaque jour à 2 h 40, en root | Dump de la base dans `/var/backups/apps/tchin/tchin-N.sql.gz` (N = jour de la semaine) |
| `/etc/cron.d/tchin-sessions` (copie : `deploy/cron/tchin-sessions`) | Chaque jour à 4 h 23, en root | `/usr/local/sbin/tchin-sessions-menage` (copie : `deploy/cron/tchin-sessions-menage`) : supprime les sessions anonymes de plus de 24 heures |

Debian efface aussi les sessions inactives depuis 30 jours (`session.gc_maxlifetime` dans le pool `/etc/php/8.6/fpm/pool.d/tchin.conf`; sessions dans `/var/lib/php/sessions-tchin`). C'est pourquoi le réglage « Durée d'une connexion » est limité à 30 jours.

## Sauvegarde et restauration

- **Dump quotidien** (base seulement) : dans le LXC 116, en root :
  `gunzip -c /var/backups/apps/tchin/tchin-N.sql.gz | mariadb tchin`
  Prendre d'abord un dump de l'état actuel : `umask 077; mariadb-dump --single-transaction tchin > /root/tchin-AAAAMMJJ.sql`.
- **vzdump Proxmox** (tout le LXC : code, base, photos, configuration) : restaurer le conteneur 116 depuis la sauvegarde Proxmox (attention : il contient aussi les autres applications du serveur).
- **Instantané** avant une grosse intervention : `pct snapshot 116 nom` sur vm02, retour avec `pct rollback 116 nom` (touche tout le serveur).
- **Export JSON** (page Administration) : pratique pour garder une copie lisible, mais ce n'est pas une sauvegarde complète. L'import reprend les bouteilles, les cocktails et l'historique des prix. Il ne reprend pas les mouvements, les statistiques, la courbe de valeur, les réglages ni les photos.

## Configuration du serveur (copies dans `deploy/`)

| Copie | Fichier réel |
|---|---|
| `deploy/apache/tchin.conf` | `/etc/apache2/sites-enabled/tchin.conf` |
| `deploy/php/tchin.conf` | `/etc/php/8.6/fpm/pool.d/tchin.conf` (pool durci : usager tchin, open_basedir, disable_functions, durée des sessions, limites de téléversement) |
| `deploy/cron/*` | `/etc/cron.d/*` et `/usr/local/sbin/tchin-sessions-menage` |
| (serveur) | Mises à jour automatiques : `/etc/apt/apt.conf.d/52kaifi-unattended`, commun au serveur |
| `deploy/tchin.env.exemple` | `/etc/tchin/tchin.env` : les noms des clés seulement. Ne jamais copier le vrai fichier dans le dépôt. |

Ce sont des copies de référence : modifier le fichier réel sur le serveur, puis recopier ici.

## Choix assumés

- Aucune dépendance : pas de Composer, pas de npm, pas de framework, pas de compilation. WebAuthn, CBOR et Web Push sont codés à la main.
- Le bar est partagé entre les usagers : il n'y a qu'un inventaire.
- Le compte MariaDB de l'app n'a pas de DDL. Les migrations se font en root.
- Apache n'écoute que sur 127.0.0.1 : tout passe par le tunnel Cloudflare.
- Toutes les requêtes SQL passent par `q()` (requêtes préparées) et toutes les sorties HTML par `e()`. CSP stricte, sans script en ligne.
- Les icônes de l'interface sont des SVG au trait faits maison (`icon()` dans `src/views.php`). Les émojis restent dans le contenu : textes de Lexie, boutons de suggestion, notifications.

## Licence

Logiciel privé de Marc (marc3k18). Tous droits réservés : voir `LICENSE`.

Aucun composant de tiers dans le dépôt : tout le code est écrit pour Tchin. L'application appelle des services externes,
chacun selon ses propres conditions : l'API Gemini de Google (Lexie), les fiches publiques de la SAQ et Cloudflare (tunnel, Turnstile).
