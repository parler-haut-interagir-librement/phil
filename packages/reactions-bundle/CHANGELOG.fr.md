<!-- phil-dev source-sha256=38c4667e105b9c70b9e2bd1edf7664c5e2870c9b3454a3a91eba2575d303f399 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/reactions-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.1-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/media-bundle` 0.9, la version mineure qu'ouvre sa branche principale,
  ainsi que 0.8.

## 0.4.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne ; elle s'arrête si deux d'entre elles ne diffèrent que par des
espaces finales. Voir [Mise à niveau depuis 0.3](doc/fr/installation.md#mise-à-niveau-depuis-03). Sur PostgreSQL, il n'y
a rien à exécuter.

### Sécurité

- Sur MySQL et MariaDB, `ann` réagit après `Ann`, et ne lit, n'exporte ni n'efface plus les réactions d'`Ann` ; les
  compteurs du contenu `page:A` ne se mêlent plus à ceux de `page:a` : ces colonnes ne fixaient aucune collation, si
  bien qu'elles ignoraient la casse et les accents. `BinaryKeysListener` leur donne `utf8mb4_bin`.
- Ce qui est à un membre ou sur un contenu n'est jamais lu ni enlevé sous un identifiant qui ne diffère que par des
  espaces finales, que `utf8mb4_bin` ignore : la réaction du second des deux est refusée par `AlreadyReacted`.

## 0.3.0-alpha - 2026-12-26

### Modifié

- **Rupture.** Le bundle exige `phil/ux-kit-bundle` 0.11, dont le bundle est à enregistrer, et nomme les recettes par
  son `phil_ux_kit()`. L'option `phil_reactions.kit_subdirectory`, la classe `KitComponents` et
  la méthode `kit()` du composant disparaissent : écrivez `phil_ux_kit.components.subdirectory` à la place de l'option, et
  `phil_ux_kit()` à la place de `this.kit()` dans un gabarit qui remplace l'un de ceux du bundle.
- Les recettes qu'appellent les gabarits sont déclarées dans `composer.json` : le kit journalise celles que
  l'application n'a pas installées, avec les commandes qui les installent.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- SecurityBundle est trouvé quand il est enregistré, quel que soit l'ordre des bundles. Avec `phil_reactions.access`
  laissé à `null`, ses *voters* sont consultés : réagir était refusé à tout le monde. `TokenCurrentMember` nommé dans
  `current_member` est inscrit : le conteneur s'arrêtait sur un service qui n'existait pas. Après la mise à niveau, une
  application avec SecurityBundle qui n'a pas défini `current_member` le nomme, comme le dit
  [Le membre](doc/installation.md#le-membre) : le conteneur n'est pas construit sans lui.

### Sécurité

- Refuse `phil/media-bundle` avant la 0.8.0-alpha, sa dernière version de sécurité, quand il est installé ; les versions
  antérieures ne sont plus acceptées.

## 0.2.0-alpha - 2026-12-22

### Ajouté

- `user_blocks` nomme le service `UserBlocks` de `phil/user-blocks`, et `content_authors` le `ContentAuthors` qui donne
  l'auteur de chaque contenu : un membre ne réagit plus au contenu d'un membre qui le bloque, ou qu'il bloque, refusé
  comme tout autre refus de l'accès. Le port est `Application\Contract\ReactionInteractions`, l'accès décidant seul
  par `AllReactions` sans lui.

### Modifié

- Les dépendances de développement prennent `phil/media-bundle` 0.7 et `phil/settings-bundle` 0.4, les versions mineures
  publiées le 2026-12-18, et aucune plus ancienne.

### Retiré

- Le kit Shadcn n'est plus pris en charge : `phil/ux-kit-shadcn` quitte les dépendances de développement et les
  suggestions, et les recettes sont testées avec `phil/ux-kit-bundle` seul.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.5-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.

### Sécurité

- Exige `symfony/ux-twig-component` en 3.9.1 : la version de sécurité de Symfony UX du 2026-12-16 l'associe au
  `symfony/ux-live-component` corrigé, qui l'exige, et les versions antérieures ne sont plus acceptées.
  `symfony/ux-twig-component` n'a pas d'avis propre ; les avis de `symfony/ux-live-component` qu'il accompagne :
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` et
  `CVE-2026-153407`.
- Refuse `symfony/security-core` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand
  l'application l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/security-core` `CVE-2026-149612`,
  `CVE-2026-151742` et `CVE-2026-149627`.
- Le README et la page du composant montrent `PhilReactions` dans une boucle avec une `key`, l'identifiant de son
  contenu : sans elle, un Live Component parent nomme chaque enfant par sa position, l'identifiant auquel la somme de
  contrôle de ses propriétés est liée depuis `symfony/ux-live-component` 3.9.1 (`CVE-2026-152722`), et une position
  tient un autre contenu une fois la liste changée.

