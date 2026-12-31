<!-- phil-dev source-sha256=865d2642f85952a943840be7d03c03e5168f60d401c46816f02225ef3b0faf8d -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/moderation-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.6.1-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/notifications-bundle` 0.10, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.9.

### Corrigé

- Un numéro de page trop grand pour un entier dans l'adresse, `?page=99999999999999999999`, se lit de nouveau comme la
  page la plus lointaine : le Serializer de Symfony 8.2.3 le refuse, et la première page s'affichait.

## 0.6.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne ; un membre sorti du bac à sable par l'approbation d'un autre y
revient, et ce qu'il a publié entre-temps est à revoir. Voir [Mise à niveau depuis
0.5](doc/fr/installation.md#mise-à-niveau-depuis-05). Sur PostgreSQL, il n'y a rien à exécuter. Si une migration qui
retirait les index uniques a été exécutée sur MySQL, supprimez les doublons écrits depuis, puis le prochain diff les
rajoute. Sur SQLite, le prochain diff écrit une migration qui reconstruit les tables avec leurs lignes ; d'ici là, les
anciennes contraintes refusent toujours les doublons.

### Sécurité

- Sur MySQL et MariaDB, `Ada` ne sort plus du bac à sable quand `ada` en sort : l'écouteur de schéma ne donnait pas sa
  plateforme à `ModerationTables::configure()`, si bien que les tables créées par `doctrine:migrations:diff` ignoraient
  la casse et les accents, et un nouveau membre pouvait publier sans examen. Les notes, exposés des motifs, recours et
  signalements de deux tels membres étaient lus ensemble. Les clés prennent maintenant la collation `utf8mb4_bin` que la
  documentation promettait.
- Refuse `phil/notifications-bundle` avant la 0.9.0-alpha, sa dernière version de sécurité, quand il est installé ;
  les versions antérieures ne sont plus acceptées.

### Corrigé

- `doctrine:migrations:diff` n'écrit plus de migration qui retire les index uniques qui gardent un seul exposé des
  motifs et un seul appel par décision, `uniq_phil_moderation_statement_decision` et
  `uniq_phil_moderation_appeal_decision` : chaque diff après le premier le faisait, et cette migration les enlevait sur
  MySQL et échouait sur PostgreSQL. Les tables les déclarent maintenant comme des index uniques, ce que Doctrine relit.

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.9, la version mineure qui sort avec lui, et
  aucune plus ancienne.

## 0.5.1-alpha - 2026-12-26

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.8, la version mineure qui sort avec lui, et
  aucune plus ancienne.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Refuse `phil/notifications-bundle` avant la 0.8.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.5.0-alpha - 2026-12-22

### Modifié

- **Rupture.** Les pages dessinent la recette `Select` de `phil/ux-kit-bundle` là où elles dessinaient
  `NativeSelect`, que le kit y a fondue : installer `select` au lieu de `native-select`. Le contrôle est le même
  `select`, sous le `data-slot` `select`, ses options sous `select-option`.
- Les alertes prennent le nouvel `Alert` de `phil/ux-kit-bundle` : le refus d'un formulaire et l'afflux de
  signalements en `danger` au lieu de `destructive` ; rendues avec la page, aucune ne prend plus de rôle live (`alert`
  ou `status`).
- Les dépendances de développement prennent `phil/incident-mode-bundle` 0.2, la version mineure qui sort avec lui, et
  aucune plus ancienne.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.4.0-alpha - 2026-12-18

Pour mettre à jour : exécutez la migration qu'écrit `doctrine:migrations:diff`, qui crée les tables
`phil_moderation_appeal` et `phil_moderation_deferral`. Une application qui a son propre `ReportRepository` ou
`DecisionRepository` suit les signatures modifiées ci-dessous.

### Ajouté

- La contestation d'une décision, comme le demande l'article 20 du règlement européen sur les services numériques : le
  membre qu'une décision a restreint la conteste depuis la page de son exposé des motifs, une fois, dans les
  `appeals.window` jours (183 par défaut et au moins). Un autre rôle que celui qui a décidé la tranche, jamais le
  modérateur qui a décidé : `Appeals::resolve()` les refuse. Un masquage ou un retrait annulé rétablit le contenu et
  reste dans l'historique sous le rôle de l'examinateur ; le membre lit l'issue et la réponse, jamais le nom de
  l'examinateur. Pages `phil_moderation_appeals`, `phil_moderation_appeal` et `phil_moderation_statement_appeal` ;
  événements `AppealFiled` et `AppealResolved` ; `appeals: false` les désactive.
- Le masquage pour examen après des signalements : avec `review_hold.reports` (désactivé par défaut), le signalement qui
  porte à ce nombre les signalements ouverts de membres distincts masque le contenu jusqu'à l'examen d'un modérateur,
  avec un signalement de source `review_threshold` et la raison que la plupart des signalements ont donnée. Son auteur
  lit cette raison par `phil_moderation_review_hold()` et `@PhilModeration/_review_hold.html.twig` ; personne d'autre.
  Événement `ContentHeldForReview`.
- Les signalements ajournés : un modérateur met de côté les signalements ouverts d'une cible jusqu'à une date dans les
  90 jours, avec un motif ; la cible quitte la file et revient d'elle-même, ou par `Deferrals::resume()`, une décision
  ou un masquage pour examen. Formulaire sur la page d'une cible ; événement `ReportsDeferred`.
- L'export d'un membre contient ses contestations et les signalements qu'il a ajournés ; l'effacement supprime ses
  contestations et le retire de celles qu'il a tranchées et des ajournements qu'il a faits.

### Modifié

- `ReportRepository::queue()` et `countOpenTargets()` prennent le moment après lequel une cible ajournée attend hors de
  la file, et `DecisionRepository` gagne `find()`.

- Les dépendances de développement prennent `phil/notifications-bundle` 0.7, la version mineure publiée le 2026-12-16,
  et aucune plus ancienne.
- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.

### Sécurité

- L'effacement d'un membre retire, avec son nom, le commentaire qu'il a écrit des signalements qu'il a faits : ce
  commentaire, le sien et que l'export lui donne, restait dans `phil_moderation_report`. Un test lit les lignes brutes de
  chaque table après un effacement, avec `AssertsRawErasure` de `phil/privacy-bundle`.
- Exige `symfony/ux-twig-component` en 3.9.1 : la version de sécurité de Symfony UX du 2026-12-16 l'associe au
  `symfony/ux-live-component` corrigé, qui l'exige, et les versions antérieures ne sont plus acceptées.
  `symfony/ux-twig-component` n'a pas d'avis propre ; les avis de `symfony/ux-live-component` qu'il accompagne :
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` et
  `CVE-2026-153407`.

