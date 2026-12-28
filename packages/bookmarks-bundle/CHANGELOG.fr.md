<!-- phil-dev source-sha256=cdfcbbbe4ed7b8cbb27a03b97914eba5fdef258309e5b8eeecf41c82dac12c26 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/bookmarks-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.0-alpha.

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne ; elle s'arrête si deux d'entre elles ne diffèrent que par des
espaces finales. Voir [Mise à niveau depuis 0.3](doc/fr/installation.md#mise-à-niveau-depuis-03). Sur PostgreSQL, il n'y
a rien à exécuter.

### Modifié

- `doctrine/dbal` passe des dépendances de développement aux dépendances : l'écouteur des clés lit ses plateformes.
  L'ORM l'installe déjà.

### Corrigé

- Les pages n'ont plus de style écrit dans leur code, qu'une politique de sécurité du contenu stricte refusait : leur
  apparence vient de `public/bookmarks.css`, que `assets:install` publie.
- Les pages suivent le thème sombre de la personne, et une longue adresse se coupe au lieu d'élargir une page de 320
  pixels.
- Un tableau large défile dans son propre cadre, que le clavier atteint, au lieu d'élargir la page.

### Sécurité

- Sur MySQL et MariaDB, `ann` ne lit, ne change, n'exporte ni n'efface plus les signets et les listes d'`Ann`, et la
  page `a` ne passe plus pour la page `A` : ces colonnes ne fixaient aucune collation, si bien qu'elles ignoraient la
  casse et les accents. `BinaryKeysListener` leur donne `utf8mb4_bin`.
- Ce qui est à un membre n'est jamais lu ni enlevé sous un identifiant qui ne diffère que par des espaces finales, que
  `utf8mb4_bin` ignore : garder une page pour le second des deux lève la `UniqueConstraintViolationException` de
  Doctrine quand le premier la garde.

## 0.3.0-alpha - 2026-12-26

### Ajouté

- `BookmarksPrivacy` : avec `phil/privacy-bundle` 0.6.4 ou plus récent, les signets et les listes d'un membre font partie
  de ses demandes d'accès et d'effacement, qui les laissaient de côté tant que l'application n'écrivait pas les siens.
- `BookmarkMaintenance::export()` donne la date de partage d'une liste (`shared_at`) et celle de l'envoi d'un rappel
  (`reminded_at`).
- `BookmarkFiles::omissions()` dit quels signets le fichier exporté laisse de côté faute d'adresse, et lesquels il
  contient sans leur rappel ; `@PhilBookmarks/export.html.twig` les montre avant le téléchargement. L'export les
  laissait de côté sans le dire. Voir [Fichiers de signets](doc/fr/bookmark-files.md#lexport).
- `Bookmarks::add()` prend `note` et `listId`, écrits avec le signet.

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.4.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- Un import qu'arrête un abonné de `BookmarkAdded` ne perd plus la note et la liste du signet où il s'est arrêté :
  l'import relancé le laissait sans elles, comme déjà gardé. Voir
  [Fichiers de signets](doc/fr/bookmark-files.md#limport).

## 0.2.1-alpha - 2026-12-22

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-11

### Ajouté

- `BookmarkFiles` : l'aperçu, l'import et l'export des fichiers de signets Netscape des navigateurs. Une note garde ses
  lignes et son lien, même juste avant le suivant ; un dossier devient une liste, trouvée quelle que soit sa casse ou
  créée, les dossiers imbriqués nommés par leur chemin ; deux liens de même titre restent deux signets, dans leur ordre ;
  la date d'un lien est gardée quand elle est passée. Chaque signet importé est privé quoi que dise le fichier, et
  l'aperçu dit quand le fichier marquait un lien public. Rien n'est écrit quand les limites du membre seraient
  dépassées. Le lecteur des fichiers est fuzzé.
- `TargetLinksInterface`, nommée par l'option `links`, entre les adresses d'un fichier et les cibles ; `LinkTargets` par
  défaut, une adresse web étant sa propre cible, du type `link`.
- `Bookmarks::add()` prend la date où une cible a été gardée ailleurs, pour un import ; `Bookmarks::limit()` et
  `allows()`, `BookmarkLists::limit()`.
- Les gabarits Twig `@PhilBookmarks/bookmarks.html.twig`, `shared_list.html.twig`, `import.html.twig` et
  `toggle.html.twig`, avec leur propre mise en page et leurs messages anglais et français dans le domaine
  `phil_bookmarks` : les notes s'affichent sur leurs lignes, une liste partagée est écartée des moteurs de recherche et
  n'envoie aucun référent, le bouton porte `aria-pressed` et fonctionne sans JavaScript.

### Modifié

- Une note prend un saut de ligne de Mac OS classique, `\r`, comme un saut de ligne, gardé comme `\n`, au lieu de le
  refuser.

## 0.1.0-alpha - 2026-12-08

### Ajouté

- Des signets privés sur toute cible que l'application nomme par un type et un identifiant, un par membre et par
  cible ; une cible déjà gardée rend son signet ; `toggle()` pour un bouton ; `among()` pour les cibles d'une page,
  200 au plus.
- Le libellé d'un signet, le titre qu'avait sa cible, et `BookmarkMaintenance::targetRemoved()` et
  `targetRelabelled()` : un signet dont la cible a été retirée reste, et le dit, la première date gardée.
- La note d'un membre sur un signet, 1 000 caractères, sauts de ligne permis.
- Des listes nommées, uniques parmi les listes du membre sans égard à la casse ; un signet est dans une liste au plus,
  et supprimer une liste garde ses signets, hors de toute liste.
- Des listes partagées par un lien secret de 256 bits aléatoires en base64url, dont seul le SHA-256 est gardé : le nom
  et les signets, jamais le membre ni les notes, sans les cibles retirées ni celles que la politique cache au lecteur.
- Des rappels datés, dans le futur et dix ans à l'avance au plus, envoyés par `Reminders::sendDue()` et la commande
  `phil:bookmarks:remind` par lots sauvés comme envoyés dans une transaction.
- `TargetPolicyInterface` et `OpenTargetPolicy` ; `target_types` pour borner les types mis en signet.
- Des bornes : 5 000 signets et 100 listes par membre par défaut, des listes de 1 à 200 lignes.
- L'export des listes et des signets d'un membre pour une demande d'accès, et leur effacement.
- Des événements PSR-14 qui ne portent que des identifiants : `BookmarkAdded`, `BookmarkRemoved`,
  `BookmarkReminderDue`.
- `DoctrineBookmarkRepository`, associé par attributs, dont les transactions sont annulées par la connexion pour qu'un
  refus laisse le gestionnaire d'entités ouvert, et `InMemoryBookmarkRepository`, sous un même contrat de tests.
- La configuration `phil_bookmarks`, la documentation dans `doc/` et un banc d'essai.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
- Instants gardés en UTC : chaque colonne de date est associée au type `datetime_utc_immutable` et les requêtes qui
  comparent des instants passent le même type, quel que soit le fuseau du processus PHP.