## 0.1.4-alpha - 2026-12-16

### Modifié

- Les dépendances de développement acceptent `phil/settings-bundle` 0.3, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.2.
- Les dépendances de développement acceptent `phil/media-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.4 et de la 0.5.
- Les dépendances de développement prennent `phil/privacy-bundle` 0.6, la version mineure publiée le 2026-12-11, et
  aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation` et `symfony/routing` en 8.2.2 et `symfony/ux-live-component` en 3.9.1 : les versions
  de sécurité de Symfony et de Symfony UX du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé),
  `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et
  `CVE-2026-150267` ; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ;
  `symfony/ux-live-component` `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`,
  `CVE-2026-152733`, `CVE-2026-152734` et `CVE-2026-153407`.

## 0.1.3-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/stimulus-bundle`, `symfony/ux-live-component`, `symfony/ux-twig-component`), pour son
  durcissement des requêtes auxquelles les composants répondent ; les versions antérieures ne sont plus acceptées.

### Modifié

- Les dépendances de développement acceptent `phil/media-bundle` 0.5, la version mineure de sa branche principale, en
  plus de la 0.4.

## 0.1.2-alpha - 2026-12-02

### Modifié

- Les dépendances de développement acceptent `phil/media-bundle` 0.3, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.

### Corrigé

- Les libellés qui suivent un compte (`reactions.count`, `reactions.names.others`) sont des messages ICU du catalogue
  `phil_reactions+intl-icu`, qui reçoivent `{count}` : un compte de 0 ne fait plus lever au traducteur une
  `InvalidArgumentException`, qui répondait 500, et le français met 0 et une fraction au singulier, comme le demandent
  ses règles de pluriel. Un nombre s'imprime dans le format de la langue (`1,000,000`, `1 000 000`). Une application
  qui redéfinit l'une de ces clés la déplace dans son propre catalogue `phil_reactions+intl-icu`, en ICU MessageFormat.

## 0.1.1-alpha - 2026-11-25

### Ajouté

- `LiveRequestsTest` : le composant à travers les requêtes de LiveComponent 3.8.1, qui ne le sert que sous son nom,
  n'en rend rien sur un 422 levé avant son action, et répond par une redirection sans `X-Live-Url`.

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.3 et `phil/settings-bundle` 0.2, les versions
  mineures de leurs branches principales et aucune plus ancienne, pour que le paquet s'installe seul à côté de ces
  bundles.
- Exige la dernière version mineure de chaque dépendance (`symfony/ux-live-component` 3.8.1, `doctrine/orm` 3.8,
  `doctrine/dbal` 4.6, `twig/twig` 3.31, …) et de chaque dépendance de développement (`doctrine/doctrine-bundle` 3.4,
  `symfony/dom-crawler` 8.2, `symfony/stimulus-bundle` 3.8, `twig/extra-bundle` 3.31) : `symfony/ux-live-component`
  3.8.1 corrige CVE-2026-133774 et CVE-2026-133778.

### Sécurité

- Exige `symfony/ux-live-component` 3.8.1 ou plus récent, qui corrige les avis du 2026-11-24 : une requête groupée sans
  action qui rendait un composant au-delà de son `#[IsGranted]`, et un composant ayant sa propre route encore atteint
  par `/_components` ; `symfony/ux-twig-component` 3.8 ou plus récent à côté.
- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `Reaction` : une réaction d'un membre, nommé par un identifiant stable, à un contenu, nommé par une
  `ResourceReference`, associée à la table `phil_reaction` avec une ligne par membre, contenu et code, son moment
  `reacted_at` une colonne `datetime_utc_immutable` ; changer la seule réaction garde la ligne ;
  `Reaction::member()` refuse un identifiant qui contient `@`, sans l'écrire dans le message ;
  `ReactionsException`, `InvalidReaction` et `AlreadyReacted`.
- `ReactionRepository`, dont `of()` donne les réactions d'un membre à un contenu, la plus ancienne d'abord ;
  `DoctrineReactionRepository`, en simples requêtes sur la connexion, dont le doublon refusé ne ferme aucun gestionnaire
  d'entités, ses moments écrits et relus en UTC ; `InMemoryReactionRepository`, pour les tests, étiqueté `kernel.reset`
  et vidé entre deux requêtes. Les compteurs, les codes qu'un membre a choisis et les premiers membres à réagir sont
  lus pour plusieurs contenus à la fois.
- `ReactionDefinition` et `ReactionGroup` : un code, la clé de traduction d'un libellé, un émoji Unicode ou une image
  avec son texte de remplacement, privée ou non, dans la barre ou dans le sélecteur. Le port `ReactionSource`,
  `DeclaredReactionSource` pour les deux sources de la configuration, et `ReactionCatalog`, lu une fois par requête,
  les sources dans l'ordre que liste le site, au plus 128 réactions.
