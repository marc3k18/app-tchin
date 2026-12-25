<?php
declare(strict_types=1);

const APP_VERSION = '1.20.1';

/** Changelog shown in the app (French UI text), most recent version first. */
function changelog(): array
{
    return [
        ['1.20.1', '2026-12-25', [
            'Home Assistant et la page « À sec » comptent maintenant les bouteilles à racheter de la même façon : les bouteilles que tu n\'aimes pas et celles dont tu as un double en stock ne comptent plus.',
            'Prix SAQ : si la mise à jour plante en route, elle réessaie 15 minutes plus tard au lieu d\'attendre la semaine suivante. Une fiche SAQ sans prix n\'efface plus le dernier prix connu.',
            'Lien invité : il est annulé dès que le mot de passe du compte change ou qu\'une clé d\'accès est retirée.',
            'Lecteur d\'écran : les réponses de la barmaide sont annoncées, la page active du menu est indiquée et les champs ont tous un nom.',
            'Très petits écrans : les pages ne débordent plus sur le côté.',
        ]],
        ['1.20.0', '2026-12-10', [
            'Home Assistant : Lexie, ton assistante vocale de la maison, peut maintenant lire tout ton inventaire (quantités, prix, pastilles, degré d\'alcool, notes, à sec, à goûter) grâce à l\'intégration Tchin pour Home Assistant.',
            'L\'accès se fait par une adresse en lecture seule protégée par un jeton secret (API_TOKEN dans le fichier d\'environnement). Sans jeton, elle n\'existe pas. Un mauvais jeton est noté dans le journal des connexions sous « api token ».',
        ]],
        ['1.19.5', '2026-12-10', [
            'Scanner plus rapide : Tchin vérifie le code-barres directement auprès de la SAQ et ne charge que la bonne fiche, au lieu de jusqu\'à six.',
            'Mise à jour SAQ du mardi : la note des clients arrive avec les autres détails, donc une requête de moins par bouteille.',
            'Connexion : le message d\'erreur est le même que le mot de passe soit bon ou non quand la connexion par mot de passe est désactivée. Il rappelle d\'utiliser ta clé d\'accès.',
            'Un lien vers Lexie venant d\'ailleurs remplit seulement le champ, sans envoyer le message. Le bouton Lexie d\'une fiche envoie toujours la question tout de suite.',
            'L\'adresse IP des visiteurs (limite de tentatives, journal des connexions) n\'est lue dans l\'en-tête de Cloudflare que si le serveur le permet (TRUST_CLOUDFLARE).',
        ]],
        ['1.19.4', '2026-12-10', [
            'Pages plus rapides : les réglages sont lus en une seule fois par page au lieu d\'un à la fois (la page Administration en faisait plus de 50).',
            'Réglages : un interrupteur que tu as désactivé (une notification, par exemple) affiche maintenant le ● « Modifié » et le bouton pour remettre la valeur par défaut.',
            'Changer ton mot de passe : les essais du mot de passe actuel comptent maintenant dans la limite de tentatives, comme à la connexion.',
            'Les adresses des photos de bouteilles sont maintenant protégées par une clé secrète propre à ton serveur.',
            'Lexie : une réponse incomplète de Gemini ne fait plus planter la conversation.',
        ]],
        ['1.19.3', '2026-12-07', [
            'Le code et la documentation sont maintenant en anglais, pour le dépôt public sous licence MIT. L\'app reste en français et rien ne change à l\'usage.',
            'L\'adresse de l\'app se règle dans le fichier d\'environnement (APP_URL) au lieu d\'être écrite dans le code.',
        ]],
        ['1.19.2', '2026-11-25', [
            'Ajout par la SAQ : le format, le degré d\'alcool, le pays, la région, le producteur, la couleur, la catégorie et la pastille de goût sont de nouveau remplis. La SAQ ne les met plus dans sa page produit, Tchin les lit maintenant directement dans son catalogue.',
            'Scanner : une bouteille est reconnue même quand la SAQ a changé son code-barres (les anciens codes sont vérifiés aussi).',
        ]],
        ['1.19.1', '2026-11-14', [
            'Scanner : si la connexion coupe ou que ta session est expirée, un message clair s\'affiche, avec le bouton Recharger quand il faut te reconnecter.',
            'Recherche globale : les cocktails ont la même icône au trait que le reste de l\'app.',
            'Clés d\'accès : une réponse mal formée est refusée proprement.',
        ]],
        ['1.19.0', '2026-11-14', [
            'Session expirée ou réseau coupé : toucher +, −, une étoile, un niveau, un arôme ou le frigo affiche maintenant un message clair, avec un bouton Recharger quand il faut te reconnecter. Avant, rien ne se passait et rien n\'était enregistré.',
            'Mise à jour SAQ du mardi : une bouteille ou une notification en erreur ne bloque plus les autres. Elle apparaît dans « Pas de réponse de la SAQ ».',
            'Icônes : de vraies icônes au trait, de la couleur du texte, à la place des émojis (navigation, menu, fiche, Barmaide, Mon compte, administration). Les émojis restent dans les messages de Lexie et les suggestions.',
            'Fiche : les arômes de dégustation sont enfin là. Touche ceux que tu sens, ils restent choisis. Tes invités voient ceux que tu as choisis.',
            'Fiche d\'une bouteille ajoutée sans la SAQ : tu peux corriger son nom, son format et son degré.',
            'Scanner : une bouteille déjà au bar est reconnue même quand la SAQ garde un autre code-barres, avec +1 et −1. Pendant une recherche lente à la SAQ, les autres pages ne gèlent plus.',
            'Confirmations : la même fenêtre aux couleurs de Tchin partout, aussi pour supprimer une bouteille ou retirer un favori.',
            'Thème sombre déclaré au navigateur : listes déroulantes, sélecteur d\'heure et barres de défilement sont sombres.',
            'Clés d\'accès : seuls les messages prévus pour toi sont affichés, les détails techniques vont au journal du serveur.',
            'Administration : « Durée d\'une connexion » est limitée à 30 jours (le serveur efface les connexions inactives après ce délai). Le texte de l\'import JSON dit exactement ce qu\'il reprend.',
            'En coulisses : moins de requêtes à la base, code mort retiré, un seul modèle Gemini par défaut, tests automatiques des calculs, et un README avec la configuration du serveur.',
        ]],
        ['1.18.0', '2026-11-11', [
            'Sécurité : ajouter ou retirer une clé d\'accès, désactiver le mot de passe ou changer quelque chose dans l\'administration redemande ton mot de passe ou ta clé si ta connexion date de plus de 10 minutes. Le délai se règle dans l\'administration.',
            'Prix payé : « 24,95 » avec une virgule est accepté, avec ou sans $. Un prix invalide affiche un message au lieu d\'être ignoré en silence.',
            'Lexie : pendant qu\'elle réfléchit, les autres pages ne gèlent plus. Si Google est trop lent, elle abandonne après 45 secondes au lieu de te faire attendre deux minutes.',
            'Invités : la limite de messages à Lexie est par lien invité. Rouvrir le lien ne la remet plus à zéro.',
            'Erreurs : une page « Oups » simple au lieu d\'une page blanche. Un texte trop long est coupé au lieu de tout bloquer.',
            'Quantités : deux « −1 » touchés en même temps ne peuvent plus descendre sous zéro.',
            'Le maximum de bouteilles par ajout, la durée du lien invité, la longueur des messages à Lexie et les « bouteilles oubliées » suivent maintenant les réglages de l\'administration. L\'ajout sans la SAQ respecte aussi le maximum.',
            'Boutons cachés : « Fermer la caméra », « Tester » et compagnie n\'apparaissent plus quand ils ne servent à rien.',
            'Bouteilles du même nom : une petite ligne grise (format, couleur ou type) les distingue dans le Bar, les Favoris et la recherche.',
            'Stats et fiches : les courbes ne transforment plus une variation de quelques sous en grosse montée.',
            'Stats : l\'écart avec le prix SAQ compare des bouteilles pleines des deux côtés. Ce qui a été bu ne compte plus comme une perte.',
            'Mon compte : le titre en haut et un ordre plus logique (clés d\'accès, mot de passe, Lexie, lien invité, notifications, installation, déconnexion).',
            'Administration : la liste des usagers est lisible sur téléphone et le bouton « Choisir un fichier » suit le thème sombre.',
            'Barmaide : un fondu à droite montre qu\'il reste d\'autres suggestions à faire glisser. Fiche : un seul bouton Lexie, dans la barre du bas. Bar : moins d\'espace entre les familles.',
        ]],
        ['1.17.4', '2026-11-10', [
            'Lexie : quand « Seulement ce que j\'ai » est décoché, elle donne la vraie recette originale quand on la demande, même s\'il manque des ingrédients.',
        ]],
        ['1.17.3', '2026-11-10', [
            'Lexie : quand Google est surchargé, elle réessaie une fois après 2 secondes avant de passer au modèle de secours.',
        ]],
        ['1.17.2', '2026-11-10', [
            'Liste d\'achat : deux bouteilles du même nom mais de familles différentes (ex. vin rouge et vin blanc) sont surveillées séparément.',
            'Bar : étoiles centrées dans leur pastille.',
        ]],
        ['1.17.1', '2026-11-10', [
            'Liste d\'achat : une bouteille n\'apparaît plus si tu en as une autre du même nom en stock (autre format), si tu ne l\'aimes pas ou si son seuil est à -1.',
            'Alertes promo : plus d\'alerte pour une bouteille que tu n\'aimes pas.',
            'Bar : les étoiles s\'affichent sur la photo, en bas à gauche.',
        ]],
        ['1.17.0', '2026-11-08', [
            'Administration : une soixantaine de réglages sortis du code, en 7 groupes (Lexie, cerveau et voix, moments, invités, bouteilles, SAQ et notifications, sécurité), avec une bulle ? qui explique chacun.',
            'Les instructions de Lexie, son accueil, ses boutons de suggestion et la liste du frigo se modifient dans l\'administration.',
            'Le jour et l\'heure de la mise à jour SAQ se choisissent dans l\'administration.',
            'Mes infos : comment Lexie t\'appelle et si elle te parle au masculin, au féminin ou en neutre. Fini « Marc » écrit dans le code.',
        ]],
        ['1.16.1', '2026-11-08', [
            'Lexie ne parle plus aux invités comme si c\'était Marc.',
            'Plan B : si Google est surchargé, Lexie répond quand même avec le modèle léger.',
            'Lexie tient compte du moment : party jusqu\'à 3 h, fin de nuit, déjeuner, après-midi, soirée.',
            'Fini l\'espace vide en haut de la page dans le navigateur.',
        ]],
        ['1.16.0', '2026-11-08', [
            'Lexie parle! Un bouton 🔊 sur chacun de ses messages, avec la voix française du Canada de ton téléphone.',
            'Interrupteur « Lexie parle » pour qu\'elle lise ses réponses toute seule. Le choix est mémorisé sur l\'appareil.',
        ]],
        ['1.15.2', '2026-11-08', [
            'Historique des prix : une nouvelle ligne seulement quand le prix SAQ change.',
            'Bouton frigo aligné complètement à droite.',
        ]],
        ['1.15.1', '2026-11-08', [
            'Barmaide : un bouton frigo à côté du nom de Lexie ouvre ta liste de cuisine en fenêtre.',
        ]],
        ['1.15.0', '2026-11-08', [
            'Cuisine : fini la liste à taper. Touche les ingrédients que tu as (agrumes, sirops, sodas, crèmerie, épices), ou ajoute les tiens.',
            'Liste de la cuisine complétée : plus de 100 ingrédients en 11 groupes.',
        ]],
        ['1.14.0', '2026-11-08', [
            'Barmaide : interrupteur « Seulement ce que j\'ai ». Activé, Lexie ne propose que des cocktails faisables avec ton stock. Ton choix est mémorisé sur l\'appareil.',
        ]],
        ['1.13.1', '2026-11-08', [
            'Fiche : la note SAQ sous le nom est maintenant un lien vers la page de la bouteille sur saq.com.',
            'Valeur : seulement le prix SAQ et le prix payé.',
            'Section « Ma dégustation » retirée de la fiche.',
        ]],
        ['1.13.0', '2026-11-08', [
            'Nouvelle fiche de bouteille : en-tête avec la photo, tes étoiles et la note des clients SAQ.',
            'Ma dégustation : touche les arômes que tu reconnais (noix, caramel, épicé…).',
            'Niveau en forme de petite bouteille qui se remplit, valeur de la bouteille et mini graphique des prix.',
            'Avec cette bouteille : tes cocktails favoris qui l\'utilisent, et un bouton pour demander une idée à Lexie.',
            'Barre fixe en bas : quantité, lien SAQ et Lexie.',
            'Les invités peuvent ouvrir les fiches, sans rien pouvoir modifier.',
        ]],
        ['1.12.0', '2026-11-08', [
            'Fini les pouces sur les bouteilles : une seule note sur 5 étoiles, à toucher directement sous le nom dans la fiche.',
            '4 ou 5 étoiles : la bouteille est dans tes Favoris, Lexie la privilégie et tu reçois ses promos. 1 ou 2 : Lexie l\'évite.',
            'Tes anciens 👍 sont devenus 4 étoiles et tes 👎, 2 étoiles. Les cocktails gardent leurs pouces.',
        ]],
        ['1.11.0', '2026-11-08', [
            'Recherche globale : la loupe en haut cherche dans tout le bar (même les bouteilles à sec) et dans tes cocktails, pendant que tu tapes.',
            'Filtres du bar plus courts, sur une seule ligne, et cachés quand ils sont vides.',
        ]],
        ['1.10.1', '2026-11-08', [
            'Recherche instantanée dans la vitrine : les bouteilles se filtrent à chaque lettre, sans tenir compte des accents.',
            'Le nombre de bouteilles dans chaque filtre, et un message clair quand un filtre est vide.',
        ]],
        ['1.10.0', '2026-11-08', [
            'Nouvelle vitrine du bar : les bouteilles en grandes photos, 3 par ligne sur le téléphone, avec la quantité, les étoiles, la jauge du niveau et les étiquettes promo et à goûter.',
            'Filtres en pastilles : En stock, Mieux notées, Entamées, En promo, Tout.',
        ]],
        ['1.9.6', '2026-11-08', [
            'Liste du bar : seulement le nombre de bouteilles, les + et − sont dans la fiche.',
            'Confirmation avant d\'ajouter ou d\'enlever une bouteille.',
            'Nouveau bouton « Vide » dans le niveau : la bouteille ouverte est finie, avec confirmation.',
        ]],
        ['1.9.5', '2026-11-07', [
            'Sécurité : sessions coupées partout quand tu changes ton mot de passe ou tes clés, limites d\'utilisation par heure, validation des cocktails reçus, Lexie protégée contre les fausses consignes.',
            'Notifications de test envoyées seulement à tes appareils.',
            'Date d\'ouverture : la fiche dit depuis quand la bouteille est ouverte, et une étiquette ⏳ à goûter apparaît après 90 jours pour le vin, le porto, le vermouth et les crèmes.',
            'Note sur 5 étoiles dans chaque fiche, et un tri « Mieux notées » dans le bar.',
            'Export et import de tes données en JSON dans l\'administration.',
            '📤 Partager un cocktail en belle image.',
            'Chaque mardi, Lexie propose un cocktail avec ta plus vieille bouteille oubliée.',
            '🎟️ Lien invité de 24 h : tes amis voient le bar et jasent avec Lexie, sans rien modifier.',
            'Raccourcis sur l\'icône de l\'app : Scanner, Barmaide, À sec.',
            'Bouton pour fermer la caméra, boutons plus faciles à toucher, meilleure accessibilité.',
        ]],
        ['1.9.4', '2026-11-07', [
            'Notifications réparées : Cloudflare servait une vieille version du service de l\'application.',
            'Sécurité : page d\'installation retirée, PHP et Apache allégés et durcis, robots et sondes bloqués par Cloudflare.',
        ]],
        ['1.9.3', '2026-11-07', [
            'Plus rapide : les fichiers du site restent en cache 1 an chez Cloudflare et dans le téléphone, les photos 30 jours dans le téléphone seulement.',
            'Étiquette 🏷️ Promo à côté du nom dans la liste et dans la fiche.',
            'Les photos des bouteilles sont servies par Cloudflare. La photo de Lexie reste privée.',
        ]],
        ['1.9.2', '2026-11-07', [
            'Gros plan : pince pour zoomer, double-touche pour grossir, glisse pour te promener dans la photo. La page reste normale en fermant.',
        ]],
        ['1.9.1', '2026-11-07', [
            'Touche la photo dans une fiche pour la voir en gros plan. Touche encore pour fermer.',
        ]],
        ['1.9.0', '2026-11-07', [
            'Notifications Android : active-les dans Mes infos pour être averti des promos SAQ.',
            'Alertes promo : chaque mardi, tes bouteilles 👍 et celles à sec sont vérifiées. Une alerte par promo, et une section « En promo à la SAQ » dans À sec.',
            'Mise à jour SAQ déplacée au mardi matin, le lendemain du début de la circulaire.',
            'Valeur du bar dans Stats : valeur au prix SAQ, prix payé, différence, courbe hebdomadaire et les bouteilles les plus précieuses.',
            '🎲 Roulette dans Barmaide : Lexie pige un cocktail faisable tout de suite.',
            'Niveau de la bouteille ouverte (pleine, ¾, ½, ¼) dans chaque fiche, avec une petite jauge dans la liste. À ¼ sur la dernière bouteille, elle passe dans À sec.',
        ]],
        ['1.8.0', '2026-11-07', [
            'Historique des prix : un bouton 📈 à droite des pouces ouvre un graphique et la liste des prix de chaque bouteille.',
            'Le prix SAQ est enregistré chaque dimanche et ton prix payé apparaît sur le graphique.',
            'Historiques plus courts : les mouvements du même jour sont regroupés et le tableau des prix ne montre que les changements.',
        ]],
        ['1.7.1', '2026-11-07', [
            'Scanner : les bouteilles dont le code-barres diffère de celui affiché sur la fiche SAQ sont maintenant reconnues.',
            'Le code-barres scanné est conservé, le prochain scan trouve la bouteille directement.',
        ]],
        ['1.7.0', '2026-11-07', [
            'Barmaide devient un vrai chat avec Lexie : tu lui écris ce qui te tente, elle te répond avec ses recettes.',
            'Suggestions rapides : Surprends-moi, Crémeux d\'hiver, Soirée à 6, Quoi acheter?',
            'Lexie se souvient de la conversation en cours et de tes goûts (👍 et 👎).',
        ]],
        ['1.6.1', '2026-11-07', [
            'La barmaide s\'appelle Lexie (nom modifiable dans l\'administration).',
            'Sa photo est beaucoup plus grande sur le téléphone.',
        ]],
        ['1.6.0', '2026-11-07', [
            'La Barmaide a maintenant un visage, dans une bulle à côté de sa salutation.',
            'Administration : téléverser sa photo ou un GIF animé (gardé animé), ou revenir au dessin.',
        ]],
        ['1.5.1', '2026-11-07', [
            'Logo au fond transparent.',
            'Page de connexion : un seul logo.',
            'En-tête : bouton + Ajouter, pastille à ton initiale pour ton menu, logo plus gros.',
            'Mes infos : bouton pour installer l\'application sur ton téléphone.',
        ]],
        ['1.5.0', '2026-11-07', [
            'À acheter s\'appelle maintenant À sec, à droite du menu.',
            'Menu plus gros, avec icônes, qui tient sur une ligne dans un téléphone.',
            'Favoris : tes boissons 👍 et tes cocktails 👍 au même endroit.',
            'La case Favorite des bouteilles est remplacée par le 👍. Dans À sec, tes 👍 passent en premier.',
        ]],
        ['1.4.4', '2026-11-07', [
            'La Barmaide te salue maintenant comme il se doit.',
        ]],
        ['1.4.3', '2026-11-07', [
            'La page Cocktails s\'appelle maintenant Barmaide.',
            'Icônes dans le menu à ton nom.',
        ]],
        ['1.4.2', '2026-11-07', [
            'Boutons violets, une seule couleur. Le dégradé reste seulement dans le logo et le nom.',
            'Menu : la page active est soulignée au lieu d\'être remplie.',
        ]],
        ['1.4.1', '2026-11-07', [
            'Bouton + en haut pour ajouter une bouteille (scanner, lien SAQ, recherche), retiré du menu.',
            'Menu à ton nom : Mes infos, Stats, Administration et déconnexion.',
        ]],
        ['1.4.0', '2026-11-07', [
            'Nouveau logo de Tchin : icône de l\'app, en-tête et page de connexion.',
            'Nouvelles couleurs tirées du logo : bleu nuit avec un dégradé violet, rose et orange.',
        ]],
        ['1.3.0', '2026-11-07', [
            'Pouce en haut ou en bas sur les bouteilles et les cocktails, à la place des étoiles.',
            'Un 👍 sur un cocktail le garde dans les favoris. Le barman tient compte de tes 👍 et 👎.',
            'Boutons + et − plus petits et plus propres.',
            'Scanner et Ajouter réunis dans une seule page. Le 📷 en haut ouvre la caméra directement.',
            'Administration (⚙️) déplacée en haut, à côté de ton nom. Le menu tient sur la largeur du téléphone.',
            'Prix SAQ : mise à jour chaque dimanche avec le résultat (changements de prix) dans l\'administration. Bouton manuel retiré.',
        ]],
        ['1.2.0', '2026-11-07', [
            'Nouveau : Scanner. La caméra lit le code-barres d\'une bouteille.',
            'Bouteille déjà au bar : +1 ou −1 en un toucher.',
            'Nouvelle bouteille : trouvée directement dans le catalogue de la SAQ, ajoutée après confirmation.',
            'Recherche par nom dans le catalogue de la SAQ (page Ajouter).',
        ]],
        ['1.1.1', '2026-11-07', [
            'Les mentions « VENTE FINALE » et semblables sont retirées du nom des bouteilles.',
            'Les vins sont classés par couleur (Vin rouge, Vin blanc, Vin rosé).',
            'Import de la commande SAQ du 7 novembre : 8 bouteilles ajoutées.',
        ]],
        ['1.1.0', '2026-11-07', [
            'Connexion avec une clé d\'accès : ton pouce, ton visage ou le NIP de ton appareil, sans mot de passe.',
            'Mon compte : ajouter, nommer et retirer tes clés d\'accès.',
            'Option pour désactiver la connexion par mot de passe une fois une clé d\'accès en place.',
            'Administration : voir les clés de chaque usager et les retirer (appareil perdu).',
        ]],
        ['1.0.1', '2026-11-07', [
            'Le serveur web passe de Caddy à Apache (même comportement, moins de dépendances).',
            'Correctif de sécurité : un formulaire envoyé sans jeton est maintenant toujours refusé.',
            'L\'eau et la glace ne sont plus comptées comme ingrédients à acheter dans les cocktails.',
        ]],
        ['1.0.0', '2026-11-07', [
            'Première version de Tchin.',
            'Ajout d\'une bouteille par lien ou code SAQ : nom, photo, prix, format, degré, pays, producteur et pastille de goût remplis automatiquement.',
            'Ajout par le bouton Partager de l\'app SAQ (Tchin installée comme application).',
            'Inventaire par catégorie avec photo, recherche et boutons + et −.',
            'Fiche de bouteille : prix payé, note, notes de dégustation, favorite, historique.',
            'Liste d\'achat selon un seuil par bouteille.',
            'Cocktails avec Gemini : un cocktail maintenant, menu de soirée, quoi acheter. Favoris et carte imprimable.',
            'Statistiques : dépenses par année, bouteilles populaires, bouteilles oubliées.',
            'Administration : usagers (10 maximum), réglages Gemini, journal des connexions, mise à jour des prix SAQ.',
            'Sécurité : Turnstile, blocage après 10 tentatives, vérification des mots de passe fuités, accès du Canada seulement.',
        ]],
    ];
}
