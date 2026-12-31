<!-- phil-dev source-sha256=f319e9b467395cc597e2d915e864b9fdf835ef45c07b4c6b239517c95ad9d022 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/doctrine-behaviours` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.5.0-alpha.

**À la mise à niveau** : si vous utilisez les versions, exécutez la migration que le prochain `doctrine:migrations:diff`
écrit, qui élargit `created_by` et `updated_by` de `phil_record_version` à 320 caractères, les indexe et garde chaque
ligne. Voir
[Mises à niveau](doc/fr/upgrading.md#de-04-à-05).

### Ajouté

- `Versions::revise()` modifie un enregistrement sur place et garde ce qu'il portait : la ligne est verrouillée et
  relue, pour que deux modifications au même moment ne perdent aucun texte, et un changement qui laisse l'état tel quel
  ne garde rien.
- `Contract\AttributedVersion` nomme l'auteur de l'état d'un enregistrement, que porte alors la version qui le garde.
- `Versions::move()` donne les versions d'un enregistrement à celui qui le remplace.
- `VersionStore` lit, supprime et cède les versions de plusieurs enregistrements à la fois.
- `CorrectionWindow` dit si une correction arrive assez tôt après une publication pour ne laisser aucune version.
- `VersionEraser::redactVersion()` efface les champs nommés d'une seule version d'un enregistrement et laisse les autres
  telles quelles, dans la transaction de l'appelant quand il y en a une.
- `Versions::list()` prend le numéro avant lequel commence la page suivante de l'historique.

### Modifié

- `created_by` et `updated_by` de `RecordVersion` contiennent 320 caractères, la longueur d'une référence de
  `phil/resource`.
- `phil_record_version` a un index sur la table de l'enregistrement avec `created_by`, et un autre avec `updated_by` :
  céder les versions d'un membre ne lit plus celles de tous les enregistrements de la classe.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- `VersionEraser` relit chaque version sous verrou avant de la réécrire : de deux effacements de la même version au même
  moment, le second pouvait remettre ce que le premier avait retiré.

## 0.4.1-alpha - 2026-12-18

### Sécurité

- Refuse `symfony/workflow` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/workflow` `CVE-2026-151742`.

## 0.4.0-alpha - 2026-12-11

### Modifié

- Un champ scellé d'une version nomme son algorithme (DM-1, agilité cryptographique) : `VersionCipher` gagne
  `algorithm(): string`, que `Versions` écrit à côté de la valeur sous la forme `{"@sealed": "…", "@algorithm": "…"}`
  et lie à son contexte, désormais `phil_record_version.v2|<algorithm>|<table>|<identifier>|<number>|<field>`, pour
  que le nom ne puisse pas être échangé. `Versions` prend les chiffrements des algorithmes antérieurs en
  `formerCiphers`, qui ouvrent et ne scellent jamais ; un nom qu'aucun chiffrement donné ne porte est refusé par
  `InvalidVersionedState`, tout comme un nom hors de 1 à 64 lettres minuscules, chiffres, `.`, `_` et `-`, ou un nom
  que partagent deux chiffrements. Une valeur scellée avant, sans nom, s'ouvre toujours sous son ancien contexte, avec
  le premier chiffrement qui l'ouvre. Un `VersionCipher` de l'application ajoute `algorithm()` ; une version scellée
  maintenant ne s'ouvre pas avec une version antérieure. Voir [Mises à niveau](doc/upgrading.md).
- L'alias de la branche `main` est `0.4.x-dev`, la version mineure qu'ouvrent ces changements, pour que les paquets
  qui exigent la 0.4 s'installent à côté de la branche principale.

## 0.3.2-alpha - 2026-12-08

### Sécurité

