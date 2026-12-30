<!-- phil-dev source-sha256=f8a4518462430396ffa197f3487bc90760b2960c4a1361cf8848e40619857c76 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/doctrine-behaviours-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.5-alpha.

### Modifié

- Accepte `phil/doctrine-behaviours` 0.5, la version mineure qu'ouvre sa branche principale, en plus de 0.4.

## 0.3.4-alpha - 2026-12-29

### Sécurité

- Refuse `phil/slug-bundle` avant la 0.3.0-alpha quand il est installé, où MySQL mêlait les historiques de deux sujets ;
  les versions antérieures ne sont plus acceptées.

### Modifié

- Les dépendances de développement prennent `phil/search-bundle` 0.6, la version mineure qui sort avec lui, et aucune
  plus ancienne.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

## 0.3.3-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/privacy-bundle` 0.6, la version mineure publiée le 2026-12-11, et
  aucune plus ancienne.

### Sécurité

- `versions.former_ciphers` nomme les services `VersionCipher` des algorithmes qui ont scellé les versions avant
  `versions.cipher`, donnés à `Versions` comme ses `formerCiphers` : ils ouvrent et ne scellent jamais, quoi que dise
  `versions.personal_fields`, pour qu'un nouvel algorithme ne laisse pas fermées les versions scellées avant lui. Un
  service nommé deux fois, ou aussi comme `versions.cipher` tant que `personal_fields` vaut `encrypt`, est refusé.
- Refuse `symfony/security-core` et `symfony/workflow` avant la 8.2.2 quand ils sont installés : le paquet s'en sert à
  l'exécution quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/security-core` `CVE-2026-149612`,
  `CVE-2026-151742` et `CVE-2026-149627` ; `symfony/workflow` `CVE-2026-151742`.
- Exige `phil/doctrine-behaviours` 0.4.1-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.3.2-alpha - 2026-12-11

### Modifié

- Exige `phil/doctrine-behaviours` 0.4.0-alpha, publiée en même temps que cette version ; les versions antérieures ne
  sont plus acceptées.

## 0.3.1-alpha - 2026-12-08

### Sécurité

- Exige `phil/doctrine-behaviours` 0.3.2-alpha, dont `Tree::children()` et `Tree::descendants()` échappent les jokers du
  chemin sous lequel ils lisent ; les versions antérieures ne sont plus acceptées.

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4, `phil/search-bundle` 0.3 et
  `phil/slug-bundle` 0.2, les versions mineures de leurs branches principales et aucune plus ancienne, pour que le
  paquet s'installe seul à côté de ces bundles.
- Exige la dernière version mineure de chaque dépendance (`doctrine/doctrine-bundle` 3.4) et de chaque dépendance de
  développement (`doctrine/orm` 3.8, `doctrine/dbal` 4.6).

## 0.3.0-alpha - 2026-11-20

