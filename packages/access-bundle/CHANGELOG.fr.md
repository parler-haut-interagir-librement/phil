<!-- phil-dev source-sha256=5aa55891a6cb94c5cf3059c6ed4ea83e7fb1a73bcae05fa66d71e8ed123e549b -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/access-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.5.1-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/tenancy-bundle` 0.5, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.4.

### Corrigé

- `SubjectErasure` supprime ce qu'une personne a reçu dans toutes les partitions, ou dans aucune si une requête échoue.
  Une panne en chemin laissait les droits des partitions suivantes.

## 0.5.0-alpha - 2026-12-29

### Ajouté

- `AccessGroup::endsAt()` : quand finit une adhésion qui commence à un moment donné.

### Modifié

- **Rupture.** L'adhésion à un groupe dont la `duration` compte des mois ou des années finit à la fin d'un mois plus
  court, comme les abonnements de `phil/commerce-subscription-bundle` : `P1M` à partir du 31 janvier finit le 28 ou le
  29 février, et non plus le 3 mars. `P1Y` à partir du 29 février finit le 28 février. Les adhésions déjà données
  gardent leur fin.

## 0.4.0-alpha - 2026-12-26

### Ajouté

- `Application\Contract\SubjectErasure` supprime ce qui a été donné à une personne sur certains types d'objets dans
  chaque partition, sans entrer dans un locataire. `phil/organizations-bundle` 0.5 l'appelle quand un membre est effacé.
- `Application\Contract\UserMember` dit quel membre est un utilisateur, pour `isGrantedForUser()`. Le membre courant du
  bundle l'implémente ; le service de `phil_access.current_member` le fait pour répondre d'un autre utilisateur.

### Modifié

- **Rupture.** Le bundle exige `phil/ux-kit-bundle` 0.11, dont le bundle est à enregistrer, et nomme les recettes par
  son `phil_ux_kit()`. L'option `phil_access.kit_subdirectory`, la classe `KitComponents` et la méthode `kit()` des deux
  composants disparaissent : écrivez `phil_ux_kit.components.subdirectory` à la place de l'option, et `phil_ux_kit()` à
  la place de `this.kit()` dans un gabarit qui remplace l'un de ceux du bundle.
- Les recettes qu'appellent les gabarits sont déclarées dans `composer.json` : le kit journalise celles que
  l'application n'a pas installées, avec les commandes qui les installent.
- `AccessGroups::leave()`, `AccessGroups::members()` et `Sharing::unshare()` acceptent un groupe que la configuration ne
  déclare plus, et ne refusent donc plus un nom mal écrit. `join()` et `share()` le refusent toujours.
- La documentation dit comment finit une durée d'un mois après le 31.

### Sécurité

- Deux changements simultanés de la visibilité, du propriétaire ou de l'espace d'un élément ne s'additionnent plus : une
  page mise à la fois à `Everyone` et à `Admins` restait publique sous une visibilité qui se lisait `Admins`, et deux
  transferts laissaient un second propriétaire caché. Seul le dernier changement reste. Une visibilité efface aussi ce
  qu'une autre a écrit dans un espace que l'élément a quitté.
- `isGrantedForUser()` répond pour l'utilisateur qu'il nomme, ou pour un visiteur sans utilisateur, au lieu du membre
  connecté. Un site qui a son propre `CurrentMember` y implémente `UserMember` ; d'ici là, chaque utilisateur nommé est
  refusé.
- Exige `phil/resource-permissions` 0.3, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Refuse `phil/tenancy-bundle` avant la 0.4.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.3.3-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/tenancy-bundle` 0.3, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.
- Le bandeau « voir comme ce membre » prend le nouvel `Alert` de `phil/ux-kit-bundle` sans rôle : rendu avec la
  page, il est lu dans son flux au lieu d'être annoncé en `status`.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.3.2-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.

### Sécurité

