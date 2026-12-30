<!-- phil-dev source-sha256=9dcc63469e3abcf9f1ab5d6b8912a8d11f60e8fb372aee149ec559954e5545ac -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/organizations-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.6.1-alpha.

### Sécurité

- `UnitAccess::can()`, `hasRole()` et `permissions()` relisent l'`Unit` qu'on leur donne : une unité gardée en mémoire
  pendant qu'on la déplaçait ou l'archivait était jugée à son ancienne place, et pouvait encore accorder les rôles
  détenus au-dessus d'elle là-bas. Un identifiant était déjà relu chaque fois, tout comme le sujet du *voter*.

### Corrigé

- La documentation installe les recettes du kit une à la fois, et dit que `symfony/http-client` est nécessaire : sa
  commande en nommait plusieurs, ce que `ux:install` refuse.

## 0.6.0-alpha - 2026-12-29

### Ajouté

- `Members::removals()` liste les personnes retirées qui ne peuvent pas revenir d'elles-mêmes, et
  `Members::liftRemoval()` laisse un membre qui gère les membres le permettre de nouveau ; `RemovalLifted` est émis.
  L'exportation des données personnelles liste les retraits d'une personne, et un effacement les supprime.

### Modifié

- **Rupture.** Une personne retirée d'une organisation n'y revient plus d'elle-même : `Invitations::accept()` refuse toute
  invitation, faite avant le retrait ou depuis, avec la raison `removed` et un message à elle, et `DomainJoin::join()`
  refuse le domaine de son adresse. Seuls `Members::liftRemoval()` ou `Members::add()`, par quelqu'un qui détient
  `members.manage`, la laissent entrer. Une personne partie d'elle-même n'est pas concernée, ni un retrait fait avant la
  mise à niveau, dont il n'y a pas de trace.