- `Tree::children()` et `Tree::descendants()` échappent les jokers du chemin sous lequel ils lisent, par le
  `LIKE … ESCAPE '!'` qu'utilisent déjà les déplacements de branches. Un `%` ou un `_` dans un identifiant faisait lire
  à la requête d'autres branches, autant de lignes qu'il en trouvait, qui étaient ensuite écartées en PHP : les listes
  étaient justes, les lectures n'étaient pas bornées. Les lignes du même chemin dans une autre casse, que trouve une
  collation insensible à la casse, sont encore écartées une fois lues.

## 0.3.1-alpha - 2026-11-24

### Modifié

- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `doctrine/persistence` 4.2, `symfony/polyfill-php86` 1.43). La portée d'une position et les états que lit
  `VersionEraser` sont convertis par le fournisseur de types de la connexion, comme le demande DBAL 4.6, au lieu du
  `Type::getType()` statique ; `Positions::moveFirst()` et `moveLast()` déclarent l'exception DBAL que lève un
  déplacement refusé. Les contraintes d'unicité d'une traduction sont lues selon la forme d'index de `doctrine/orm`
  3.8. Les tests qui construisent un gestionnaire d'événements demandent `doctrine/event-manager` 2.1 en développement.

## 0.3.0-alpha - 2026-11-20