- Exige `symfony/ux-twig-component` en 3.9.1 : la version de sécurité de Symfony UX du 2026-12-16 l'associe au
  `symfony/ux-live-component` corrigé, qui l'exige, et les versions antérieures ne sont plus acceptées.
  `symfony/ux-twig-component` n'a pas d'avis propre ; les avis de `symfony/ux-live-component` qu'il accompagne :
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` et
  `CVE-2026-153407`.

## 0.3.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` et `symfony/security-core` en 8.2.2 : les
  versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus
  acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé),
  `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et
  `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`,
  `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing`
  `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-core` `CVE-2026-149612`,
  `CVE-2026-151742` et `CVE-2026-149627`.

## 0.3.0-alpha - 2026-12-15

### Ajouté

- `Application\AuthZenEvaluation` répond à une demande d'évaluation d'accès d'OpenID AuthZEN Authorization API 1.0 —
  sujet, action, ressource, contexte — par sa `decision`, tirée des tuples ; la page `doc/checking.md` fait correspondre
  les noms d'AuthZEN à ceux du bundle. Rien de ce qui existait n'est renommé.

### Sécurité

- Refuse `easycorp/easyadmin-bundle` avant la 5.11.2 quand il est installé : la version de sécurité du 2026-12-15
  corrige les avis sur les versions jusqu'à la 5.11.1, dont des actions personnalisées et des formulaires imbriqués qui
  passent outre `setEntityPermission()` ou les voteurs `EA_ACCESS_ENTITY`, la recherche, les filtres et le tri qui
  lisent des champs restreints, et des fichiers téléversés enregistrés sous une extension exécutable ou HTML. Les 22
  avis du 2026-12-15, tous corrigés par la 5.11.2 : `GHSA-6f79-wg5c-74vr` et `GHSA-cvr9-v475-4f6g` (élevés) ;
  `GHSA-3cr4-466w-9j8g`, `GHSA-3mpj-pg6f-9x92`, `GHSA-56hr-3hgv-4vhj`, `GHSA-5gf3-4xf8-c4gv`, `GHSA-7cqh-6xmc-mc82`,
  `GHSA-7jxc-c45j-363w`, `GHSA-8g6j-953x-4wh6`, `GHSA-8p36-cxcp-xg24`, `GHSA-f535-mffv-3hgr`, `GHSA-gv25-jrv5-cqj3`,
  `GHSA-hrrm-67rx-mcwv`, `GHSA-hv2m-4qpv-pj6g`, `GHSA-qgg8-6wx2-m7vw`, `GHSA-rh3m-7xvp-gfxc`, `GHSA-w7f5-c3qg-37r8`,
  `GHSA-wp2c-2c4w-fhmv` et `GHSA-xhhj-2rrf-xx5c` (moyens) ; `GHSA-2jh6-r7qp-8fg4`, `GHSA-3rf5-v82h-xgqv` et
  `GHSA-84qg-g3px-fp77` (faibles).
- Exige `phil/resource-permissions` 0.2.1-alpha, publiée en même temps que cette version avec son correctif de sécurité
  (identifiants comparés octet par octet) ; les versions antérieures ne sont plus acceptées.

## 0.2.3-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.
- Refuse `easycorp/easyadmin-bundle` avant 5.11 quand il est installé, la 5.11 échappant la valeur formatée de
  `ColorField` dans son attribut `title` et bornant le numéro de page d'un index ; les avis corrigés en 5.10.1 et 5.10.2
  (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) restent
  exclus.

## 0.2.2-alpha - 2026-11-25

### Modifié

- Exige la dernière version mineure de chaque dépendance (`doctrine/dbal` 4.6, `twig/twig` 3.31,
  `symfony/ux-twig-component` 3.8) et de chaque dépendance de développement (`doctrine/orm` 3.8,
  `easycorp/easyadmin-bundle` 5.10, `phil/ux-kit` 0.5, `symfony/dom-crawler` 8.2).
- Les dépendances de développement exigent `easycorp/easyadmin-bundle` 5.10.4 ou plus récent, la version qui corrige
  GHSA-rrpv-c5fp-ppxr, une autocomplétion qui utilisait des champs et des pages que l'utilisateur n'a pas le droit de
  voir, et GHSA-jqfc-9phg-ghr7, des liens fabriqués qui changeaient la cible des boutons de suppression et des bascules
  booléennes. EasyAdmin vérifie alors la permission d'entité d'une autocomplétion avec un sujet `null` sur la page
  `new`, ce qu'`AccessVoter` n'accorde pas : [EasyAdmin](doc/fr/easyadmin.md) montre l'expression qui garde ces champs.

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.
- Entre en conflit avec `easycorp/easyadmin-bundle` sous la 5.10.4, la version qui corrige GHSA-rrpv-c5fp-ppxr et
  GHSA-jqfc-9phg-ghr7 : une application ne peut pas installer ce bundle à côté d'un EasyAdmin vulnérable, qui reste
  facultatif.

## 0.2.1-alpha - 2026-11-18

Tous les locataires peuvent être purgés en une seule exécution.

### Ajouté

- `phil:access:purge --all-tenants` : chaque locataire dont la partition contient des tuples, entré tour à tour par le
  contexte de locataire, purgé puis quitté, même quand sa purge échoue ; un rapport par locataire, et la sortie `1`
  quand l'une a échoué. Refusé quand les tuples ne sont pas partitionnés par locataire, avec `--tenant`, ou sans liste
  de partitions. `Application\Contract\TuplePartitions`, les partitions qui contiennent des tuples, et
  `Infrastructure\Dbal\DbalTuplePartitions`, sa valeur par défaut avec le stockage DBAL.
- La documentation de la purge de tous les locataires.

### Modifié

- Le README précise que les organisations et leurs rôles viennent de `phil/organizations-bundle`, désormais publié.

## 0.2.0-alpha - 2026-11-17

« Voir en tant que ce membre » reste dans l'espace de l'administrateur et est en lecture seule pour toute
l'application, et les tuples sont partitionnés par locataire. Voir [Mise à niveau depuis 0.1](doc/fr/tenants.md#mise-à-niveau-depuis-01).

### Ajouté

- L'option `partition` — `auto`, `tenant` ou `single` — et `Infrastructure\Tenancy\TenancyTupleScope`, le locataire
  actif de `phil/tenancy-bundle` comme partition des tuples, en échec fermé hors d'un locataire.
- `Infrastructure\Http\ViewAsGuard`, sur `kernel.controller` : pendant une vue, une requête dont la méthode n'est pas
  sûre reçoit une réponse 403 et est journalisée ; les attributs `#[AllowedDuringViewAs]` et `#[RefusedDuringViewAs]` ;
  l'option `view_as.read_only`, vraie par défaut.
