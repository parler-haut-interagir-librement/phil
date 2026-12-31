<!-- phil-dev source-sha256=83046eb43ef57f5a045dd617c9a9f101219184621c4df4eb8d294251547a3dd3 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/analytics-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.3-alpha.

### Modifié

- N'exige plus que `phil/ddd`, et non `phil/ddd-bundle`, dont il ne se servait pas. Une application qui emploie
  elle-même `phil/ddd-bundle` l'exige dans son propre `composer.json`.

## 0.4.2-alpha - 2026-12-29

### Modifié

- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

## 0.4.1-alpha - 2026-12-26

### Modifié

- Accepte `phil/rate-limit` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.3.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- La limite du point de collecte ne laisse plus tout passer quand la cache du sel est en panne. `CacheSaltStore` ignorait
  un enregistrement refusé : chaque requête tirait alors son propre sel, aucune empreinte de client ne revenait deux
  fois, et aucun budget n'était dépensé. Il lance maintenant `SaltUnavailable`, et le point de collecte répond 429 et ne
  compte rien tant que la réserve ne garde pas le sel.

## 0.4.0-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd` 0.1 et `phil/ddd-bundle` 0.5 : les erreurs, identifiants et événements du domaine du bundle
  viennent de `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) au lieu de `Phil\DddBundle\Domain\…`, sans alias. Une
  application qui les attrape sous leurs anciens noms change ses `use`.

### Sécurité

- Refuse `symfony/routing` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.
- Exige `phil/rate-limit` 0.1.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.3.0-alpha - 2026-12-16

### Ajouté

- [Cadre légal](doc/fr/legal-framework.md) : les compteurs ne relèvent pas de l'article 23 de la loi québécoise et de
  son règlement sur l'anonymisation, puisque rien de personnel n'est recueilli pour les faire ; `counts()`, non masqué,
  ne se publie que par `SmallNumberSuppression` ; l'adresse du client vient de `Request::getClientIp()` et des
  mandataires de confiance, jamais d'un `X-Forwarded-For` brut ; la période de `ForgottenSalt` couvre les rotations de
  l'heure au mois des autres outils.

### Modifié

- Exige `phil/ddd-bundle` 0.4, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur
  les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603`
  (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267`.
- Exige `phil/ddd-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.4-alpha - 2026-12-08

### Sécurité

- Exige `phil/ip-anonymizer` 0.1.1-alpha, qui ne laisse plus passer l'adresse IPv4 d'un client par une adresse 6to4,
  Teredo ou NAT64 ; les versions antérieures ne sont plus acceptées.

## 0.2.3-alpha - 2026-12-01

### Modifié

- Exige `phil/ddd-bundle` 0.3, la version mineure publiée le 2026-12-01, et aucune plus ancienne.
- L'horaire `phil_analytics` garde son état par défaut : le bundle ajoute en tête `stateful: true` et
  `process_only_last_missed_run: true` à `scheduler.schedules.phil_analytics` de Symfony 8.2, pour qu'un *worker* qui
  redémarre reprenne là où le précédent s'est arrêté, envoie une seule fois une exécution manquée, et s'exécute sous le
  verrou `scheduler_phil_analytics` de `lock.factory` quand ce service existe. Le
  `scheduler.schedules.phil_analytics` propre à l'application passe par-dessus ces options ; la doc dit comment
  partager le bassin et le verrou entre les hôtes.

## 0.2.2-alpha - 2026-11-26

### Modifié

- Accepte `phil/ddd-bundle` 0.2 aussi bien que 0.1 (`^0.1@dev || ^0.2@dev`), pour qu'il s'installe à côté des
  identifiants typés dans les contrôleurs et le Serializer.

## 0.2.1-alpha - 2026-11-24

Chaque en-tête `Sec-GPC` d'une requête est lu. Voir
[Signaux de confidentialité](doc/fr/privacy-signals.md).

### Modifié

- Les tests Node résolvent `@hotwired/stimulus` vers leur bouchon avec un crochet synchrone donné à
  `module.registerHooks()`, sur le fil de chargement, au lieu de `module.register()`, que Node rend obsolète (DEP0205).
- Les dépendances de développement demandent la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8,
  `doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4).

### Corrigé

- Un navigateur qui envoyait le Global Privacy Control dans un second en-tête `Sec-GPC`, ou dans une liste comme
  `Sec-GPC: 0, 1`, était compté : `CollectController` joint chaque occurrence de l'en-tête par des virgules, et
  `PrivacySignals::fromHeaders()` lit une valeur `1` débarrassée de ses espaces parmi elles comme le signal. `DNT` est
  encore lu comme une seule valeur.

## 0.2.0-alpha - 2026-11-18

Une métrique n'est lue que sous sa forme canonique, et les clés des tables de compteurs
se comparent octet par octet sur MySQL et MariaDB. Voir [Mise à niveau depuis 0.1](doc/fr/counters.md#mise-à-niveau-depuis-01).

### Ajouté

- `MeasureNames::METRICS`, `MeasureNames::NAMED_METRICS` et `MeasureNames::isMetric()` : si une métrique est l'une de
  celles qu'écrit le bundle, sous sa forme exacte, l'une de `METRICS` ou `goals.<goal>` et `server_events.<event>`.
- `CounterTables::configure()` reçoit la plateforme de la connexion comme deuxième argument.

### Modifié

- `CounterReader::read()` et `readAcross()` lèvent `InvalidValue` pour une métrique que refuse
  `MeasureNames::isMetric()` et pour une dimension qui n'est pas un nom de `CounterKey::NAME_PATTERN`, avant
  qu'aucun magasin soit interrogé.
- `SharedView::mayShow()` refuse une métrique que refuse `MeasureNames::isMetric()`.
- Sur MySQL et MariaDB, les colonnes `site`, `metric`, `dimension` et `dimension_value` de `phil_analytics_counter` et
  de `phil_analytics_monthly_counter` sont en `utf8mb4` avec la collation `utf8mb4_bin` ;
  `doctrine:migrations:diff` écrit la migration d'une installation existante.

### Sécurité

- Un lecteur autorisé à lire un site mais pas le compte de chaque lien sortant pouvait le lire sous une variante de
  casse de sa métrique : `CounterReader` refusait `outbound_link` par une comparaison exacte, puis remettait
  `OUTBOUND_LINK` au magasin, dont le `WHERE metric = ?` trouvait les lignes privées sous la collation par défaut
  insensible à la casse de MySQL et MariaDB. Le lecteur et `SharedView::mayShow()` refusent maintenant toute métrique
  hors des noms canoniques, et les clés des compteurs se comparent octet par octet.

## 0.1.1-alpha - 2026-11-14

### Sécurité

- `rate_limiter.lock_factory` prend par défaut `lock.factory`, pris quand il est défini, comme le fait
  FrameworkBundle : le limiteur de la collecte réserve sous ce verrou, pour que deux envois d'un même client qui lisent
  la même fenêtre ne puissent plus franchir tous les deux sa dernière place. `null` continue de réserver sans verrou.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- Les compteurs, les jours UTC, les sites (`CounterKey`, `UtcDay`, `SiteId`).
- Les routes déclarées (`DeclaredRoute`, `DeclaredRoutes`) : un chemin n'est essayé que contre les routes de son nombre
  de segments, et `DeclaredRoute` compte ses segments littéraux une fois ; `DeclaredRoute::length()` donne le nombre de
  segments.
- Les origines et la forme de la projection de collecte (`Origin`, `CollectionSite`, `SiteStatus`, avec le
  `MeasurePlan` du site). Une origine est lue par l'analyseur d'URL WHATWG de PHP, comme la lit un navigateur : un hôte
  international sous sa forme ASCII, les informations d'utilisateur refusées, une barre oblique inverse terminant
  l'hôte d'un `Referer`.
- L'admission d'une page vue (`AdmissionRule`, `Admission`) — implémentée et testée, sur le `Verdict` de
  `phil/bot-detection-bundle`.
- L'empreinte du client pour le limiteur (`ClientDigester`, `ClientDigest`), un `Pipeline` de `phil/ip-anonymizer`
  qui exécute `Truncation(32, 64)` puis `KeyedHash` sous un `SaltProvider`.
- La classification des référents (`HostList`, `ReferrerClassifier`, `ReferralKind`). `HostList` garde ses entrées
  littérales dans un ensemble haché, cherché une fois par suffixe de l'hôte, et ses entrées `{}` dans un arbre
  d'étiquettes que l'hôte descend à partir de la droite, si bien qu'une liste de milliers d'entrées `{}` correspond
  aussi vite qu'une courte.
- Les classes d'appareils et les pays (`DeviceClass`, `CountryCode`, `GeoDatabaseFreshness`).
- Les signaux de confidentialité (`PrivacySignals`).
- La suppression des petits nombres (`SmallNumberThreshold`, `SmallNumberSuppression`, `SuppressedCounts`) : le groupe
  « autre » ne s'affiche que quand sa somme atteint le seuil, et un groupe de plusieurs compteurs dont la somme est
  sous le seuil est caché, puisque sa somme trahit ses compteurs.
- Ce que mesure un site (`MeasurePlan`, `ClosedList`, `DeclaredDimension`, `MeasureEvent`, `MeasureNames`,
  `MeasureCounters`), chaque valeur vérifiée selon une liste fermée : les clics en agrégé par défaut
  (`ClickTracking`), les objectifs et la conversion par visite sur petits nombres cachés (`Goal`, `ConversionRate`),
  les téléchargements, les pages introuvables et les formulaires, les paires de routes (`RouteTransition`), la
  profondeur de lecture et le temps actif par tranches (`ScrollDepth`, `ActiveTime`), les termes de recherche
  (`SearchTerm`), et les variantes comme dimension déclarée.
- Les liens sortants vers n'importe quel hôte (`OutboundHost`), et le compte de chaque lien qu'une application a écrit
  dans une page, lu par son auteur et les administrateurs seulement (`DeclaredOutboundLink`, `LinkCountReader`).
- Les événements que compte le serveur de l'application (`ServerEventCounter`, `MeasureNames::SERVER_EVENTS`), chacun
  une valeur de la liste fermée `server_events` du site, avec ses dimensions déclarées ;
  `CollectionProjection::site()` lit un site par sa référence.
- Ce que lit un tableau de bord (`CounterReader`, `ReaderScope`) : une métrique sur au plus 400 jours, pour un site ou
  additionnée sur plusieurs, sous la règle des petits nombres ; un site hors de la portée du lecteur se lit comme un
  site qui n'existe pas.
- Des compteurs quotidiens gardés 13 mois, puis des totaux mensuels (`CounterRetention`, `UtcMonth`).
- Des liens de partage et un tableau public, révocables (`ShareToken`, `SharedView`), des rapports (`ReportCadence`,
  `ReportPeriod`, `ReportSubscription`) et des alertes sur un pic ou un creux (`TrafficAlertRule`, `TrafficAlert`,
  `TrafficAlertKind`, `TrafficAlertRun`).
- `CounterStore`, `CollectionProjection`, `CollectionRateLimiter`, `CountryResolver`, `CrawlerDetector`,
  `OutboundLinkDirectory`, `CounterRollup`, `SharedViews`, `ReportSubscriptions`, `ReportSender` et
  `TrafficAlertNotifier` (contrats) ; `RobotVerdictCounter`, de `phil/bot-detection-bundle` (réutilisé plutôt que
  redéclaré).
- La configuration `phil_analytics` (`AnalyticsConfiguration`, `AnalyticsServices`) : le seuil des petits nombres, les
  listes d'hôtes de recherche, sociaux et indésirables avec leurs valeurs par défaut, les sites, et chaque adaptateur
  nommé par un mot-clé pour celui du bundle ou par l'identifiant d'un service de l'application, vers lequel le contrat
  reçoit alors un alias ; par site, ses objectifs, formulaires, noms de clics, niveau de clics, extensions de
  téléchargement, dimensions et événements de serveur.
- Les adaptateurs par défaut : `DbalCounterStore` et `DbalCounterRollup` dans deux tables d'une connexion Doctrine
  (`CounterTables`, ajoutées au schéma de l'ORM par `CounterSchemaListener`), une incrémentation sous forme d'`UPDATE`,
  sinon un `INSERT` réessayé comme `UPDATE` sur une insertion concurrente ; `CacheSaltStore`, le sel de chaque jour UTC
  dans un bassin PSR-6 sous un verrou facultatif, pour `ForgottenSalt` ; `SymfonyCollectionRateLimiter`, une fenêtre
  glissante de Symfony Rate Limiter par site et empreinte qui échoue en position fermée ;
  `ConfiguredCollectionProjection`, les sites de la configuration ; `UserAgentCrawlerDetector`,
  `UnknownCountryResolver` et `NoOutboundLinks`. Sans DoctrineBundle et sans magasin nommé, rien de ce qui compte n'est
  câblé. Dans l'environnement `prod`, la construction refuse un bassin de sel ou de limiteur local à chaque serveur,
  par `RateLimitGuard` de phil/rate-limit, à moins que `single_server` soit fixé.
- Le point d'accès de collecte : `Collector`, l'ordre de collecte d'une `CollectionRequest` à un `CollectionOutcome`,
  un corps lu jusqu'à 4096 octets et décodé jusqu'à une profondeur de trois ; `CollectController` et la route sans
  état `phil_analytics_collect` (`config/routes.php`), `POST` seulement, qui répond sans corps. Les verdicts de robots
  sont comptés par site et par jour sous `MeasureNames::ROBOT_VERDICTS`.
- Les tâches quotidiennes sur l'horaire Symfony Scheduler `phil_analytics` (`AnalyticsSchedule`), à une heure UTC
  configurée : la rétention (`CounterRetentionRun`), les rapports dus un lundi ou un premier du mois (`DueReports`), et
  la vérification des objectifs surveillés avec `phil/broken-flow-alerts` (`GoalCompletionHistory`), les alertes
  envoyées par Symfony Notifier à moins qu'un `AlertSender` soit nommé, et les alertes de trafic des sites surveillés
  (`traffic_alerts`), envoyées à un `TrafficAlertNotifier` ; des messages sans contenu (`ApplyCounterRetention`,
  `SendDueReports`, `CheckBrokenFlows`, `CheckTrafficAlerts`).
- Le script de collecte : le contrôleur Stimulus `collect` (`assets/src/collect_controller.js`) et sa page vue
  (`assets/src/collect.js`), testés sous l'exécuteur de tests de Node (`tests/js`). Une page que Turbo rend après la
  première envoie la page précédente comme référent, si bien que la navigation avec Turbo compte une seule visite ; le
  script n'envoie que l'origine du référent, jamais son chemin, par un `fetch` maintenu en vie sans identifiants, la
  balise seulement sans `fetch`. Il signale les clics, les téléchargements, les liens sortants, les formulaires
  déclarés, les pages introuvables et les recherches, et envoie une fois jusqu'où une page a été lue et pendant combien
  de temps, au `pagehide` ou quand Turbo remplace la page.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README, et son miroir français dans
  `README.fr.md` et `doc/fr/`.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