## 0.3.6-alpha - 2026-12-16

### Sécurité

- Un masquage temporaire ne peut plus laisser un contenu masqué hors de la file de modération.
  `TemporaryHides::hide()` masquait le contenu avant de déposer son signalement, si bien qu'un commentaire que le
  signalement refusait, ou un signalement qui ne pouvait être enregistré, laissait le contenu masqué sans signalement à
  examiner. Le signalement est maintenant construit et mis en file d'abord, puis le contenu masqué : un commentaire
  refusé ne change rien, et un masquage qui échoue laisse un signalement ouvert sur un contenu encore montré.
- Exige `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing`, `symfony/security-core` et
  `symfony/serializer` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé),
  `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`,
  `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ;
  `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-core`
  `CVE-2026-149612`, `CVE-2026-151742` et `CVE-2026-149627` ; `symfony/serializer` `CVE-2026-149609` (élevé),
  `CVE-2026-149611` (élevé), `CVE-2026-149613` (élevé), `CVE-2026-149614` (élevé), `CVE-2026-151725` (élevé),
  `CVE-2026-149615` et `CVE-2026-149636`.

## 0.3.5-alpha - 2026-12-15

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

## 0.3.4-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.
- Refuse `easycorp/easyadmin-bundle` avant 5.11 quand il est installé, la 5.11 échappant la valeur formatée de
  `ColorField` dans son attribut `title` et bornant le numéro de page d'un index ; les avis corrigés en 5.10.1 et 5.10.2
  (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) restent
  exclus.

## 0.3.3-alpha - 2026-12-08

Pour mettre à jour : exécutez la migration qu'écrit `doctrine:migrations:diff`, qui élargit à 36 caractères les
colonnes d'identifiants des tables de modération ; les lignes déjà présentes gardent leurs 32.

### Sécurité

### Modifié

- Les signalements, les décisions, les exposés des motifs et les notes sur les membres sont identifiés par un UUID v7
  de `symfony/uid`, désormais exigé, sous la forme RFC 9562 en minuscules (36 caractères, ordonnés par moment de
  création) au lieu de 32 caractères hexadécimaux aléatoires. `Identifiers::LENGTH` devient 36 et les colonnes
  d'identifiants des tables de modération `VARCHAR(36)` ; les 32 caractères d'une ligne écrite auparavant sont encore
  lus, `Identifiers::PATTERN` acceptant les deux.
- Les pages d'un exposé des motifs et d'une note à retirer reçoivent `AdminController::ID` : `Requirement::UUID` du
  composant Routing, ou 32 caractères hexadécimaux.
- `ext-sodium` n'est plus exigée.

### Obsolète

- `AdminController::HEX`, qui ne correspond qu'aux 32 caractères hexadécimaux d'un identifiant créé avant cette
  version : utilisez `AdminController::ID`.

### Corrigé

- La documentation nomme `phil/trust-levels-bundle`, et non `phil/trust-levels`, comme le paquet qui apporte
  l'adaptateur de `TrustedHiders` : le README, [Crochets](doc/fr/hooks.md) et
  [Points d'extension](doc/fr/extension-points.md).

## 0.3.2-alpha - 2026-12-01

### Modifié

- Les dépendances de développement acceptent `phil/notifications-bundle` 0.5, la version mineure de sa branche
  principale et aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Exige `symfony/serializer`, `symfony/property-access` et `symfony/property-info` 8.2 : les pages lisent leur chaîne
  de requête avec `#[MapQueryString]`, et ont besoin du Serializer de FrameworkBundle, actif dès que
  `symfony/serializer` est installé.

