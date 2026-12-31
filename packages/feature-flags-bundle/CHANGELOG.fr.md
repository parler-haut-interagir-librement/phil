<!-- phil-dev source-sha256=04feebd1a5bfbf8f09da64e84f462aef47525db0e8c61abd913420068c218214 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/feature-flags-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.3-alpha.

### Modifié

- N'exige plus que `phil/ddd`, et non `phil/ddd-bundle`, dont il ne se servait pas. Une application qui emploie
  elle-même `phil/ddd-bundle` l'exige dans son propre `composer.json`.

## 0.3.2-alpha - 2026-12-29

### Modifié

- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.3.1-alpha - 2026-12-22

### Modifié

- `updated_at` de `phil_feature_flags_definition` et de `phil_feature_flags_state` est écrit et lu en
  `datetime_utc_immutable` plutôt qu'en `datetime_immutable` : le moment d'un changement ne dépend plus du fuseau de PHP
  ni de celui de l'horloge (CT-05). Le type SQL des colonnes ne change pas, donc aucune migration ne suit. Les rangées
  écrites pendant que PHP tournait dans un autre fuseau qu'UTC gardent leur heure murale : convertissez-les une fois
  avec `phil-dev utc:convert phil_feature_flags_definition.updated_at phil_feature_flags_state.updated_at --from=<fuseau>`
  de `phil/dev-tools` 0.9, `--force` pour écrire. Voir `doc/fr/database-store.md`.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.
- Exige `phil/circuit-breaker-bundle` 0.3.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.3.0-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd` 0.1 et `phil/ddd-bundle` 0.5 : les erreurs, identifiants et événements du domaine du bundle
  viennent de `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) au lieu de `Phil\DddBundle\Domain\…`, sans alias. Une
  application qui les attrape sous leurs anciens noms change ses `use`.
- Accepte `phil/enums` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.

### Sécurité

- Exige `phil/circuit-breaker-bundle` 0.3.2-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.2.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/routing` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.
- Exige `phil/circuit-breaker-bundle` 0.3.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.
- Exige `phil/ddd-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.0-alpha - 2026-12-15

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

### Ajouté

- Les écrans d'administration dans une interface d'administration EasyAdmin : quand EasyAdminBundle 5.11 ou plus récent
  est enregistré, `FlagAdminController` est greffé sur chaque tableau de bord par `#[AdminRoute]` (`admin_flags_list`,
  `admin_flags_create`, `admin_flags_show`, `admin_flags_toggle` et `admin_flags_edit` sous un tableau de bord dont la
  route est `admin`), avec le même opérateur, la même garde et les mêmes formulaires, rendus dans
  `@PhilFeatureFlags/easyadmin/layout.html.twig` ; leurs liens et leurs redirections restent sur le tableau de bord.
  Les routes propres du bundle fonctionnent comme avant, sans EasyAdmin.
- `FeatureFlagsAdmin::menuItem()`, le lien du menu du tableau de bord vers la liste (`MenuItem::linkTo()` sur l'action
  `list`).
- `FlagAdminController::NAME`, l'alphabet des noms d'indicateur comme exigence de route.
- Les gabarits d'administration reçoivent `routes`, le nom de route de chaque écran pour la requête.

### Modifié

- Les gabarits d'administration font leurs liens par `routes` plutôt que par les noms de route du bundle ; une
  application qui remplace un écran devrait faire de même, pour que ses liens restent sur un tableau de bord EasyAdmin.
- `FlagAdminController::list()` reçoit la requête.
- La section sur la mise en page de [la documentation d'administration](doc/fr/admin.md) décrit l'interface
  d'administration EasyAdmin.
- Accepte `phil/ddd-bundle` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.

## 0.1.5-alpha - 2026-12-11

### Modifié

- Accepte `phil/circuit-breaker` 0.2, la version mineure qu'ouvre sa branche principale, en plus de la 0.1.
- Accepte `phil/circuit-breaker-bundle` 0.3, la version mineure qu'ouvre sa branche principale, en plus de la 0.2.

## 0.1.4-alpha - 2026-12-08

### Sécurité

- Exige `phil/circuit-breaker-bundle` 0.2.1-alpha, dont `CircuitOpen` montre une URL par sa seule origine ; les versions
  antérieures ne sont plus acceptées.

### Modifié

- Exige `phil/ddd-bundle` 0.3, la version mineure publiée le 2026-12-01, et aucune plus ancienne.

## 0.1.3-alpha - 2026-11-26

### Modifié

- Accepte `phil/ddd-bundle` 0.2 aussi bien que 0.1 (`^0.1@dev || ^0.2@dev`), pour s'installer à côté des identifiants
  typés dans les contrôleurs et le Serializer.

## 0.1.2-alpha - 2026-11-25

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Exige la dernière mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `twig/twig` 3.31,
  `phil/circuit-breaker-bundle` 0.2), et de chaque dépendance de développement (`doctrine/doctrine-bundle` 3.4). Les
  états des drapeaux sont lus par le fournisseur de types de la connexion, comme le demande DBAL 4.6, au lieu du
  `Type::getType()` statique.

