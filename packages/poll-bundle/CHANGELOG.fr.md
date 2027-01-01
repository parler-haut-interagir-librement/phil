<!-- phil-dev source-sha256=61ef5dc3eb6afecdca73312bcafaebe14b97eb2c07b61ee833d515a73b612ce1 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/poll-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.6.0-alpha.

**À la mise à niveau :** si l'application avait enregistré son propre exportateur ou effaceur sous le nom de module
`polls`, retirez-le : phil/privacy-bundle refuse deux modules du même nom.

### Sécurité

- Avec `phil/privacy-bundle` 0.6.4 ou plus récent, les bulletins d'un membre, ses participations aux sondages anonymes
  et les sondages qu'il a créés font partie de ses demandes d'accès et d'effacement ; ils manquaient aux deux, et un
  effacement déclaré fait laissait sa référence à côté de ses choix. L'effacement retire le membre de ses bulletins, qui
  comptent toujours, supprime ses participations et confie ses sondages à `member:deleted-member`. Voir [Données
  personnelles](doc/fr/anonymity.md#données-personnelles).

### Ajouté

- L'option `privacy.account_kind`, `user` par défaut, pour une application dont les personnes concernées sont de simples
  identifiants, et les ports `VoterRecords` et `CreatorPolls`, que les deux stockages implémentent.
- **Rupture.** `PollRepository` gagne `isInTransaction()`, qu'un magasin de l'application implémente : voir [Mise à
  niveau depuis 0.5](doc/fr/installation.md#mise-à-niveau-depuis-05).

### Corrigé

- Un dépouillement lu dans une transaction n'est plus gardé dans le cache : après une annulation, il était servi pour le
  bulletin suivant, et sur MySQL et MariaDB il pouvait oublier les bulletins des autres.
- Un sondage dont la méthode ne sait pas dépouiller les options est refusé dès sa création, comme `nps` sur une échelle
  de 1 à 5 : il prenait des bulletins, puis ses résultats ne s'ouvraient jamais. Voir [Mise à niveau depuis
  0.5](doc/fr/installation.md#mise-à-niveau-depuis-05) pour les sondages déjà créés.

## 0.5.1-alpha - 2026-12-26

### Modifié

- Les messages d'un bulletin refusé ne prennent plus `role="alert"`, comme les écrit `Field:Error` de
  `phil/ux-kit-bundle` 0.11 : rendus avec la page, ils se lisent par le `fieldset`, qui les nomme.

## 0.5.0-alpha - 2026-12-22

### Modifié

- **Rupture.** Les pages dessinent la recette `Select` de `phil/ux-kit-bundle` là où elles dessinaient
  `NativeSelect`, que le kit y a fondue : installer `select` au lieu de `native-select`. Le contrôle est le même
  `select`, sous le `data-slot` `select`, ses options sous `select-option`.

### Retiré

- Le kit Shadcn n'est plus pris en charge ni testé : le bulletin et les résultats sont dessinés par les seules recettes
  de `phil/ux-kit-bundle`. Les dépendances de développement laissent `symfony/ux-toolkit` et `twig/html-extra`.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.4.4-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.

### Sécurité

- Exige `symfony/ux-twig-component` en 3.9.1 : la version de sécurité de Symfony UX du 2026-12-16 l'associe au
  `symfony/ux-live-component` corrigé, qui l'exige, et les versions antérieures ne sont plus acceptées.
  `symfony/ux-twig-component` n'a pas d'avis propre ; les avis de `symfony/ux-live-component` qu'il accompagne :
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` et
  `CVE-2026-153407`.

## 0.4.3-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-toolkit`, `symfony/ux-twig-component`), pour son durcissement des requêtes
  auxquelles les composants répondent ; les versions antérieures ne sont plus acceptées.

## 0.4.2-alpha - 2026-12-02

### Modifié

- Les dépendances de développement exigent `twig/twig` et `twig/html-extra` 3.31.1 ou plus récent, qui corrige les
  avis sur son bac à sable publiés le 2026-11-24.
- Suggère `ext-intl`, avec laquelle le traducteur met en forme les messages ICU des libellés qui suivent un nombre.

### Corrigé

- Les libellés qui suivent un nombre (`ballot.help.seats`, `results.ballots`, `results.abstentions`, `results.mean`)
  sont des messages ICU du catalogue `phil_poll+intl-icu`, qui reçoivent `{count}` : un nombre de 0 ne fait plus lever
  au traducteur une `InvalidArgumentException`, qui répondait 500, et le français met 0 et une fraction au singulier,
  comme le demandent ses règles de pluriel. Un nombre est affiché dans le format de la locale (`1,000,000`,
  `1 000 000`). Une application qui redéfinit l'une de ces clés la déplace dans son propre catalogue
  `phil_poll+intl-icu`, en ICU MessageFormat. Chaque pluriel nomme la catégorie `one` à côté de son `=1` exact, comme
  le demandent les règles de pluriel de l'anglais et du français pour les nombres entiers.

## 0.4.1-alpha - 2026-11-24

### Modifié

- Les tests Node résolvent `@hotwired/stimulus` vers leur bouchon avec un crochet synchrone donné à
  `module.registerHooks()`, sur le fil de chargement, au lieu de `module.register()`, que Node rend obsolète (DEP0205).
- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `symfony/ux-twig-component` 3.8, `symfony/cache-contracts` 3.8, …) et de chaque dépendance de développement
  (`doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, `phil/ux-kit` 0.5, `symfony/ux-toolkit` 3.8, …).

## 0.4.0-alpha - 2026-11-18

Les identifiants, votants, reçus et sujets des trois tables se comparent octet par
octet sur MySQL et MariaDB. Voir [Mise à niveau depuis 0.3](doc/fr/installation.md#mise-à-niveau-depuis-03).

### Ajouté

- `Infrastructure\Doctrine\BinaryKeysListener`, sur l'événement `loadClassMetadata` de l'ORM, et ses `FIELDS` : les
  champs des entités du bundle qui se comparent octet par octet sur MySQL et MariaDB.

### Modifié

- Sur MySQL et MariaDB, `id` et `subject` de `phil_poll`, `id`, `poll`, `voter` et `receipt` de `phil_poll_vote` et
  `poll` et `voter` de `phil_poll_participation` prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin`
  dans le schéma que génère l'ORM, par `Infrastructure\Doctrine\BinaryKeysListener`, enregistré avec le magasin
  Doctrine. PostgreSQL et SQLite gardent leur valeur par défaut, qui compare déjà les octets.

### Sécurité

- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, le votant `user:ann` était refusé comme ayant
  déjà voté une fois que `user:Ann` l'avait fait, lisait le bulletin de l'autre comme le sien, et les sondages d'un
  sujet étaient listés pour un autre qui n'en différait que par la casse : les magasins cherchent les votants et les
  sujets en SQL.

## 0.3.0-alpha - 2026-11-17

`PollRepository` gagne `raiseRevisionWhileOpen()`, qu'implémente un magasin de sondages de
l'application. Voir [Mise à niveau d'un stockage depuis la version 0.2](doc/fr/extension-points.md#mise-à-niveau-dun-stockage-depuis-la-version-02).

### Ajouté

- `PollRepository::raiseRevisionWhileOpen()` : exécute l'écriture d'un bulletin et relève la révision du sondage en une
  transaction, seulement tant que le sondage est ouvert à l'instant donné, tel que le magasin le lit maintenant ;
  `false`, sans rien écrire, sinon. `DoctrinePollRepository` vérifie l'ouverture dans le `WHERE` de l'`UPDATE` qui
  relève la révision et compte la ligne qu'il a changée ; `InMemoryPollRepository` le demande au sondage qu'il détient.

- Les échelles et les Net Promoter Scores : `PollDraft::marks()`, les options d'une échelle avec leurs libellés ; les
  méthodes de dépouillement `scale` et `nps` de `phil/poll` enregistrées à côté des autres ; le genre `scale` de
  `BallotView`, dessiné par `@PhilPoll/ballot.html.twig` comme une rangée de boutons radio, un par note ;
  `ResultsView::$rating` et `ResultsView::$netPromoter`, dessinés par `@PhilPoll/results.html.twig` dans le bloc
  `rating` comme la note moyenne et comme le score avec ses promoteurs, passifs et détracteurs, les notes listées à
  partir de la plus basse et aucune ne gagnant ; les mots du domaine `phil_poll` pour eux, et `number.decimal` et
  `number.thousands`, les séparateurs des nombres écrits, en anglais et en français.
- La variable `errors` de `@PhilPoll/ballot.html.twig` : les messages d'un bulletin refusé, dessinés par la recette
  `Field:Error` dans une alerte que le groupe de champs nomme avec `aria-describedby`, le groupe de champs marqué
  `aria-invalid`.
- La suite de navigateur : chaque genre de bulletin rempli et envoyé au clavier dans Chrome, avec la trousse PHIL UX et
  avec la trousse Shadcn, son alerte, son formulaire désactivé, et les noms et rôles accessibles de ses parties.

### Modifié

- Une fermeture et un nouvel horaire relèvent la révision du sondage, comme le fait un bulletin, pour que ses comptes
  gardés soient relus ; supprimer un sondage retire du bassin de cache les comptes gardés pour sa révision courante.
- Chaque barre de `@PhilPoll/results.html.twig` reçoit sa part du score le plus élevé, de 0 à 100, et le score comme
  `aria-valuetext`.
- `phil/poll: ^0.1.1` est exigé, pour ses échelles.

### Corrigé

- Un bulletin déposé, modifié, modifié par reçu ou retiré pendant que le sondage se ferme est soit gardé avant la
  fermeture, soit refusé avec `VoteRefused` (`This poll is not open.`) : il ne s'enregistre plus après la fermeture en
  changeant le résultat. Il en va de même pour un nouvel horaire et une suppression enregistrés entre-temps. Un bulletin
  modifié refusé ainsi garde ses choix antérieurs, et un bulletin anonyme refusé ne laisse aucune participation.

- Avec les recettes de la trousse Shadcn, `@PhilPoll/ballot.html.twig` se rend : chaque bouton radio reçoit son nom,
  son état coché et s'il est obligatoire, ce que le groupe Shadcn ne passe pas à ses boutons ; chaque barre des
  résultats est un pourcentage, comme le lit le `Progress` de Shadcn.
- Le bulletin blanc d'un votant qui en a déposé un est coché sur le formulaire.

## 0.2.0-alpha - 2026-11-14

### Ajouté

- La fonction Twig `phil_poll_kit()`, le nom sous lequel une recette de la trousse est installée, et l'option
  `kit_subdirectory`, le sous-répertoire des recettes sous le répertoire des composants, lu dans la configuration
  `ux_toolkit` quand elle est nulle.

### Modifié

- `@PhilPoll/ballot.html.twig` et `@PhilPoll/results.html.twig` dessinent leurs parties avec les recettes `Field`,
  `RadioGroup`, `Checkbox`, `NativeSelect`, `Button` et `Progress`, installées depuis la trousse PHIL UX ou depuis la
  trousse Shadcn, si bien qu'un site sur Tailwind les dessine aussi ; l'application installe les recettes et Symfony
  UX Twig Component. Les blocs `choices`, `status`, `actions`, `lines` et `revealed` restent, et la table `kit` des
  noms des recettes est à leur disposition.
- `symfony/ux-twig-component: ^3.7` est exigé, et non plus suggéré : les gabarits ne se rendent pas sans lui.

## 0.1.0-alpha - 2026-11-13

### Ajouté

- `PhilPollBundle`, configuré sous `phil_poll` : le magasin (`doctrine` ou `memory`), le gestionnaire d'entités, la
  politique et le cache des comptes (`results_cache`) ; le mappage Doctrine ajouté en tête.
- `Poll` : la question, les options étiquetées comme `PollOption`, les règles, la méthode de dépouillement, les sièges,
  l'anonymat, la `ResultsVisibility`, le sujet, l'ouverture et la fermeture, et la révision de ses bulletins ;
  `isOpenAt()`, `isClosedAt()`, `close()` et `reschedule()`, à la seconde en UTC.
- `Vote` : un bulletin nominatif avec son votant et son heure, ou un bulletin anonyme avec le hachage de son reçu
  seulement ; `Participation`, la trace qu'un votant a pris part à un sondage anonyme, sans heure.
- `PollRepository` et `VoteRepository`, avec des magasins Doctrine — un nouveau bulletin et sa participation en une
  transaction, des contraintes d'unicité contre un second bulletin, les bulletins d'un dépouillement lus en flux ligne
  par ligne, la révision des bulletins relevée par une seule instruction — et des magasins en mémoire, étiquetés
  `kernel.reset` et vidés entre les requêtes.
- `Polls` : `create()`, `get()`, `ofSubject()`, `cast()`, `change()`, `changeWithReceipt()`, `withdraw()`,
  `hasVoted()`, `ballotOf()`, `ballotOfReceipt()`, `close()`, `reschedule()`, `delete()`, `turnout()`, `results()`,
  `resultsFor()`, `election()`, `electionFor()` et `maySeeResults()`, les comptes gardés dans un bassin de cache
  jusqu'au prochain bulletin quand un bassin est nommé ; `PollDraft`, avec ses sièges, et `CastVote`.
- `MeekStv`, le vote unique transférable par la méthode de Meek, `meek_stv`, en nombres exacts de dénominateur un
  milliard (`Billionths`), avec les tours publiés comme `Election`, `ElectionRound` et `CandidateTally`,
  `CandidateStatus` et `TieBreak` ; `ElectingMethod`, le contrat d'une méthode qui pourvoit plusieurs sièges ; une
  cible de fuzz et un banc d'essai.
- L'interface de vote : `PollViews`, avec `BallotView`, `BallotChoice`, `ResultsView` et `ResultLine` ; `BallotForm`,
  les choix lus dans un formulaire envoyé ; les gabarits `@PhilPoll/ballot.html.twig` et
  `@PhilPoll/results.html.twig`, dans le balisage des recettes de la trousse PHIL UX, avec les mots du domaine
  `phil_poll` en anglais et en français ; les fonctions Twig `phil_poll_ballot()` et `phil_poll_results()`.
- Le contrôleur Stimulus `phil--poll-bundle--results`, qui distribue l'événement DOM `poll:revealed` quand les
  résultats d'un sondage fermé sont révélés, et le bloc `revealed`, pour la célébration de la trousse.
- `PollPolicy`, le port de qui peut créer, voter et gérer ; `DefaultPollPolicy`, tout le monde votant et le créateur
  gérant.
- Les méthodes de dépouillement de la bibliothèque et `MeekStv` comme services, et chaque service qui implémente
  `CountingMethod` ajouté à côté d'eux.
- Les événements `PollCreated`, `VoteCast`, `VoteChanged`, `VoteWithdrawn`, `PollClosed` et `PollDeleted`, chacun ne
  nommant que le sondage, distribués par le répartiteur PSR-14 quand il y en a un.
- `PollBundleException`, implémentée par `InvalidPollDefinition`, `AlreadyVoted`, `NotFound`, `VoteRefused` et
  `PollRefused`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