- `ViewAs::refuseWhileViewing()`, pour un changement hors d'un contrôleur.
- `ViewAsRefused::notAMemberOfTheSpace()` et `ViewAsRefused::readOnly()`.
- `Domain\Status\ViewAsEnd`, et `ViewAsStopped::$reason`.
- La documentation des locataires, de la limite de « voir en tant que ce membre » et de la mise à niveau depuis 0.1.

### Modifié

- `ViewAs::start()` refuse un membre qui n'est pas membre de l'espace que l'administrateur administre, et journalise
  le refus par identifiants.
- `ViewAs::member()` met fin à une vue dont l'administrateur n'est plus administrateur de l'espace ou n'est plus
  connecté, ou dont le membre a quitté l'espace : il retire le membre de la session, journalise la fin et distribue
  `ViewAsStopped` avec son motif.
- `phil:access:purge` purge les tuples du locataire de la commande, et échoue sans lui quand les tuples sont
  partitionnés.
- Le bundle exige `phil/resource-permissions` `^0.2@dev`.

### Sécurité

- Un administrateur d'un espace, ou d'un locataire, ne peut plus voir le site en tant que membre d'un autre.
- Une vue masquée après que l'administrateur a perdu le droit n'est plus rétablie quand le droit revient.
- Pendant une vue, les propres rôles de l'administrateur et les voters de l'application ne laissent plus passer un
  changement inaperçu : la garde le refuse.

## 0.1.0-alpha - 2026-11-13

### Ajouté

- Le modèle d'accès sur `phil/resource-permissions` : des espaces avec des administrateurs et des membres, des groupes
  d'accès, et par sorte d'élément un propriétaire, un espace, un marqueur de visibilité et une relation par niveau de
  partage, chacun comprenant le suivant ; étendu par les services étiquetés `phil_access.model_contributor`.
- `MemberId` : un membre par un identifiant stable, qui refuse une adresse courriel ; `TokenCurrentMember` le lit dans
  le jeton de sécurité, `NoCurrentMember` sans SecurityBundle, `CurrentMember` pour celui de l'application.
- `Items` : propriétaire, espace et visibilité — tout le monde, les membres, les administrateurs, le propriétaire,
  privé par défaut —, transfert et oubli ; `Visibility::linking()` pour la plus étroite des deux.
- `Sharing` : des partages avec des membres et des groupes d'accès à un niveau de partage, qui prennent fin d'eux-mêmes
  à une seconde donnée ; la liste des partages d'un élément.
- `AccessGroups` : des groupes déclarés, leurs points d'entrée — achat, invitation, en lot, automatisation, par
  défaut —, des adhésions qui prennent fin d'elles-mêmes après la durée du groupe, `MemberJoinedGroup` et
  `MemberLeftGroup`.
- `Spaces` : les membres et les administrateurs de l'espace du site ou d'un autre, membres ou groupes.
- `ViewAs` : « voir en tant que ce membre » pour les administrateurs, en lecture seule, gardé dans la session,
  journalisé et distribué comme `ViewAsStarted` et `ViewAsStopped` ; `ViewAsController` et ses routes, derrière un jeton
  CSRF sans état, qui retournent à un chemin configuré.
- `ItemAccess` : les vérifications, les explications et les listes pour le sujet de la requête, qui refusent et
  journalisent au-delà du budget.
- `AccessVoter` pour `access.<level>` et `access.view_as` ; `EasyAdminAccessVoter` pour `EA_ACCESS_ENTITY` et
  `EA_EXECUTE_ACTION`, avec les niveaux des actions d'EasyAdmin configurables.
- Les fonctions Twig `access_can`, `access_visibility` et `access_viewing_as` ; les composants
  `PhilAccess:ViewAsBanner` et `PhilAccess:AccessSummary`, dessinés avec les recettes de la trousse PHIL UX, en anglais
  et en français.
- La configuration `phil_access` : stockage, connexion, table, espace, sortes d'éléments, niveaux de partage,
  visibilité par défaut, groupes, budget, membre courant, redirection de « voir en tant que », actions EasyAdmin,
  sous-répertoire de la trousse.
- La commande `phil:access:purge`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
