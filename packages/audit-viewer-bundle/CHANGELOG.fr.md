<!-- phil-dev source-sha256=2515fa5f61cda04c1142ec80bc301b18dd0905463a3e7ad5ff830276e0ad4c96 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/audit-viewer-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.5-alpha.

### Modifié

- N'exige plus que `phil/ddd`, et non `phil/ddd-bundle`, dont il ne se servait pas. Une application qui emploie
  elle-même `phil/ddd-bundle` l'exige dans son propre `composer.json`.
- Accepte `phil/audit-bundle` 0.5, la version mineure qu'ouvre sa branche principale, en plus de la 0.4.

## 0.2.4-alpha - 2026-12-29

### Modifié

- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

## 0.2.3-alpha - 2026-12-26

### Sécurité

- La page d'un segment dit quand les ancres ne se lisent pas, et montre le segment comme non vérifié :
  `phil/audit-bundle` 0.4.2 refuse les ancres qu'il ne peut pas lire en entier au lieu de les omettre.
  `segment.html.twig` reçoit alors, et dans ce seul cas, un `status` à l'état `unverified`. La raison, qui nomme un
  fichier du serveur, est laissée à `phil:audit:verify`.
- Exige `phil/audit-bundle` 0.4.2-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Une cellule CSV qui commence par l'un des signes `=`, `+`, `-` et `@` en pleine largeur, que certains tableurs
  lisent comme ceux de l'ASCII, est écrite après une apostrophe elle aussi : elle pouvait s'exécuter comme une
  formule.

## 0.2.2-alpha - 2026-12-22

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.
- Exige `phil/audit-bundle` 0.4.1-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.1-alpha - 2026-12-18

### Modifié

- Le paquet s'appelle désormais `phil/audit-viewer-bundle`, comme le disent sa classe `PhilAuditViewerBundle` et son
  type `symfony-bundle` : son espace de noms est `Phil\AuditViewerBundle\`. La configuration et le domaine de traduction
  `phil_audit_viewer` et les gabarits `@PhilAuditViewer` gardent leurs noms. `phil/audit-viewer` ne sort plus ; il n'y a
  pas d'alias.
- Exige `phil/ddd` 0.1 et `phil/ddd-bundle` 0.5 : les erreurs, identifiants et événements du domaine du bundle
  viennent de `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) au lieu de `Phil\DddBundle\Domain\…`, sans alias. Une
  application qui les attrape sous leurs anciens noms change ses `use`.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` et `symfony/security-core` en 8.2.2 : les
  versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus
  acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé),
  `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et
  `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`,
  `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing`
  `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-core` `CVE-2026-149612`,
  `CVE-2026-151742` et `CVE-2026-149627`.
- Exige `phil/ddd-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/audit-bundle` 0.3.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.0-alpha - 2026-12-15

### Sécurité

- Chaque ligne de l'historique d'un enregistrement est demandée pour `PHIL_AUDIT_HISTORY` avec son `AuditRow`, et une
  ligne refusée est retirée, comme sur la page du journal : une `AuditAccessPolicy` qui restreint par site vaut
  désormais aussi pour l'historique. Le `Subject` de l'enregistrement nomme un type et un identifiant, pas un site, de
  sorte que dans un journal partagé entre sites, sans locataire courant, l'historique de `order 42` montrait les
  actions, les acteurs et les champs de la commande 42 de chaque site (audit P-6). Une page d'historique peut contenir
  moins de lignes que `page_size`; son lien vers la page suivante demeure.
- Exige `easycorp/easyadmin-bundle` 5.11.2 ou plus récent : la version de sécurité du 2026-12-15 corrige les avis sur
  les versions jusqu'à la 5.11.1, dont des actions personnalisées et des formulaires imbriqués qui passent outre
  `setEntityPermission()` ou les voteurs `EA_ACCESS_ENTITY`, la recherche, les filtres et le tri qui lisent des champs
  restreints, et des fichiers téléversés enregistrés sous une extension exécutable ou HTML. Les 22 avis du 2026-12-15,
  tous corrigés par la 5.11.2 : `GHSA-6f79-wg5c-74vr` et `GHSA-cvr9-v475-4f6g` (élevés) ; `GHSA-3cr4-466w-9j8g`,
  `GHSA-3mpj-pg6f-9x92`, `GHSA-56hr-3hgv-4vhj`, `GHSA-5gf3-4xf8-c4gv`, `GHSA-7cqh-6xmc-mc82`, `GHSA-7jxc-c45j-363w`,
  `GHSA-8g6j-953x-4wh6`, `GHSA-8p36-cxcp-xg24`, `GHSA-f535-mffv-3hgr`, `GHSA-gv25-jrv5-cqj3`, `GHSA-hrrm-67rx-mcwv`,
  `GHSA-hv2m-4qpv-pj6g`, `GHSA-qgg8-6wx2-m7vw`, `GHSA-rh3m-7xvp-gfxc`, `GHSA-w7f5-c3qg-37r8`, `GHSA-wp2c-2c4w-fhmv` et
  `GHSA-xhhj-2rrf-xx5c` (moyens) ; `GHSA-2jh6-r7qp-8fg4`, `GHSA-3rf5-v82h-xgqv` et `GHSA-84qg-g3px-fp77` (faibles).