### Corrigé

- La file des modérateurs, le journal public et la liste des exposés des motifs d'un membre lisent `?page=` dans
  `PageQuery` avec `#[MapQueryString]` et `skip_invalid_attributes` : une valeur qui n'est pas un nombre entier
  (`?page=abc`, `?page[]=2`) montre la première page au lieu de répondre 400, une page sous 1 la première, et une page
  au-delà de 100 000 la 100 000e, pour que le décalage de la requête reste borné.

## 0.3.1-alpha - 2026-11-25

### Modifié

- Les dépendances de développement acceptent `phil/notifications-bundle` 0.4 et `phil/privacy-bundle` 0.3, les
  versions mineures de leurs branches principales et aucune plus ancienne, pour que le paquet s'installe seul à côté de
  ces bundles.
- Exige la dernière version mineure de chaque dépendance (`doctrine/dbal` 4.6, `twig/twig` 3.31,
  `symfony/ux-twig-component` 3.8, `symfony/translation-contracts` 3.8) et de chaque dépendance de développement
  (`doctrine/orm` 3.8, `doctrine/doctrine-bundle` 3.4, `easycorp/easyadmin-bundle` 5.10, `symfony/dom-crawler` 8.2,
  …).
- Les dépendances de développement exigent `easycorp/easyadmin-bundle` 5.10.4 ou plus récent, la version qui corrige
  GHSA-f7rw-7wx5-3c54 : un lien vers une route, comme les liens de menu de ce bundle, passait ses `routeParams` au
  contrôleur de cette route comme arguments.

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.
- Entre en conflit avec `easycorp/easyadmin-bundle` sous 5.10.4, la version qui corrige GHSA-f7rw-7wx5-3c54 : une
  application ne peut installer ce bundle à côté d'un EasyAdmin vulnérable, qui reste facultatif.

## 0.3.0-alpha - 2026-11-20

