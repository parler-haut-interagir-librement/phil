<!-- phil-dev source-sha256=feae179ad135076e52217c3b847cb3135cb658b14a56438cf34def3c05125c1e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/api-contract-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.0-alpha.

### Ajouté

- `phil:api-contract:purge-idempotency` supprime de la table les clés d'idempotence expirées, avec les réponses qu'elles
  gardaient : à planifier, une fois par jour. Voir [Le stockage](doc/fr/idempotency.md#le-stockage).

### Modifié

- Les dépendances de développement acceptent `phil/tenancy-bundle` 0.5, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.4.

## 0.3.10-alpha - 2026-12-26

### Modifié

- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.

### Sécurité

- Refuse `phil/tenancy-bundle` avant la 0.4.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.3.9-alpha - 2026-12-22

### Corrigé

- `phil:api-contract:verify` accepte un document OpenAPI 3.1 ou 3.2 qui ne déclare que des `webhooks`, et vérifie
  leurs opérations, par `phil/api-contract`; le niveau strict gagne `example-collections`, dix-huit règles en tout.
- Un `ProblemDetailsResponse` écrit le membre `details` de son problème comme un objet, `{}` quand il est vide.
- Une dépréciation observée est gardée pendant le temps prévu autour d'un changement d'heure, quand l'horloge est dans
  un fuseau qui en a un : l'écart était d'une heure.

### Modifié

- Les dépendances de développement prennent `phil/tenancy-bundle` 0.3, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.
- Exige `phil/api-contract` 0.2, la version mineure qui sort avec lui, et aucune plus ancienne.

## 0.3.8-alpha - 2026-12-18

### Sécurité

- Refuse `symfony/http-client` et `symfony/security-core` avant la 8.2.2 quand ils sont installés : le paquet s'en sert
  à l'exécution quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur
  les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-client` `CVE-2026-151740`
  (élevé), `CVE-2026-149624`, `CVE-2026-149625`, `CVE-2026-149634`, `CVE-2026-149651`, `CVE-2026-149652`,
  `CVE-2026-151737`, `CVE-2026-151741` et `CVE-2026-149626` ; `symfony/security-core` `CVE-2026-149612`,
  `CVE-2026-151742` et `CVE-2026-149627`.

## 0.3.7-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation` et `symfony/http-kernel` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743`.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.3.6-alpha - 2026-12-15

### Ajouté

- `#[Idempotent(access: …)]` : une méthode publique du contrôleur qui contrôle l'accès de l'appelant à la ressource,
  exécutée avec les arguments de l'action qu'elle nomme avant chaque requête, un rejeu compris. Elle refuse en levant
  une exception, ou en renvoyant false : un problème `403`, `IdempotencyListener::ACCESS_DENIED`.
- `IdempotencyListener::STORE_UNAVAILABLE` et `IdempotencyListener::ACCESS_DENIED`, les titres des nouveaux problèmes.

### Modifié

- Exige `phil/idempotency` 0.3.2-alpha, pour `WriteNotConfirmed`.

### Sécurité

- Un rejeu d'une action `#[Idempotent]` sautait le contrôle d'accès que l'action faisait dans son corps, et servait la
  réponse conservée à un appelant qui avait perdu l'accès depuis la première requête. L'écouteur ne peut exécuter un
  contrôle qu'il ne voit pas : la documentation exige désormais que chaque point de terminaison dont l'accès dépend de
  la ressource déclare son contrôle comme attribut, ou comme méthode `access` de `#[Idempotent]`, qui s'exécute avant
  chaque rejeu et ne réserve aucune clé quand elle refuse.
- Une réservation dont le stockage ne confirmait pas l'écriture — un pool de cache dont `save()` échouait — laissait
  le contrôleur s'exécuter sans rien pour empêcher une nouvelle tentative de l'exécuter de nouveau : c'est désormais un
  problème `503`, `IdempotencyListener::STORE_UNAVAILABLE`, et le contrôleur ne s'exécute pas. Une réponse dont le
  stockage ne confirme pas la conservation, ou un échec dont il ne confirme pas la marque, est envoyé tel quel plutôt
  que changé en `500` qui inviterait la nouvelle tentative ; la clé reste réservée jusqu'à l'expiration de sa
  réservation.
- Exige `phil/safe-http` 0.5.0-alpha, publiée en même temps que cette version avec ses correctifs de sécurité
  (identifiants gardés sur la première origine d'une redirection, résolution du nom bornée par le délai) ; les versions
  antérieures ne sont plus acceptées.

## 0.3.5-alpha - 2026-12-11

### Modifié

- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

## 0.3.4-alpha - 2026-12-08

### Ajouté

- `idempotency.max_body_bytes`, de 1 à 67108864, 1048576 par défaut : le plus grand corps d'une requête
  `#[Idempotent]`.

### Modifié

- Les dépendances de développement ajoutent `symfony/browser-kit` 8.2, pour le client de test avec lequel la suite
  fonctionnelle connecte un utilisateur sur le pare-feu sans état.

### Sécurité

- `IdempotencyListener` lit le corps dont il prend l'empreinte avec `RequestBody::read()` de phil/safe-http, jusqu'à
  `idempotency.max_body_bytes` et pas plus loin : un corps plus long est un problème `413`, `BODY_TOO_LARGE`, avant
  qu'un octet soit lu quand son `Content-Length` le dit, et aucune clé n'est réservée. Le corps entier était d'abord lu
  en mémoire, quelle que soit sa longueur, avant que le contrôleur s'exécute. Exige `phil/safe-http` 0.3.0-alpha.

## 0.3.3-alpha - 2026-11-27

### Modifié

- `TenantIdempotencyScopeMiddleware` porte le `#[AsMessageMiddleware(bus: '*')]` de Messenger, avant
  l'`IdempotencyMiddleware` de `phil/idempotency` et après le `TenantMiddleware` de `phil/tenancy-bundle`. Quand
  `idempotency.messenger.buses` ne nomme aucun bus, le bundle l'enregistre en autoconfiguration et il va sur chaque
  bus ; quand l'option nomme des bus, la passe de compilation `AddTenantIdempotencyScopeMiddleware` l'étiquette pour
  ceux-là seuls, avec l'ordre de l'attribut. Le bus du middleware d'idempotence n'est plus cherché dans la
  configuration des bus, où un middleware placé par son attribut n'apparaît pas.
- Les écouteurs laissent à API Platform les requêtes qu'il traite — celles qui portent l'attribut
  `_api_resource_class` ou `_api_operation`. Sous `problem_details.paths`, `ProblemDetailsListener` n'y répond qu'à une
  `ProblemException`, pour que les erreurs d'API Platform gardent leurs propres membres, dont les violations d'un
  `422` ; `IdempotencyListener` et `DeprecationListener` les sautent, avec ou sans attribut.
  `ApiPlatformRequests::handles()` distingue les deux genres de requêtes, sans charger API Platform. La documentation
  des problèmes dit que le gabarit `phil/api-symfony` couvre `/api` avec API Platform sous ces chemins.
- La documentation des problèmes dit qu'un conflit d'écriture est lu enveloppé par la `HandlerFailedException` de
  Messenger ou déballé par un bus avec `unwrap_exceptions`.

## 0.3.2-alpha - 2026-11-25

### Ajouté

- Sous `problem_details.paths`, une `OptimisticLockException` de Doctrine, levée ou enveloppée jusqu'à huit niveaux de
  profondeur, reçoit un problème `409` du type stable `urn:phil:problem:write-conflict`
  (`ProblemDetailsListener::WRITE_CONFLICT_TYPE`), en débogage aussi, sans l'entité ni ses versions ; c'était un `500`.
  `doctrine/orm` rejoint `suggest`.
### Modifié

- Les dépendances de développement demandent la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8,
  `doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4, `symfony/http-client-contracts` 3.8).

### Corrigé

- La passe de compilation qui ajoute la portée de locataire des clés d'idempotence au middleware de chaque bus
  s'exécute avant celle de `symfony/messenger`, que Symfony 8.2 enregistre dans son propre bundle à la priorité par
  défaut, si bien que les bus gardent ce middleware.

## 0.3.1-alpha - 2026-11-18

Les appelants anonymes peuvent être acceptés par point d'accès, et les clés des messages Messenger peuvent
être limitées à leur locataire.

### Ajouté

- `Idempotent::$anonymous` : `#[Idempotent(anonymous: 'ip')]`, ou `'refuse'`, ou un cas d'`AnonymousCallers`,
  remplace `idempotency.anonymous` pour un point d'accès ; une autre chaîne est refusée. L'écouteur la remet au
  résolveur de portée dans l'attribut de requête `IdempotencyListener::ANONYMOUS_CALLERS`.
- `Infrastructure\Messenger\TenantIdempotencyScopeMiddleware` et `TenantScopedIdempotencyStamp`, et l'option
  `idempotency.messenger.tenant_scope`, fausse par défaut et refusée sans `PhilTenancyBundle` : le locataire du
  `TenantStamp` d'un message reçu dans la portée de son `IdempotencyStamp`, pour que deux locataires qui envoient la
  même clé soient tous deux traités et un rejeu une seule fois. `symfony/messenger` est suggéré.
- `idempotency.messenger.buses` et la passe de compilation `AddTenantIdempotencyScopeMiddleware` : avec
  `tenant_scope`, le bundle étiquette `TenantIdempotencyScopeMiddleware` `messenger.middleware` pour chaque bus dont le
  middleware contient l'`IdempotencyMiddleware` de `phil/idempotency`, ou pour les bus nommés, avant ce middleware et
  après le `TenantMiddleware` de `phil/tenancy-bundle` ; un bus qui le liste déjà le garde une seule fois, là où sa
  configuration le place, et un bus nommé qui n'existe pas fait échouer la construction.
- La documentation des appelants anonymes par point d'accès et de leurs compromis, et des clés des messages par
  locataire.

## 0.3.0-alpha - 2026-11-17

Les clés d'idempotence sont limitées par locataire, client d'API et utilisateur, les appelants anonymes sont
refusés, et un rejeu exécute d'abord les vérifications d'accès du contrôleur. Voir
[Passer de la 0.2](doc/fr/idempotency.md#passer-de-la-02).

### Ajouté

- `IdempotencyTenantResolver`, le locataire dans lequel agit une requête, et `ActiveTenantResolver`, sa valeur par
  défaut, sur le locataire actif de `phil/tenancy-bundle` quand il est installé.
- `IdempotencyClientResolver`, le client d'API qui a envoyé une requête, et `TokenAttributeClientResolver`, sa valeur
  par défaut, sur un attribut du jeton de sécurité.
- `AnonymousCallers` et les options `idempotency.anonymous` (`refuse` par défaut, ou `ip`) et
  `idempotency.client_attribute` (`client_id` par défaut).
- `CallerScopeResolver::ANONYMOUS` et `IdempotencyListener::PRIORITY`.
- La documentation des vérifications d'accès avant un rejeu, de la portée d'une clé dans une application à plusieurs
  locataires, du modèle de menace, et de la mise à niveau depuis 0.2.

### Modifié

- `CallerScopeResolver` limite une clé par le locataire vérifié, le client d'API et l'utilisateur, chacun quand il y en
  a un, sous la forme `caller:` suivie du SHA-256 de ces parties, au lieu de `user:…` ou `ip:…` : deux locataires ou
  deux clients qui partagent un magasin ne partagent jamais une clé, et la table ne contient aucun identifiant
  d'utilisateur. Son constructeur reçoit le stockage des jetons, les deux ports et `AnonymousCallers`.
- Un appelant qui n'est ni un utilisateur ni un client reçoit un problème `403`, à moins que
  `idempotency.anonymous: ip` le limite par son adresse ; auparavant, chaque appelant anonyme derrière une même adresse
  partageait ses clés sans un mot.
- `IdempotencyListener::onController(ControllerEvent)` est maintenant
  `onControllerArguments(ControllerArgumentsEvent)`, sur `kernel.controller_arguments` après les écouteurs des
  attributs du contrôleur. Une requête refusée par une vérification d'accès ne réserve plus sa clé.
- Le bundle exige `phil/idempotency` `^0.3@dev`.

### Sécurité

- Un rejeu ne saute plus les vérifications d'accès du contrôleur : la réponse rejouée prenait la place du contrôleur
  sans attributs, si bien que `#[IsGranted]` et ses semblables ne s'exécutaient jamais, et un appelant qui avait perdu
  une permission pendant que la clé était gardée pouvait relire le corps stocké. Les vérifications d'accès du contrôleur
  et de ses arguments s'exécutent maintenant avant chaque rejeu, et le rejeu garde les attributs du contrôleur.
- Les clés de deux locataires qui partagent un magasin sont tenues à part : le même utilisateur, la même clé, le même
  chemin et le même corps dans un autre locataire recevaient la réponse du premier locataire.
- `IdempotencySchemaListener` construit la table pour la plateforme de sa connexion : sur MySQL et MariaDB, `scope` et
  `idempotency_key` prennent `utf8mb4_bin`, là où ils avaient la collation par défaut de la connexion, qui confond la
  casse et les accents, si bien que deux portées ou deux clés qui ne différaient que par la casse nommaient une seule
  ligne.

## 0.2.0-alpha - 2026-11-14

### Corrigé

- Une requête dont le contrôleur a survécu à sa réservation d'idempotence, après quoi une autre requête a réservé la
  clé, n'écrase plus le résultat de cette requête : auparavant, sa réponse ou son échec tardif remplaçait
  l'enregistrement de l'autre requête, si bien qu'une nouvelle tentative pouvait s'exécuter une troisième fois ou
  rejouer la mauvaise réponse.

### Modifié

- Une requête qui se termine après qu'une autre requête a pris sa clé répond par un problème `409`,
  `IdempotencyListener::RESERVATION_LOST`, au lieu de garder sa réponse ; un `5xx` qui lui est propre est laissé tel
  quel.
- `IdempotencyReservation` contient la `Phil\Idempotency\IdempotencyReservation` qu'a donnée le magasin, et la
  rétention, au lieu de la portée et de la clé.
- Le bundle exige `phil/idempotency` `^0.2@dev`, dont les magasins n'écrivent un résultat que sous le jeton de sa
  réservation ; une table créée avec 0.1 a besoin de sa colonne `token`.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `ProblemDetailsListener`, `ProblemException`, `ProblemDetailsResponse`.
- `Idempotent`, `IdempotencyListener`, `IdempotencyReservation`, `IdempotencyScopeResolver`, `CallerScopeResolver`.
  `#[Idempotent(ttl: …)]` sous une seconde est refusé, et un `Idempotency-Key` illisible reçoit un `detail` fixe,
  `IdempotencyListener::KEY_FORMAT`.
- `IdempotencyListener` exécute la garde de `phil/idempotency` : une clé dont la première requête est encore en cours
  est un problème `409` avec `Retry-After`, les secondes qui restent à sa réservation ; une clé utilisée avec une autre
  requête un problème `422`, comme répond l'ébauche de l'IETF de l'en-tête `Idempotency-Key` ;
  un `5xx` ou une réponse en flux marque la clé en échec, pour que la même requête s'exécute de nouveau. Une clé est
  réservée pour `idempotency.reservation_ttl` secondes, puis gardée pour sa rétention une fois répondue, si bien qu'un
  processus qui meurt avant sa réponse ne bloque les nouvelles tentatives de sa clé que pendant la réservation.
- `IdempotencySchemaListener`, qui ajoute la table du magasin DBAL de `phil/idempotency` au schéma de sa connexion.
- `DeprecatedEndpoint`, qui construit son signal à sa construction, et la passe de compilation
  `CheckDeprecatedEndpoints`, qui construit chacun des services contrôleurs à la compilation du conteneur, si bien
  qu'un service illisible fait échouer la construction ; `DeprecationListener`, qui ajoute le `Link` de dépréciation à
  côté des propres en-têtes `Link` de la réponse.
- `DeprecationObservingHttpClient`, qui remplace par `{id}` chaque segment de chemin qui ne se lit pas comme un nom
  (une lettre, puis des lettres, des chiffres, `-` et `_`, au plus deux chiffres et 32 caractères) ; sa documentation
  dit qu'une valeur épelée comme un mot a encore besoin de `extra.endpoint`. Le chemin est lu par l'analyseur d'URL
  WHATWG de PHP, comme le lit un navigateur : barres obliques inverses, segments point, informations d'utilisateur et
  URL relatives compris.
- `CacheObservedDeprecations`, qui garde un élément de cache par point d'accès et un index de leurs noms, n'écrit un
  point d'accès que quand son avertissement quotidien est dû ou que son signal a changé, et le garde huit jours à
  partir de cette écriture : des requêtes concurrentes gardent les observations les unes des autres, et un point
  d'accès qui n'a pas été appelé depuis une semaine cesse de faire échouer `phil:api-contract:deprecations`.
  `DeprecationsCommand`.
- `VerifyCommand`, `phil:api-contract:verify` : un document OpenAPI, JSON ou YAML, vérifié à un niveau de règles de
  `phil/api-contract`, ses constats affichés échappés en texte ou en JSON, le code de sortie `1` quand l'un atteint
  `--fail-on` et `2` quand le document ne peut être lu ; `DocumentReader`, qui borne le fichier avant de le lire ; le
  service public `Phil\ApiContract\OpenApi\ContractVerifier`, construit par `ContractVerifierFactory` avec les règles
  propres à l'application, étiquetées `phil_api_contract.openapi_rule` par l'autoconfiguration.
- `PhilApiContractBundle`, alias d'extension `phil_api_contract`, clés `problem_details.paths`, `idempotency.ttl`,
  `idempotency.reservation_ttl` (300 par défaut), `idempotency.replayed_headers`, `idempotency.connection`, et
  `idempotency.cache_pool` avec `idempotency.lock_factory` pour des clés gardées dans un bassin de cache, et
  `verification.document`, `verification.level`, `verification.fail_on` et `verification.skip`. Les types du contrat
  sont `phil/api-contract`, sous `Phil\ApiContract`, et ceux de l'idempotence `phil/idempotency`, sous
  `Phil\Idempotency`, que le bundle exige. L'horloge est exigée : `DeprecationObservingHttpClient`,
  `DeprecationsCommand` et `IdempotencyListener`
  reçoivent une `ClockInterface` avant leurs arguments facultatifs, et le bundle câble le service `clock` du
  conteneur, sans se replier sur l'heure du système.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