- `Audience` et `ReactionVisibility` : qui voit les réactions, les compteurs et les noms ; le port `VisibilityPolicy`,
  `ConfiguredVisibility`, et `SettingsVisibility` quand phil/settings-bundle est présent.
- Une réaction privée n'a ni compteur public ni noms : seul le membre qui l'a choisie la voit enfoncée.
- `Reactions` : `react()`, `withdraw()`, d'un code ou de tous, et `eraseContent()`, qui énoncent l'état voulu plutôt
  que de basculer ; l'attribut `phil_reactions.react` interrogé au sujet d'un `ReactionSubject` ; les ports
  `ReactionAccess`, refusé par `DenyingReactionAccess` sans Security, `CurrentMember` et `ReactionThrottle` ;
  `ReactionRefused`, `UnknownReaction` et `TooManyReactions`.
- `ReactionsPerMember` et l'option `per_member` : une réaction par membre et par contenu, qu'une nouvelle remplace, ou
  plusieurs jusqu'à un plafond de 1 à 20, chaque code une seule fois ; `ReactionLimitReached` au-delà, annoncée dans la
  région active et avec la réponse `409` par le formulaire simple ; une course au-delà du plafond garde les réactions
  les plus anciennes ; `ReactionPanel::$full` et une phrase après la barre une fois le plafond atteint.
- `ReactionBoard`, `ReactionPanel`, `ReactionItem`, `PickerGroup` et `ReactorsLine` : ce qu'un lecteur voit d'un
  contenu, avec `preload()` et la fonction Twig `reactions_preload` qui lisent une page de contenus en une requête pour
  chaque chose à savoir, gardée pour une requête et réinitialisée entre deux requêtes d'un *worker* ; le port
  `MemberNames`, et `NoMemberNames` ; les noms de ceux qui ont réagi écrits en une seule liste dans la langue de la page
  par `format_list` de twig/intl-extra, dont le bundle enregistre l'extension quand TwigExtraBundle ne le fait pas.
- `ReactionsComponent`, le Live Component `PhilReactions`, dont les boutons sont ceux d'un formulaire simple ; ses
  propriétés signées, sa région active, son événement de navigateur qui garde synchronisés deux composants d'un même
  contenu.
- `ReactionController` et `ReactionGuard`, avec `config/routes.php` : les mêmes réactions sans JavaScript, par un POST
  dont l'adresse est signée et dont le jeton CSRF sans état est vérifié ; une page qui dit ce qui a arrêté la réaction,
  avec `Retry-After` quand le membre doit attendre.
- `SymfonyThrottle` et le limiteur `phil_reactions` de symfony/rate-limiter, 30 changements par minute par membre par
  défaut.
- Les contrôleurs Stimulus `reactions`, qui garde le focus de ses propres contrôles d'un rendu à l'autre, ne le prend
  jamais à un autre composant du même contenu, et rafraîchit les autres composants d'un contenu, et `picker`, avec sa
  recherche par libellé sans égard à la casse ni aux accents, les touches fléchées, Début, Fin, Échap et un clic
  ailleurs, tous deux chargés à la demande ; `assets/styles/reactions.css` ; leurs chemins écrits dans l'extension
  `asset_mapper` quand AssetMapperBundle est enregistré.
- `KitComponents` et `KitSubdirectoryPass` : les recettes `ReactionButton` et `ReactionPicker` de phil/ux-kit ou de
  phil/ux-kit-shadcn, appelées là où l'application les a installées, d'après le sous-répertoire des composants du
  Symfony UX Toolkit ou l'option `kit_subdirectory`.
- Les événements `ReactionAdded` et `ReactionRemoved`, des identifiants seulement, aussi envoyés sur le bus de messages
  avec `messenger: true`.
- `ReactionsPrivacy` : les réactions d'un membre dans l'exportation et l'effacement de phil/privacy-bundle.
- L'option `current_member`, exigée avec Symfony Security, dont le conteneur ne se construit pas sans elle ;
  `TokenCurrentMember`, nommé là par un site dont les identifiants d'utilisateur sont stables, refuse un identifiant
  contenant `@`.
- `MediaEmojiImages`, `PlainEmojiImages` et le port `EmojiImages` : les images des émojis du site, par adresse ou comme
  médias de phil/media-bundle, toutes demandées à la fois et lues avec `MediaRepository::getMany()` en une seule
  requête.
- `PhilReactionsBundle`, configuré sous `phil_reactions` ; les traductions en anglais et en français ; le banc d'essai
  d'une page de 20 contenus, lue et dessinée comme le fait un *worker*.