Le mode incident est celui de `phil/incident-mode-bundle`, que la file offre quand
il est enregistré. Voir [Mise à niveau depuis 0.2](doc/fr/incident-mode.md#mise-à-niveau-depuis-02).

### Ajouté

- La recette Flex dans `recipe/0.3`, sans la clé `incident`, que cette version refuse ; `recipe/0.1` continue de
  servir les versions 0.1 et 0.2.
- `Infrastructure\IncidentMode\IncidentProposal` : le lien vers la page des incidents de `phil/incident-mode-bundle`
  pour le rôle de son administration, et la proposition d'un incident quand les signalements s'emballent et qu'aucun
  n'est en vigueur.
- `ModerationServices::INCIDENT_ROLE_PARAMETER`.
- Des tests fonctionnels d'une inscription, d'une invitation et d'un formulaire refusés par les points de contrôle de
  `phil/incident-mode-bundle` pendant qu'un incident les suspend.

### Modifié

- Le mode incident est offert quand `phil/incident-mode-bundle` est enregistré avec son administration activée, et son
  rôle, `phil_incident_mode.admin.role`, décide qui le voit ; `phil/incident-mode` installé seul ne l'est plus.
- `AdminController` reçoit un `IncidentProposal` à la place du rôle et du panneau des incidents.
- `ModerationPrivacy` ne reçoit plus le magasin des incidents : les incidents qu'un membre a déclenchés ou levés sont
  répondus par `phil/incident-mode-bundle`.

### Retiré

- La clé `incident` de la configuration — `role`, `presets`, `without`, `spare_established` —, désormais refusée.
- Les services de `phil/incident-mode` qu'enregistrait le bundle : le magasin et son écouteur de schéma, les
  préréglages, `IncidentMode`, la levée par Messenger et ses *handlers*, `IncidentRestrictions` et l'alias
  d'`EstablishedMembers`.
- `IncidentPanel`, `CurrentMemberRestrictions`, les pages `phil_moderation_incidents`,
  `phil_moderation_incident_start` et `phil_moderation_incident_lift`, leur gabarit et leurs routes EasyAdmin, et
  `ModerationAdmin::incidentsMenuItem()`.
- La fonction Twig `phil_moderation_suspended()` : `phil_incident_suspended()` de `phil/incident-mode-bundle` répond.
- Les `incidents` de l'exportation d'un membre, et `phil_incident_activation` dans les effets de l'effacement.

## 0.2.0-alpha - 2026-11-18

Les membres, les cibles et les identifiants des cinq tables se comparent octet par octet sur MySQL
et MariaDB. Voir [Mise à niveau depuis 0.1](doc/fr/installation.md#mise-à-niveau-depuis-01).

### Modifié

- `ModerationTables::configure()` et `ModerationTables::tables()` reçoivent la plateforme de la connexion, et
  l'écouteur de schéma la donne : sur MySQL et MariaDB, les identifiants des lignes et des décisions, `target_type` et
  `target_id`, et les membres — `reporter`, `moderator`, `author`, `member`, `recipient` — prennent le jeu de
  caractères `utf8mb4` et la collation `utf8mb4_bin`. PostgreSQL et SQLite gardent leur valeur par défaut, qui compare
  déjà les octets.

### Sécurité

- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, un membre dont l'identifiant ne différait
  d'un autre que par la casse lisait les exposés des motifs adressés à l'autre, la modération lisait leurs notes
  ensemble, un membre sortait du bac à sable pour les deux, et décider d'une cible fermait les signalements ouverts
  d'une cible qui n'en différait que par la casse : les magasins choisissent par membre et par cible en SQL.

## 0.1.0-alpha - 2026-11-15

### Ajouté

- `MemberId`, un identifiant stable qui refuse une adresse courriel, et `TargetReference`, un type et un identifiant.
- `ModerationTarget`, le contrat que chaque paquet implémente pour son contenu, enregistré par l'autoconfiguration ;
  `ProfileTarget` sur les `MemberProfiles` de l'application.
- `Reports` : un signalement par membre et par cible tant qu'il est ouvert, des raisons tirées de la configuration, des
  signalements du bundle pour le contenu retenu, marqué et caché.
- Les rôles de la modération dans la configuration : le premier détenu, les types de cibles que chacun couvre.
- `Decisions` : écarter, approuver, cacher, rétablir, retirer, avertir ; appliquées par le paquet de la cible, fermant
  les signalements ouverts ; l'historique par cible et par auteur.
- `StatementsOfReasons` : une décision qui cache, retire ou avertit vient avec un exposé des motifs à l'auteur — la
  raison, les conditions ou la loi sur lesquelles elle repose (`ReasonGrounds`), les faits, si un signalement ou une
  détection automatisée l'a provoquée, les façons de la contester (`Redress`) —, ses `Grounds` vérifiés avant que
  l'action soit appliquée ; les pages du membre pour ses exposés ; la notification par `phil/notifications-bundle`
  quand la configuration nomme son type.
- `ModerationQueue` : une seule file pour chaque type enregistré, selon le rôle du modérateur.
- `Submissions` : le crochet des mots surveillés (port `WordScreen`) et du bac à sable des premières publications
  (port `SandboxPolicy`, `FirstPostSandbox` par défaut), quitté à la première approbation.
- `TemporaryHides` : le masquage par des membres de confiance (port `TrustedHiders`), revu par la modération.
- `MemberNotes`, les notes de la modération sur un membre.
- `PublicJournal` : les décisions publiques avec leur rôle, jamais le modérateur.
- `ReportSurge`, et le mode incident câblé et proposé quand `phil/incident-mode` 0.2 est installé, avec ses
  `IncidentRestrictions`, qui épargne aux membres établis de son port `EstablishedMembers` les restrictions
  configurées ; `CurrentMemberRestrictions` lui demande le membre de la requête en cours.
- Les événements `ReportFiled`, `DecisionTaken`, `ContentHeld`, `ContentHiddenByMember` et `StatementIssued`.
- Cinq tables DBAL, leurs moments en UTC, ajoutées au schéma que génère l'ORM.
- Les pages de la modération, le formulaire de signalement, le journal public et les exposés des motifs d'un membre,
  dessinés avec des recettes de la trousse PHIL UX, en anglais et en français ; les mêmes pages greffées sur chaque
  tableau de bord EasyAdmin.
- `TokenCurrentMember` et `TokenCurrentModerator`, qui lisent `ModerationMember`, jamais l'identifiant d'utilisateur.
- `ModerationPrivacy`, l'exportation et l'effacement par `phil/privacy-bundle`.
- Une recette Flex, un banc d'essai, et la documentation dans `doc/`.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