- Exige `phil/audit-bundle` 0.3.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

### Ajouté

- `record_reads: true` consigne chaque page qui montre des lignes du journal comme une lecture dans la piste, dans le
  segment de l'export : le journal avec ses filtres (`read.audit.log`), une ligne (`read.audit.row`) et l'historique
  d'un enregistrement (`read.audit.history`), avec l'acteur ; sans `AuditTrail`, une telle page est refusée plutôt que
  montrée sans être consignée.

### Modifié

- Accepte `phil/ddd-bundle` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.

## 0.1.4-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.
- Exige `easycorp/easyadmin-bundle` 5.11 ou plus récent, qui échappe la valeur formatée de `ColorField` dans son
  attribut `title` et borne le numéro de page d'un index ; les avis corrigés en 5.10.1 et 5.10.2 (GHSA-c5xv-2j99-45jj,
  GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) restent exclus.

### Modifié

- Accepte `phil/audit-bundle` 0.2, publiée en même temps que cette version, en plus de la 0.1.
- Exige `phil/ddd-bundle` 0.3, la version mineure publiée le 2026-12-01, et aucune plus ancienne.

## 0.1.3-alpha - 2026-11-26

### Modifié

- Accepte `phil/ddd-bundle` 0.2 aussi bien que 0.1 (`^0.1@dev || ^0.2@dev`), pour s'installer à côté des identifiants
  typés dans les contrôleurs et le Serializer.

## 0.1.2-alpha - 2026-11-25

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.
- Exige `easycorp/easyadmin-bundle` 5.10.4 ou plus récent, la version qui corrige GHSA-f7rw-7wx5-3c54 : un lien vers
  une route, comme les liens de menu du journal et de la chaîne, passait ses `routeParams` au contrôleur de cette route
  comme arguments.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Un test prouve qu'un jeton anonyme se voit refuser `PHIL_AUDIT_VIEW` et `PHIL_AUDIT_HISTORY`, avec ou sans un rôle
  de l'historique, avec les rôles que détient tout utilisateur connecté, sous une politique qui permet tout et n'est
  alors jamais interrogée, et sous chaque stratégie du gestionnaire de décision d'accès.
- Exige la dernière mineure de chaque dépendance (`twig/twig` 3.31, `easycorp/easyadmin-bundle` 5.10), et de chaque
  dépendance de développement (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4,
  `symfony/ux-twig-component` 3.8, …).

## 0.1.0-alpha - 2026-11-14

### Ajouté

- `AuditViewerController`, les pages du journal d'audit sous chaque tableau de bord EasyAdmin : le journal avec ses
  filtres et ses pages à curseur, une ligne avec son contenu — ses champs quand un `PayloadReader` lit sa version — et
  si elle correspond à son hachage, l'historique d'un enregistrement, l'état de la chaîne de hachage groupé par site et
  la vérification d'un segment ; chaque réponse privée et non stockée. Chaque ligne qu'énumère une page du journal est
  soumise à `PHIL_AUDIT_VIEW` avec son `AuditRow`, et chaque segment de la page de la chaîne avec son nom, pour qu'une
  `AuditAccessPolicy` qui restreint par enregistrement ou par site tienne aussi sur les listes ; une ligne refusée est
  écartée.
- L'export CSV des filtres du journal, au plus `export_limit` lignes lues, chacune soumise à `PHIL_AUDIT_EXPORT` avec
  son `AuditRow` et écartée quand elle est refusée, derrière un jeton CSRF, inscrit dans la piste —
  `audit.export`, l'acteur, les filtres et la limite — avant sa première ligne ; une cellule qu'un tableur lirait
  comme une formule — elle commence par `=`, `+`, `-`, `@`, une tabulation, un retour de chariot ou un saut de ligne —
  est écrite après un `'`.
- `AuditFilters`, les filtres de la page lus d'une chaîne de requête ou d'un formulaire — le locataire parmi eux —, la
  période dans le fuseau horaire du lecteur, une date-heure de mauvaise forme refusée avant d'être analysée.
- `AuditHistoryActions`, une extension des actions d'EasyAdmin : une action « Historique » sur la page de détail et
  l'index de chaque contrôleur CRUD dont l'entité implémente `Auditable`, montrée à qui se voit accorder
  `PHIL_AUDIT_HISTORY` sur l'enregistrement.
- `AuditViewerVoter`, qui accorde `PHIL_AUDIT_VIEW`, `PHIL_AUDIT_HISTORY` et `PHIL_AUDIT_EXPORT` à leurs rôles,
  interrogé avec la ligne, l'enregistrement ou le segment, et dit pourquoi ; il n'accorde qu'une fois que
  l'`AuditAccessPolicy` de l'application, quand il y en a une, permet l'attribut sur son sujet, pour qu'il n'élargisse
  jamais l'accès sous la stratégie `affirmative` ; `AuditViewerAdmin::menuItems()`, les liens du menu d'un tableau de
  bord.
- Les clés `role`, `export_role`, `history_role`, `access_policy`, `history_action`, `export_segment`, `export_limit`,
  `page_size` et `timezone` ; le port `AuditAccessPolicy`.
- La cible de fuzz `log-filters`.
- Les gabarits, qui étendent la page de contenu d'EasyAdmin, et les traductions du domaine `phil_audit_viewer` en
  anglais et en français.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