### Corrigé

- `phil/circuit-breaker-bundle` 0.2 est accepté à côté de 0.1 : le paquet ne s'installait pas à côté de la version
  publiée le 2026-11-20.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- Les drapeaux, les fournisseurs, le magasin d'états, l'évaluation une fois par requête, les raisons et les codes
  d'erreur nommés d'après la spécification OpenFeature (`STATIC`, `TARGETING_MATCH`, `SPLIT`, `DEFAULT`, `DISABLED`,
  `ERROR` ; `FLAG_NOT_FOUND`, `PARSE_ERROR`, `GENERAL`), sans dépendance à OpenFeature. Une évaluation ne lance jamais
  d'exception : un fournisseur ou une source d'états qui échoue donne une évaluation `ERROR`, désactivée, journalisée
  sur le canal `feature_flags` et mémorisée pour la requête ; `Evaluation::failed()`. `FlagEvaluator` résout le contexte
  à chaque évaluation et mémorise par contexte, sous une clé de mémoire construite une fois par instance de contexte et
  gardée dans une `WeakMap`, pour qu'un drapeau lu avant que le pare-feu ne charge l'utilisateur ne réponde jamais pour
  cet utilisateur. `FlagEvaluator::definition()`, `FlagDefinition::readsAnyOf()` et `Rule::reads()`, l'attribut que lit
  une règle. `FlagCatalog` distingue un drapeau absent d'un drapeau illisible : `unreadable()`, `lookup()` et
  `UnreadableEntry`.
- Le ciblage (appartenance, déploiements progressifs stables par pourcentage).
- Les expériences A/B et le comptage des expositions.
- Les métadonnées et l'échéance.
- La bascule et l'éditeur audités, les révisions, les conflits.
- Un drapeau par circuit de `phil/circuit-breaker-bundle`, `circuit-open.<key>`, inactif et de sorte `ops`, déclaré
  par `ForceOpenFlagsPass` ; `FlagCircuitOverride`, étiqueté `phil_circuit_breaker.override`, force l'ouverture du
  circuit tant que son drapeau est actif.
- Le magasin en base de données (Doctrine DBAL, écouteur du schéma), testé sur SQLite, MySQL 8 et PostgreSQL. Une
  ligne stockée qui ne se lit plus est illisible, et non absente : son drapeau s'évalue comme `PARSE_ERROR`, et
  `DiagnosableFlagProvider` l'énumère comme un `UnreadableFlag` avec sa raison.
- L'attribut de contrôleur, la condition de route, les fonctions Twig, testés dans un noyau. Une condition de route
  refuse, avec `FlagNotRoutable`, un drapeau avec une règle ou une expérience sur le sujet ou le locataire, qu'elle
  évaluerait avant l'authentification ; un tel drapeau garde son contrôleur avec `#[IsFeatureEnabled]`.
- La commande d'énumération avec `--fail-on-expired`, testée dans un noyau ; elle nomme chaque drapeau illisible avec
  sa raison.
- Les écrans d'administration, la garde de même origine, testés dans un noyau. La liste et une page qui lui est propre
  montrent un drapeau illisible avec sa raison ; il n'est ni basculé, ni modifié, ni recréé sous son nom. La page du
  drapeau ne rapporte que les résultats `toggled`, `created`
  et `edited` de `done`, jamais un autre texte de la chaîne de requête.
- `FeatureFlagsDataCollector`, qui garde ce qu'une requête a évalué sous forme de `FlagsReport`, et son gabarit du
  profileur.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