Un correctif de sécurité touchant la vie privée : les versions prennent part aux demandes d'accès et d'effacement, les
effaceurs atteignent chaque gestionnaire d'entités, aucun nom n'est consigné comme auteur pendant un effacement, et un
index de recherche voit une suppression douce. Une version mineure et non un correctif : la configuration a de
nouvelles options, `phil_record_version` a la colonne `redacted_at`, et `Infrastructure\Doctrine\BinaryKeysListener`
devient `Phil\DoctrineBehaviours\BinaryKeysListener`. Après la migration qui ajoute `redacted_at`, exécutez
`bin/console phil:doctrine-behaviours:strip-versions` une fois pour retirer les champs `#[PersonalData]` des versions
déjà écrites. Voir
[Les champs personnels des versions](doc/fr/configuration.md#les-champs-personnels-des-versions).

### Ajouté

- `versions.personal_fields`, `exclude` par défaut, `encrypt` ou `keep`, et `versions.cipher`, le service d'un
  `VersionCipher` qu'exige `encrypt` : ce qu'une version figée garde des champs `#[PersonalData]` de son
  enregistrement.
- `Infrastructure\Privacy\PersonalDataFields` : les champs personnels d'une classe sont ses propriétés déclarées
  `#[PersonalData]`, celles de ses parents comprises ; le service `Phil\DoctrineBehaviours\Contract\PersonalFields`.
- `Infrastructure\Privacy\VersionsPrivacy`, le module `behaviours.versions` : les versions qui contiennent encore les
  champs personnels d'une personne comptées pour une demande d'accès, sous `versions_with_personal_fields`, et
  caviardées pour un effacement, signalées comme `redacted` dans les tables des versions.
- Le service public `Phil\DoctrineBehaviours\VersionEraser`, et `Infrastructure\Console\StripVersionsCommand`, la
  commande `phil:doctrine-behaviours:strip-versions` avec `--dry-run`, enregistrée avec `symfony/console`.
- `blame.suspend_during_erasure`, vrai par défaut : `Infrastructure\DependencyInjection\SuspendBlameDuringErasurePass`
  décore chaque service étiqueté `phil_privacy.eraser` avec `Infrastructure\Privacy\SuspendBlame`, ou
  `SuspendBlameWithExport` pour un effaceur qui exporte aussi, pour qu'aucun nom ne soit consigné comme auteur pendant
  son exécution ; le service `Phil\DoctrineBehaviours\BlameSuspension`, réinitialisé avec `kernel.reset`.
- Le service public `Phil\DoctrineBehaviours\SoftDeletes`, dont `purge()` supprime pour de bon une ligne à suppression
  douce.
- `BehaviourServices::SOFT_DELETE_PRIORITY`, `-256`, et `BehaviourServices::ERASER_TAG`.

### Modifié

- `BlamePrivacy` et `OwnerPrivacy` caviardent les versions de la personne, quand les versions sont activées, avant de
  remplacer le nom par lequel les versions sont trouvées.
- `BlameEraser`, `OwnerEraser` et `VersionEraser` reçoivent le registre `doctrine` : chaque gestionnaire d'entités est
  atteint, chaque table une fois par connexion.
- `SoftDeleteListener` écoute `onFlush` à la priorité `-256`, après les écouteurs de la priorité par défaut.
- Le service `Phil\DoctrineBehaviours\BinaryKeysListener`, de `phil/doctrine-behaviours`, remplace
  `Infrastructure\Doctrine\BinaryKeysListener` ; ses champs et son effet sont les mêmes.
- `phil/doctrine-behaviours` 0.3 est exigé ; `doctrine/dbal` et `doctrine/orm`, que les classes propres au bundle ne
  nomment plus, viennent avec lui et ne sont exigés qu'en développement.

### Retiré

- `Infrastructure\Doctrine\BinaryKeysListener` : l'écouteur est `Phil\DoctrineBehaviours\BinaryKeysListener`, pour
  qu'une application sans le bundle l'enregistre aussi.

### Sécurité

- Un effacement laissait les champs personnels d'un enregistrement dans les versions figées, et revenir à une version
  pouvait les remettre sur l'enregistrement effacé.
- Les effaceurs n'atteignaient que le gestionnaire d'entités par défaut, et une entité chargée avant l'effacement, ou
  mise en cache, donnait encore l'ancien nom.
- `BlameListener` écrivait le nom de l'utilisateur authentifié, souvent une adresse courriel, dans `updated_by` pendant
  un effacement qui *flushait* des entités, après que `BlameEraser` l'avait remplacé.
- `SoftDeleteListener` pouvait s'exécuter avant l'index de `phil/search-bundle`, qui voyait alors une mise à jour au
  lieu d'une suppression et gardait l'enregistrement supprimé en douceur dans l'index.

## 0.2.0-alpha - 2026-11-18

Les clés qu'écrivent les comportements se comparent octet par octet sur MySQL et MariaDB. Voir [Collation des clés](doc/fr/configuration.md#collation-des-clés).

### Ajouté

- `Infrastructure\Doctrine\BinaryKeysListener`, sur l'événement `loadClassMetadata` de l'ORM, enregistré quels que
  soient les comportements activés, et ses `FIELDS` : les champs qui se comparent octet par octet sur MySQL et
  MariaDB, par interface des comportements.

### Modifié

- Sur MySQL et MariaDB, le slug d'un `Sluggable`, la locale d'une `Translation`, le propriétaire d'un `Ownable`,
  l'auteur d'un `Blameable`, le chemin d'un `TreeNode`, l'identifiant d'un `DatedIdentifiable`, et `subject_table` et
  `subject_id` de `phil_record_version` prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` dans le
  schéma que génère l'ORM, là où la classe les mappe comme chaîne ou GUID, par
  `Infrastructure\Doctrine\BinaryKeysListener`. PostgreSQL et SQLite gardent leur valeur par défaut, qui compare déjà
  les octets.
- `doctrine/dbal` et `doctrine/orm` sont exigés, déjà exigés par `phil/doctrine-behaviours` : `BinaryKeysListener`
  écoute l'ORM et lit la plateforme de la connexion.

### Sécurité

- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, le slug `Doc-A` était trouvé pour `doc-a` et
  le slug unique refusait le second, la traduction `fr-CA` était lue pour `fr-ca`, et les enregistrements du
  propriétaire `Ann` étaient listés et effacés pour `ann`.

## 0.1.0-alpha - 2026-11-15

### Ajouté

- `SecurityBlameResolver` : l'identifiant de l'utilisateur authentifié, ou personne ; un utilisateur qui agit comme un
  autre par `switch_user` est consigné comme auteur, et non l'utilisateur personnifié ; `blame.user_method`, une
  méthode de la classe d'utilisateur qui le nomme dans la consignation, comme un accesseur d'UUID.
- `PhilDoctrineBehavioursBundle` et la configuration `phil_doctrine_behaviours` : `timestamps`, `blame` (un tableau
  qui peut être désactivé, `blame: false` et `blame: true` lus aussi), `soft_delete` (avec `filter`, le filtre
  `phil_soft_deleted` ajouté au gestionnaire d'entités par défaut, activé) et `tree`.
- `SecurityOwnerResolver` : l'utilisateur authentifié comme propriétaire, par la méthode que nomme
  `owner.user_method`, obligatoire ; sous `switch_user`, le compte au nom duquel on agit.
- `SecurityVersionRestoreGuard` : revenir à une version passée demande le droit `versions.restore_right`, demandé à
  Symfony Security avec l'enregistrement comme sujet.
- `position`, activé par défaut : `PositionListener` et le service public `Positions`, chaque groupe que nomme
  `positionGroup()` ordonné à part.
- `translation`, activé par défaut : `TranslationListener`, qui donne à chaque table de traduction son index unique
  sur l'enregistrement et la locale, et le service public `Translations`.
- `BlamePrivacy` et `OwnerPrivacy` : l'auteur et le propriétaire dans les demandes d'accès et d'effacement de
  `phil/privacy-bundle`, enregistrés quand il est installé et que le comportement est activé ; `privacy` dans la
  configuration, avec `blame_replacement` et `owner_replacement`, les pseudonymes vérifiés à la construction du
  conteneur.
- `deactivation` (avec `filter`, le filtre `phil_deactivated` ajouté au gestionnaire d'entités par défaut, activé),
  `owner`, `publication` (avec `workflow` et `define_workflow`, la machine à états déclarée pour
  `workflow.registry`), `slug`, `versions` (le mappage de `RecordVersion` et le service public `Versions`) et
  `dated_identifier`, dans la configuration `phil_doctrine_behaviours` ; une erreur claire pour ce qui manque à un
  comportement ; un slug unique dans sa table ou dans la portée que nomme `slugScope()`.
- Les instants des comportements pris du service `clock` de Symfony, écrits en UTC dans les types de colonnes que
  déclare la bibliothèque.
- `BehaviourServices` : les écouteurs, étiquetés sur les événements Doctrine dont chacun a besoin, le résolveur
  d'auteur et `Tree` ; `TreeListener` est étiqueté `kernel.reset` ; le service public `BlameEraser`, avec `blame`.
- La documentation dans `doc/`, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