- **Rupture.** La nouvelle table `phil_organization_removal` demande une migration avant que la nouvelle version
  tourne : voir [Mise à niveau](doc/fr/upgrading.md#de-la-05-à-la-06).
- **Rupture.** `OrganizationStore` gagne `removal()`, `removals()`, `removalsOf()`, `saveRemoval()` et
  `deleteRemoval()`, qu'un stockage de l'application implémente.
- Les dépendances de développement prennent `phil/access-bundle` 0.5, dont les adhésions au mois finissent autrement, et
  aucune version antérieure.

## 0.5.0-alpha - 2026-12-26

### Ajouté

- `Units::findOrCreate()` : l'unité active d'un nom sous un parent, créée quand il n'y en a pas. Deux imports qui nomment
  le même sous-comité au même moment reçoivent la même unité.
- `ActiveOrganization` : l'organisation dans laquelle un membre agit d'une page à l'autre, et le rôle qu'il a choisi pour
  elle, gardés dans la session. Ses permissions sont relues chaque fois, et le choix est oublié dès qu'il a quitté
  l'organisation ou perdu le rôle. `is_granted('organization:billing.pay')`, sans sujet, porte sur elle.
- `OrganizationAccess::permissions()` prend un rôle, pour ne donner que les permissions de ce rôle.
- `phil:organizations:sync-access` ramène les tuples de `phil/access-bundle` aux adhésions : elle donne les droits qui
  manquent et retire ceux qui restent après un départ. À lancer une fois après la mise à niveau.
- L'exportation des renseignements personnels donne les utilisations que permet une invitation et le moment de sa
  révocation : deux invitations ne se distinguaient pas.

### Modifié

- Accepte `phil/access-links` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.
- **Rupture.** `UnitStore` gagne `activeChildNamed()`, qu'un stockage de l'application implémente.
- **Rupture.** `OrganizationStore` gagne `addOrganization()`, qui ajoute une organisation et n'en écrase jamais une.
- **Rupture.** Les tuples de `phil/access-bundle` s'écrivent dans la transaction du changement, par le port
  `AccessPublisher`, et non plus par des écouteurs : un changement dont les tuples ne peuvent pas être écrits, fait hors
  de tout locataire par exemple, est refusé en entier.
- `MemberErasure::erase()` ouvre une transaction par organisation, puis une pour les invitations.
- Quand un écouteur lève une exception, les autres événements du changement partent quand même, puis la première erreur
  est levée.
- Les dépendances de développement prennent `phil/access-bundle` 0.4 et `phil/resource-permissions` 0.3, les versions
  mineures qui sortent avec lui, et aucune plus ancienne.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

### Corrigé

- Avec `access.enabled` laissé à `null`, les adhésions et les rôles sont publiés dans `phil/access-bundle` quel que soit
  l'ordre d'enregistrement des deux bundles : rien ne l'était, et le propriétaire et les administrateurs d'une
  organisation n'avaient aucune relation sur elle. Les organisations déjà là demandent la nouvelle commande : voir
  [Mise à niveau](doc/fr/upgrading.md#de-la-04-à-la-05).
- `access.enabled: true` sans `phil/access-bundle` arrête le conteneur avec un message qui nomme l'option.

### Sécurité

- Sur MySQL et MariaDB, un changement d'équipe ou d'unité qui en avait attendu un autre décidait sur l'état d'avant : une
  personne retirée entre-temps rejoignait quand même l'équipe ou l'unité, deux déplacements pouvaient faire un cycle qui
  cassait l'arbre, et une unité archivée entre-temps était renommée et restaurée. L'organisation est maintenant
  verrouillée avant toute lecture.
- Avec `phil/access-bundle`, un retrait pouvait être validé alors que les droits du membre restaient pour de bon dans le
  modèle d'accès : fait hors de tout locataire, pour un membre de deux locataires, pour un rôle sorti de la
  configuration, ou quand un écouteur échouait. Les deux changent maintenant ensemble, et un effacement retire les droits
  dans chaque locataire. Lancez `phil:organizations:sync-access` pour retirer ceux qui sont déjà restés.
- `Organizations::create()` refuse par `OrganizationExists` un identifiant déjà pris : elle écrasait l'organisation et
  faisait de l'appelant son propriétaire. Seule une application qui donne elle-même l'identifiant était touchée.
- `Teams::permissions()` ne donne rien dans une organisation archivée, et ni elle ni `UnitAccess::hasRole()`, ni
  `is_granted('unit_role:…')`, ne répond pour quelqu'un qui n'est plus membre de l'organisation.
- Un effacement supprime aussi les adhésions à des équipes et à des unités restées sans adhésion à l'organisation.
- Refuse `phil/reporting-bundle` avant la 0.4.5-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.4.0-alpha - 2026-12-22

### Modifié

- **Rupture.** Les pages dessinent la recette `Select` de `phil/ux-kit-bundle` là où elles dessinaient
  `NativeSelect`, que le kit y a fondue : installer `select` au lieu de `native-select`. Le contrôle est le même
  `select`, sous le `data-slot` `select`, ses options sous `select-option`.
- Les boutons qui retirent un membre et archivent une unité prennent la variante `danger` du nouveau `Button` de
  `phil/ux-kit-bundle`, au lieu de `destructive`.

### Corrigé

- Une invitation expire, et une ancienne est effacée, après le temps prévu autour d'un changement d'heure, quand
  l'horloge est dans un fuseau qui en a un : l'écart était d'une heure.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.3.4-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.

### Sécurité

- Refuse `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` et `symfony/security-core` avant la 8.2.2
  quand ils sont installés : le paquet s'en sert à l'exécution quand l'application les a, et les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et
  `CVE-2026-149627`.

## 0.3.3-alpha - 2026-12-16

### Modifié

- Les dépendances de développement prennent `phil/access-bundle` 0.3, la version mineure publiée le 2026-12-15, et
  aucune plus ancienne.
- Les dépendances de développement prennent `phil/privacy-bundle` 0.6 et `phil/reporting-bundle` 0.4, les versions
  mineures publiées le 2026-12-11, et aucune plus ancienne.

### Sécurité

- Les pages des unités ne révèlent plus si une organisation ou une unité existe. L'organisation ou l'unité était
  cherchée avant de connaître l'utilisateur connecté, et un non-membre était refusé par un `403` : un invité recevait un
  `404` pour un identifiant inconnu et un `403` pour un vrai, et un étranger connecté un `404` ou un `403` de même. Le
  membre est maintenant identifié d'abord, si bien qu'un invité est refusé de la même façon quel que soit
  l'identifiant, et une organisation ou une unité dont l'utilisateur n'est pas membre répond un `404` exactement comme
  une inconnue, avant la lecture du jeton CSRF d'un formulaire.
- Exige `phil/access-links` 0.2.2-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.3.2-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.

## 0.3.1-alpha - 2026-12-01

### Modifié

- Les dépendances de développement acceptent `phil/reporting-bundle` 0.3, la version mineure de sa branche principale
  et aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.

### Sécurité

- Exige `phil/access-links` 0.2.1-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ; les
  versions antérieures ne sont plus acceptées.

## 0.3.0-alpha - 2026-11-26

Les unités dans le modèle d'accès de `phil/access-bundle`, leurs rôles valant sous elles comme dans `UnitAccess`. Une
version mineure et non un correctif : avec ce bundle, un genre `unit` rejoint le modèle, et un modèle qui en contient
déjà un nomme les unités autrement. Voir [Mise à niveau](doc/fr/upgrading.md#de-la-02-à-la-03).

### Ajouté

- Le genre `unit` dans le modèle d'accès d'`OrganizationRelations` — les relations `organization` et `parent`, une
  relation par rôle d'unité donné à des membres ou détenu par le parent —, et les tuples qu'écrit `MembershipTuples`
  quand une unité est créée ou déplacée et quand ses membres s'y joignent, changent de rôles ou la quittent.
- La configuration `access.unit_kind`, `unit` par défaut, `null` pour laisser les unités hors du modèle d'accès, comme
  le fait un magasin qui ne garde pas d'unités.
- `ReportingUnitDirectory`, le `UnitDirectory` de phil/reporting-bundle quand il est installé : ses rapports de
  formation nomment chaque unité et la placent sous son parent, unités archivées comprises ; laissé de côté avec les
  unités d'un magasin qui n'en garde pas.

### Modifié

- `OrganizationRelations` reçoit les rôles d'unité et le genre des unités après le genre des équipes ; un rôle d'unité
  nommé `organization` ou `parent` arrête le conteneur quand les unités sont dans le modèle d'accès.

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.3, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Exige la dernière version mineure de chaque dépendance (`doctrine/dbal` 4.6, `phil/access-links` 0.2,
  `symfony/service-contracts` 3.8) et de chaque dépendance de développement (`doctrine/orm` 3.8,
  `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, `symfony/ux-twig-component` 3.8, …).
- Les dépendances de développement exigent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

## 0.2.0-alpha - 2026-11-20

Les unités d'une organisation, dans un arbre dont les rôles valent sous elles. Une version mineure et
non un correctif : deux tables rejoignent les six de 0.1, `units.manage` rejoint les permissions intégrées des
propriétaires et des administrateurs, et un magasin propre à l'application implémente `UnitStore` pour garder des
unités. Exécutez la migration que copie la recette, ou une migration qui appelle `OrganizationTables::upgrade()`. Voir
[Mise à niveau](doc/fr/upgrading.md#de-la-01-à-la-02).

### Ajouté

- `Domain\Model\Unit`, `UnitMembership`, `Domain\ValueObject\UnitId` et `UnitPath` : les unités d'une organisation dans
  un arbre, de seize niveaux de profondeur au plus, dix mille par organisation au plus, leur chemin étant les
  identifiants de leurs ancêtres et le leur, la borne de leurs descendants une plage d'un index ; leurs membres avec
  des rôles d'unité.
- `Application\Units` : créer, renommer, déplacer avec chaque unité en dessous — un déplacement sous l'unité elle-même
  ou en dessous d'elle refusé par `UnitCycle` —, archiver et rétablir avec les unités en dessous — `UnitArchived` pour
  une unité archivée — ; ajouter des membres, changer leurs rôles d'unité, les retirer, un membre qui part ; une unité
  par membre d'une organisation avec `units.single_membership` ; chaque changement verrouillant son organisation.
  `UnknownUnit`, et `AlreadyMember::ofUnit()`, `ofAnotherUnit()` et `NotAMember::ofUnit()`.
- `RoleCatalog::unit()`, les rôles d'unité — `manager` et `member` intégrés, les autres venant de `unit_roles` — ;
  `Permission::UNITS` (`units.manage`, détenue par les propriétaires et les administrateurs) et
  `Permission::UNIT_MANAGE` (`unit.manage`).
- `Application\UnitAccess` : les permissions et les rôles d'un membre dans une unité, ceux accordés au-dessus d'elle
  compris, chaque permission d'unité pour `units.manage`, rien dans une unité ou une organisation archivée.
- `Application\UnitTree` : les questions des autres modules — une unité, les racines, les enfants, les ancêtres et les
  descendants, si une unité est sous une autre, ses membres et les membres en dessous d'elle, les unités d'un membre et
  celles au-dessus d'elles.
- `Application\Contract\UnitStore`, implémenté par `DbalOrganizationStore` et `InMemoryOrganizationStore` ; les tables
  `phil_organization_unit` et `phil_organization_unit_member` ; `OrganizationTables::upgrade()` et `downgrade()` pour
  une migration ; un membre qui quitte une organisation quitte ses unités.
- Les événements `UnitCreated`, `UnitRenamed`, `UnitMoved`, `UnitArchived`, `UnitRestored`, `UnitMemberAdded`,
  `UnitMemberRolesChanged` et `UnitMemberRemoved`, identifiants et noms de rôles seulement ; `UnitMemberRemoved` quand
  un membre quitte l'organisation ou est effacé.
- `unit:<permission>` et `unit_role:<role>` dans `OrganizationVoter`.
- `Infrastructure\Http\UnitAdminController`, ses routes `config/routes/units.php` et ses gabarits : l'arbre d'une
  organisation et la page d'une unité, sur les recettes `Badge`, `Button`, `Input`, `NativeSelect`, `Table` et `Tree`
  de la trousse PHIL UX, avec le jeton CSRF sans état `phil_organizations_units` ; le domaine de traduction
  `phil_organizations` en anglais et en français ; `KitComponents`, `OrganizationsExtension` et
  `KitSubdirectoryPass` ; `UnitServicesPass`, qui laisse les unités hors d'un magasin qui n'en garde pas et les pages
  hors d'une application sans Twig.
- La configuration `unit_roles` et `units` — `single_membership`, `layout`, `kit_subdirectory`.
- Les appartenances aux unités dans l'exportation et l'effacement d'`OrganizationsPrivacy`.
- La recette Flex `recipe/0.2`, avec les routes des pages et la migration des tables des unités.
- Le banc d'essai de l'arbre des unités, et la comparaison des chemins matérialisés avec une table de fermeture sur
  MySQL et PostgreSQL dans `doc/units.md` ; `doc/role-inheritance.md` et `doc/upgrading.md`.

## 0.1.0-alpha - 2026-11-18

### Ajouté

- `Domain\ValueObject\Identifier`, `OrganizationId`, `TeamId`, `InvitationId` et `MemberId` : des identifiants de 1 à
  128 lettres ASCII, chiffres, `_`, `.` ou `-`, jamais une adresse courriel, des UUID version 7 quand le bundle les
  crée ; un membre nommé par l'identifiant de sujet opaque de n'importe quel fournisseur d'utilisateurs. `Roles`, de
  un à seize noms de rôles triés sans répétition ; `OrganizationName` ; `EmailDomain`, un domaine vérifié en ASCII
  minuscule ; `Moment`, à la seconde en UTC ; `InvalidOrganization` et `OrganizationsException`.
- `Domain\Model\Organization` — nom, slug, active ou archivée, domaine vérifié —, `Membership`, `Team`,
  `TeamMembership` et `Invitation` — rôles, utilisations permises et faites, expiration, créateur, révocation, son état
  à un moment donné — ; les statuts `OrganizationStatus`, `JoinMethod`, `LeaveReason` et `InvitationState`.
- Les événements de `Domain\Event`, identifiants et noms de rôles seulement : organisations créées, renommées,
  archivées, rétablies, leur domaine changé, laissées sans propriétaire ; membres arrivés, leurs rôles changés, partis ;
  équipes créées et supprimées, leurs membres ajoutés, changés et retirés ; invitations créées, acceptées et
  révoquées ; `ActedOnBehalf`.
- `Application\RoleCatalog` : `owner`, `admin` et `member` intégrés, `maintainer` et `member` pour les équipes, les
  autres rôles et permissions venant de la configuration, le propriétaire détenant chaque permission ; `covers()`, la
  borne de ce qu'un membre accorde. `Application\Permission`, les permissions intégrées.
  `Application\OrganizationAccess` : `can()`, `hasRole()`, `permissions()`, une organisation archivée en lecture
  seule.
- `Application\UnitOfWork` et `EventRecorder` : chaque changement dans une transaction du magasin, ses événements
  distribués par PSR-14 une fois validés et jamais après une annulation.
- `Application\Organizations` : créer — son créateur étant le premier propriétaire, le slug créé par `phil/slug` et
  numéroté quand il est pris, ou donné et vérifié —, trouver par identifiant ou par slug, lister, renommer, archiver,
  rétablir, consigner un domaine vérifié ; `SlugText`.
- `Application\Members` : ajouter, changer les rôles, retirer, partir, dans les limites des propres permissions de
  l'acteur ; le dernier propriétaire ne part jamais, n'est jamais retiré et ne perd jamais le rôle de propriétaire,
  chaque changement verrouillant son organisation. `Application\OwnershipCheck`, la recommandation d'au moins deux
  propriétaires.
- `Application\Teams` : des équipes avec leurs propres rôles, gérées par les gestionnaires d'équipes de l'organisation
  ou par les mainteneurs de l'équipe dans les limites de leurs rôles d'équipe ; des membres de l'organisation
  seulement.
- `Application\Invitations`, `IssuedInvitation` et `InvitationPolicy` : des invitations limitées dans le temps et en
  utilisations qui portent des rôles, leurs jetons étant ceux de `phil/access-links` gardés seulement sous forme de
  HMAC-SHA-256 sous des clés en rotation, prévisualisées, acceptées à raison d'un `UPDATE` conditionnel par
  utilisation dont le nombre de lignes est vérifié, refusées avec un seul message et une `reason` quand elles sont
  inconnues, expirées, révoquées, épuisées, d'une organisation archivée ou quand leur créateur ne peut plus accorder
  leurs rôles ; révoquées, listées, purgées.
- `Application\DomainJoin` : se joindre par le domaine de courriel vérifié d'une organisation, désactivé par défaut,
  avec les rôles configurés et jamais `owner` ; l'adresse lue pour son domaine seulement.
- `Application\OnBehalf` et `OnBehalfContext` : agir au nom d'une organisation, le véritable auteur consigné par
  `ActedOnBehalf`, le contexte lisible pendant l'appel et réinitialisé entre les requêtes.
- `Application\MemberErasure` : un membre effacé de chaque organisation, le dernier propriétaire aussi avec
  `OrganizationLeftWithoutOwner`, ses invitations en attente révoquées et son nom oublié sur les autres.
- `Application\Contract\OrganizationStore` et `MemberOfUser` ; les exceptions d'`Application\Exception`.
- `Infrastructure\Dbal\DbalOrganizationStore`, `OrganizationTables` et `DbalRows` : six tables sur SQLite, MySQL,
  MariaDB et PostgreSQL, chaque colonne d'identifiant et de clé en `ascii_bin` ou en collation `C`, l'organisation lue
  `FOR UPDATE` pendant un changement, testées sur MySQL 8.4 et PostgreSQL 17 ;
  `Infrastructure\Doctrine\OrganizationSchemaListener` pour le schéma de l'ORM ;
  `Infrastructure\Memory\InMemoryOrganizationStore`.
- `Infrastructure\Security\OrganizationVoter` — `organization:<permission>`, `organization_role:<role>` — et
  `UserIdentifierMember`.
- Les commandes `phil:organizations:list`, `show`, `check-owners` et `purge-invitations`.
- `Infrastructure\Privacy\OrganizationsPrivacy`, l'exportateur et l'effaceur de `phil/privacy-bundle` quand il est
  installé.
- `Infrastructure\Access\OrganizationRelations` et `MembershipTuples` : les genres `organization` et `team` dans le
  modèle d'accès de `phil/access-bundle`, les appartenances et les rôles publiés comme tuples dans la partition de sa
  portée.
- `PhilOrganizationsBundle` et sa configuration `phil_organizations` ; une recette Flex.
- Le banc d'essai d'une vérification de permission.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README ; `CONTRIBUTING.md`, `SECURITY.md` et
  `CODE_OF_CONDUCT.md`.