Un correctif de sécurité touchant la vie privée : un effacement atteint les champs personnels des versions figées
et chaque gestionnaire d'entités, et rien de ce qu'il a effacé ne revient. Une version mineure et non un correctif :
`phil_record_version` a une colonne de plus, `Versions` laisse de côté les champs personnels par défaut, les effaceurs
reçoivent un `ManagerRegistry`, et la bibliothèque a de nouvelles classes. Après la migration qui ajoute
`redacted_at`, exécutez `VersionEraser::stripPersonalFields()`, ou la commande du bundle
`phil:doctrine-behaviours:strip-versions`, pour retirer les champs personnels des versions déjà
écrites. Voir [Mises à niveau](doc/fr/upgrading.md#de-02-à-03).

### Ajouté

- `Contract\PersonalFields`, `NoPersonalFields` et `ListedPersonalFields` : quels champs d'une classe contiennent des
  renseignements personnels.
- `PersonalFieldPolicy` et `Contract\VersionCipher` : ce qu'une version figée garde des champs personnels, laissés de
  côté (`Exclude`), scellés par le chiffre sous le contexte de leur enregistrement, de leur version et de leur champ
  (`Encrypt`), ou gardés (`Keep`) ; `Versions` les reçoit comme arguments, et `Versions::SEALED` nomme la clé d'une
  valeur scellée.
- `VersionEraser` : `find()` et `redact()` les versions d'une personne, celles des enregistrements que la personne
  possède ou dont elle est l'auteur et celles que la personne a figées ; `redactRecord()` chaque version d'un
  enregistrement ; `stripPersonalFields()` les champs personnels gardés en clair dans chaque version, par lots de 500,
  avec un essai à blanc ; `tables()` pour un rapport d'effacement.
- `Version\RecordVersion::redactedAt()`, `isRedacted()` et `id()`, et la colonne `redacted_at` de
  `phil_record_version`, un `datetime_utc_immutable` nullable.
- `Exception\VersionErased` : revenir à une version qu'un effacement a caviardée, ou à une plus ancienne, est refusé.
- `InvalidVersionedState::noCipher()` et `sealed()` : `Encrypt` sans chiffre, et un champ scellé à ouvrir sans lui.
- `BlameSuspension` et l'argument `suspension` de `BlameListener` : aucun nom consigné comme auteur, à la persistance ou
  à la mise à jour, pendant qu'un effacement s'exécute dans `during()` ; les intervalles s'imbriquent, prennent fin
  quand leur travail lève une exception, et `reset()` les termine entre les messages d'un *worker*.
- `SoftDeletes::purge()` : la ligne d'une entité `SoftDeletable` supprimée pour de bon en un *flush*, supprimée en
  douceur auparavant ou non.
- `BinaryKeysListener` et ses `FIELDS`, sur l'événement `loadClassMetadata` de l'ORM : les clés qu'écrivent les
  comportements se comparent octet par octet sur MySQL et MariaDB pour une application qui utilise la bibliothèque sans
  son bundle ; enregistré par le bundle, qui enregistre désormais cette classe.
- `doc/bulk-writes.md` : ce qu'aucun écouteur ne voit, `postFlush` avant la validation, l'auteur et le slug qui copient
  des renseignements personnels, la ligne que garde une suppression douce.

### Modifié

- `Versions` laisse de côté par défaut d'une version figée les champs que nomme `PersonalFields`, et revenir en arrière
  garde les valeurs que l'enregistrement contient pour eux ; sans `PersonalFields`, chaque champ est gardé, comme
  avant.
- `BlameEraser` et `OwnerEraser` reçoivent un gestionnaire d'entités ou un `ManagerRegistry`, dont ils atteignent
  chaque gestionnaire d'entités, chaque table une fois par connexion ; ils écrivent les tables de chaque connexion en
  une transaction de cette connexion, puis évincent les régions du cache de second niveau des classes qu'ils ont
  changées et détachent les entités gérées qui contiennent encore l'ancienne valeur.
- `SoftDeleteListener` et `SoftDeletable` disent qu'un premier retrait garde la ligne entière, et que l'écouteur est
  enregistré après les écouteurs `onFlush` qui doivent voir une suppression.
- `doctrine/persistence` est exigé, pour `ManagerRegistry` ; il était déjà exigé par `doctrine/orm`.

### Sécurité

- Un effacement laissait les champs personnels d'un enregistrement dans le `state` JSON de ses versions figées, que
  `BlameEraser` n'atteignait pas, et `Versions::restore()` pouvait remettre une valeur effacée sur l'enregistrement.
- `BlameEraser` et `OwnerEraser` n'atteignaient que le gestionnaire d'entités par défaut, alors que les écouteurs
  s'exécutaient sur chaque connexion ; une entité chargée avant l'effacement, ou gardée dans le cache de second niveau,
  donnait encore l'ancien nom.
- Sur MySQL et MariaDB, une application qui utilisait la bibliothèque sans son bundle comparait les clés sous la
  collation par défaut insensible à la casse : les enregistrements du propriétaire `Ann` étaient listés et effacés pour
  `ann`.

## 0.2.0-alpha - 2026-11-14

### Ajouté

- `doc/upgrading.md` : la mise à niveau de 0.1 à 0.2, et la conversion des moments qu'une application a écrits
  elle-même dans un autre fuseau horaire.

### Modifié

- Les colonnes qui marquent un moment — `created_at`, `updated_at`, `deleted_at`, `deactivated_at`, `published_at`,
  `unpublished_at` et le `frozen_at` de `phil_record_version` — ont le type DBAL `datetime_utc_immutable` : écrites et
  relues en UTC, quel que soit le fuseau horaire de PHP ou de la base de données. Le SQL des colonnes est le même, si
  bien qu'aucune migration du schéma n'est écrite ; les lignes qu'une application a horodatées elle-même dans un autre
  fuseau sont converties une fois, comme le montre le guide de mise à niveau.
- Les écouteurs et `Versions` horodatent le moment de l'horloge tel quel, dans le fuseau de l'horloge jusqu'à ce que
  l'entité soit relue ; DBAL le convertit en UTC à l'écriture.
- `Tree` ordonne par le `\SortDirection` natif ; le paquet exige `doctrine/collections` 3.1 ou plus récent et
  `symfony/polyfill-php86`.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `Contract\Timestampable`, `TimestampableEntity` et `TimestampListener` : `created_at` et `updated_at`, en UTC, par
  l'horloge.
- `Contract\Blameable`, `BlameableEntity`, `BlameListener`, `Contract\BlameResolver` et `FixedBlame` : `created_by` et
  `updated_by`, les identifiants des utilisateurs.
- `BlameEraser` : trouve et remplace le nom d'un utilisateur dans chaque table où les auteurs sont consignés, lignes
  supprimées en douceur comprises, pour les demandes d'accès et d'effacement ; `tables()` liste ces tables.
- `Contract\SoftDeletable`, `SoftDeletableEntity`, `SoftDeleteListener` et `SoftDeletedFilter` : un retrait devient
  `deleted_at`, caché des requêtes ; retiré une fois de plus, supprimé pour de bon.
- `Contract\TreeNode`, `TreeNodeEntity`, `TreeListener`, `Tree`, `Branch` et `InvalidTree` : des chemins matérialisés,
  des branches déplacées avec leur nœud, les racines, enfants, descendants, ancêtres et la hiérarchie.
  `Tree::children()` lit un niveau, par profondeur. `TreeListener` commence chaque *flush* sans déplacement en attente,
  et `TreeListener::reset()` oublie les déplacements qui attendent la fin d'un *flush*.
- `Contract\Deactivatable`, `DeactivatableEntity`, `DeactivationListener` et `DeactivatedFilter` : un enregistrement
  désactivé puis réactivé, `active` et `deactivated_at`, caché des requêtes pendant qu'il est désactivé.
- `OwnerId`, `Contract\Ownable`, `OwnableEntity`, `OwnerListener`, `Contract\OwnerResolver`, `FixedOwner`,
  `OwnerEraser` et `Exception\InvalidOwner` : le propriétaire d'un enregistrement par un identifiant stable, un `@`
  refusé à la construction, trouvé et remplacé dans chaque table possédée pour les demandes d'accès et d'effacement ;
  `OwnerEraser::tables()` liste les tables possédées.
- `Contract\Publishable`, `PublishableEntity`, `PublicationWorkflow` et `PublicationListener` : un état de publication
  de `symfony/workflow`, avec les dates de publication et de retrait.
- `Contract\Positionable`, `PositionableEntity`, `PositionListener`, `Positions` et `Exception\InvalidScope` : un ordre
  à l'intérieur d'un groupe facultatif de colonnes et de relations vers un seul, un enregistrement sans position envoyé
  à la fin de son groupe, et des déplacements avant, après, en premier et en dernier en une transaction, chacun
  verrouillant la ligne contre laquelle il est placé ou, en premier et en dernier, tout son groupe.
- `Contract\Sluggable`, `SluggableEntity`, `ScopedSluggableEntity`, `SlugListener` et `Exception\SlugUnavailable` : un
  slug par `phil/slug`, créé une fois et numéroté pour rester unique dans sa table, ou dans la portée que nomme
  `slugScope()`, comme un locataire, une locale ou un parent.
- `Contract\Translatable`, `Contract\Translation`, `TranslationEntity`, `TranslationListener`, `Translations`,
  `TranslationSet` et `Exception\InvalidTranslation` : le texte d'un enregistrement dans une ligne par locale, avec un
  index unique sur l'enregistrement et la locale, lu le long d'une chaîne de repli de `phil/locale-dimensions`, une
  liste en une requête par classe, écrit sans copier depuis une autre locale ; le slug d'une traduction est unique dans
  sa locale.
- `Contract\Versionable`, `VersionableEntity`, `VersionListener`, `Versions`, `Version\RecordVersion`,
  `Contract\VersionRestoreGuard`, `AllowVersionRestore`, `RefuseVersionRestore`, `Exception\UnknownVersion`,
  `Exception\VersionRestoreDenied` et `Exception\InvalidVersionedState` : des versions figées numérotées à partir de
  un, la modification suivante ouvrant le numéro suivant, et le retour à une version passée sous un droit qui lui est
  propre.
- `Contract\DatedIdentifiable`, `DatedIdentifierEntity` et `DatedIdentifierListener` : un UUID v7 comme clé primaire.
- La documentation dans `doc/`, indexée par le README ; la documentation de la suppression douce dit ce qu'un retrait
  en cascade fait à chaque genre d'enfant, et qu'une relation vers un seul pointant sur une ligne supprimée en douceur
  lève `EntityNotFoundException` sous le filtre.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
