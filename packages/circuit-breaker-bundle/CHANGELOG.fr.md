<!-- phil-dev source-sha256=7db080dcb823220b15a409bca36f949fb7c4805f574b5cb2b0b5ffaa69cc27cf -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/circuit-breaker-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.5-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/monitoring-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

## 0.3.4-alpha - 2026-12-26

### Modifié

- Accepte `phil/rate-limit` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.3.
- Les dépendances de développement acceptent `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale,
  ainsi que 0.5.1.
- Les dépendances de développement acceptent `phil/monitoring-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.5.

## 0.3.3-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/monitoring-bundle` 0.5, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.3.2-alpha - 2026-12-18

### Sécurité

- Refuse `symfony/http-client` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand
  l'application l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-client` `CVE-2026-151740` (élevé),
  `CVE-2026-149624`, `CVE-2026-149625`, `CVE-2026-149634`, `CVE-2026-149651`, `CVE-2026-149652`, `CVE-2026-151737`,
  `CVE-2026-151741` et `CVE-2026-149626`.
- Exige `phil/rate-limit` 0.1.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.3.1-alpha - 2026-12-16

### Modifié

- Accepte `phil/monitoring-bundle` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

### Sécurité

- Exige `symfony/http-foundation` et `symfony/http-kernel` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743`.

## 0.3.0-alpha - 2026-12-11

### Ajouté

- Les disjoncteurs distribuent les changements de leurs circuits par le service `event_dispatcher`, quand il existe.
- `CircuitTransitionLogger` : une ligne de journal par changement, sur le canal `circuit_breaker`, un avertissement quand
  un circuit s'ouvre et une notice quand il passe en demi-ouverture ou se ferme.
- `CircuitsHealthCheck`, pour `phil/monitoring-bundle` : dégradé tant qu'un circuit est ouvert ou à demi ouvert, en les
  nommant, pour qu'un repli qui tourne des jours soit vu et signalé. `integrations.monitoring` vaut `auto`, par défaut,
  `on` ou `off`.

### Modifié

- `phil/circuit-breaker-bundle` demande `psr/event-dispatcher` et `psr/log`.
- L'alias de la branche `main` est `0.3.x-dev`, la version mineure qu'ouvrent ces changements, pour que les paquets
  qui exigent la 0.3 s'installent à côté de la branche principale.
- Exige `phil/circuit-breaker` 0.2, dont le `CircuitBreaker` envoie les changements de ses circuits.

## 0.2.1-alpha - 2026-12-08

### Modifié

- Les dépendances de développement demandent la dernière mineure de chaque dépendance
  (`symfony/http-client-contracts` 3.8).

### Sécurité

- Le message de `CircuitOpen` montre l'URL de la requête non envoyée par sa seule origine, `/…` tenant lieu de ses
  informations d'utilisateur, de son chemin, de sa requête et de son fragment, là où il montrait l'URL entière ; une URL
  relative au `base_uri` du client devient `…`, le circuit nommant le service.

## 0.2.0-alpha - 2026-11-20

Dans l'environnement prod, les états des circuits doivent être partagés par tous les serveurs. Voir
[Mise à niveau depuis la 0.1](doc/fr/installation.md#mise-à-niveau-depuis-la-01).

### Ajouté

- L'option `single_server` : accepte un `cache_pool` local au serveur dans l'environnement prod, pour une application
  sur un seul serveur.
- `SharedStateGuard`, la passe de compilation qui refuse dans l'environnement prod un `cache_pool` qui reste sur chaque
  serveur — l'adaptateur filesystem, APCu, array ou system de `symfony/cache`, `cache.app` par défaut —, comme le dit le
  `StoreLocality` de phil/rate-limit, sauf si `single_server` vaut `true` ou si un `state_store` est nommé.

### Modifié

- Le bundle exige phil/rate-limit.
- Un conteneur prod avec des circuits, sans `state_store` et avec un `cache_pool` local s'arrête avec un message qui
  nomme le pool et les deux issues : chaque serveur comptait ses propres échecs et ouvrait ses propres circuits.

## 0.1.1-alpha - 2026-11-17

Documentation seulement.

### Modifié

- Le README, en anglais et en français, dit ce que fait le paquet, sans la formulation de ses premières ébauches.
- `CONTRIBUTING.md` dit ce que fait le paquet et comment y travailler, sans la formulation de ses premières ébauches.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `PhilCircuitBreakerBundle` et la configuration `phil_circuit_breaker` : l'horloge, le magasin des états, le pool de
  cache du magasin par défaut, et les circuits, chacun avec sa politique — son seuil de lenteur et son taux d'appels
  lents compris — et le client HTTP à placer derrière lui.
- `ConfiguredCircuitBreakers` : les circuits de la configuration, lus une fois au chargement pour qu'une mauvaise clé
  ou une mauvaise politique fasse échouer la construction du conteneur avec son chemin.
- `CacheCircuitStateStore` : les états dans un pool de cache PSR-6 partagé par les *workers*, sous le préfixe
  `phil_circuit_breaker.circuit.`, les appels lents de la fenêtre avec les autres compteurs ; une entrée que le pool a
  perdue ou qu'il garde sous une autre forme se lit comme un circuit fermé.
- `CircuitBreakingHttpClient` et `CircuitOpen` : un client HTTP derrière son circuit, une requête refusée avant de
  partir tant que le circuit est ouvert, un `5xx` ou une erreur de transport comptés comme un échec, toute autre réponse
  comme un succès ; chaque requête mesurée jusqu'à sa réponse ou son erreur — le `total_time` du transport, ou le temps
  monotone depuis sa création —, sa durée inscrite avec le résultat pour que les requêtes lentes comptent.
- Les dérogations : les services étiquetés `phil_circuit_breaker.override` interrogés ensemble par
  `CircuitOverrides`, un service qui implémente `CircuitOverride` étiqueté par autoconfiguration.
- Le paramètre `phil_circuit_breaker.circuit_keys`, les clés des circuits déclarés.
- `CircuitBreakerDataCollector`, `CircuitsReport` et le panneau des circuits du profileur : l'état de chacun à la fin
  de la requête, et combien ne sont pas fermés.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
