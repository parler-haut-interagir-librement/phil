<!-- phil-dev source-sha256=4e4fee25fed106163019c28f6127fc9ea8dc3175e02ca2d82d166401f85d5fe9 -->
# Configuration

```yaml
phil_rate_limit:
    secret: '%kernel.secret%'          # the key of the hashed keys
    headers: draft                     # draft, legacy, both or none
    error_template: '@PhilRateLimit/too_many_requests.html.twig'
    cache_pool: cache.app              # where the limiters keep their state
    lock_factory: auto                 # lock.factory when it is defined, a service id, or null for none
    single_server: false               # accepts a store local to the server in prod
    network:                           # needs phil/ip-anonymizer
        enabled: false
        ipv4_prefix: 24
        ipv6_prefix: 48
    limiters:
        api:
            policy: sliding_window     # fixed_window, sliding_window, token_bucket, compound or no_limit
            limit: 100
            interval: '1 minute'
            key: ip                    # ip, user, user_or_ip, ip_route, token, or a KeyResolver service id
            amount: 1
            on_store_failure: auto     # auto, deny or allow: when the storage fails
        reset: { policy: fixed_window, limit: 5, interval: '15 minutes', key: ip_route, lock_factory: lock.factory }
        monthly: { policy: fixed_window, limit: 10000, interval: '1 month', anchor_at: '2026-01-01', key: user }
        contact: { policy: token_bucket, limit: 3, rate: { interval: '10 minutes', amount: 1 } }
        strict: { policy: compound, limiters: [api, reset] }
        shared: { service: limiter.anonymous_api }
        sessions: { policy: sliding_window, limit: 30, interval: '1 minute', storage: app.rate_limit_storage }
        search: { policy: sliding_window, limit: 30, interval: '1 minute', observe: true }
        penalty: { policy: fixed_window, limit: 10, interval: '1 hour' }
    forms:
        contact: contact
        signup: [{ limiter: api, key: ip_route }, contact]
    ban:                               # needs psr/cache
        enabled: false
        penalty: penalty               # the limiter that counts the refusals of a key
        duration: '1 hour'
        cache_pool: null               # the bundle's cache_pool when null
    abuse:
        enabled: true
        window: '1 minute'             # one log line per kind, client and route each window
        cache_pool: null               # the bundle's cache_pool when null; needs psr/cache
        ipv4_prefix: 24                # the network kept of the client; needs phil/ip-anonymizer
        ipv6_prefix: 48
```

## Options

| Option | Valeur par défaut | Sens |
|---|---|---|
| `secret` | `%kernel.secret%` | Le secret dont dérivent les clés du HMAC-SHA-256 des clés `ip`, `user`, `ip_route` et `token`, une par stratégie, par HKDF-SHA256 sous `phil_rate_limit.client_ip_key`, `phil_rate_limit.user_key`, `phil_rate_limit.ip_route_key` et `phil_rate_limit.token_key`. |
| `headers` | `draft` | `draft` écrit `RateLimit-Policy` et `RateLimit` ; `legacy` écrit `RateLimit-Limit`, `RateLimit-Remaining` et `RateLimit-Reset` ; `both` ; `none` garde `Retry-After` seul. |
| `error_template` | `@PhilRateLimit/too_many_requests.html.twig` | La page d'un refus donné en HTML. |
| `cache_pool` | `cache.app` | Le pool de cache de chaque limiteur qui ne nomme ni pool ni stockage. |
| `lock_factory` | `auto` | La fabrique de verrous de chaque limiteur qui n'en nomme aucune : `auto` prend `lock.factory` quand il est défini, comme FrameworkBundle ; `null` réserve sans verrou. |
| `single_server` | `false` | Accepte un pool ou un stockage propre au serveur dans l'environnement `prod`. |
| `network.enabled` | `false` | Les clés `ip` du réseau du client plutôt que de son hôte. |
| `network.ipv4_prefix`, `network.ipv6_prefix` | `24`, `48` | Les préfixes gardés. |
| `limiters` | `{}` | Les limiteurs, par nom : de 1 à 64 lettres, chiffres, `_`, `.` et `-`. |
| `forms` | `{}` | Les règles des formulaires par nom de formulaire. |
| `ban.enabled` | `false` | Le bannissement progressif. |
| `ban.penalty` | `null` | Le limiteur qui compte les refus d'une clé ; requis avec le bannissement. |
| `ban.duration` | `1 hour` | La durée d'un bannissement : un temps relatif que PHP lit, d'une seconde ou plus. |
| `ban.cache_pool` | `null` | Le pool de cache des bannissements ; le `cache_pool` du bundle quand null. |
| `abuse.enabled` | `true` | Le canal d'abus commun : voir [Abus](abuse.md). |
| `abuse.window` | `1 minute` | Le temps pendant lequel un signalement déjà journalisé reste hors du journal : un temps relatif que PHP lit, d'une seconde ou plus. |
| `abuse.cache_pool` | `null` | Le pool de cache des signalements journalisés récemment ; le `cache_pool` du bundle quand null, et aucun quand ce pool n'est pas défini. |
| `abuse.ipv4_prefix`, `abuse.ipv6_prefix` | `24`, `48` | Les bits de l'adresse du client gardés dans un signalement. |

## Formulaires de connexion

Un formulaire de connexion est limité par le `login_throttling` de Symfony, pas par ce bundle : il compte chaque
tentative avant la vérification du mot de passe, si bien qu'un mauvais mot de passe et un bon pèsent autant, et il
regroupe les adresses IPv6 par /64, si bien qu'un hôte ne peut pas répartir ses tentatives sur son propre réseau.

```yaml
# config/packages/security.yaml
security:
    firewalls:
        main:
            login_throttling:
                max_attempts: 5
                interval: '15 minutes'
```

Le bundle limite tout le reste : les API, les autres formulaires (réinitialisation du mot de passe, contact,
inscription), et les contrôleurs et les routes déclarés avec le `#[RateLimit]` de Symfony ou `_rate_limit`.

## Un limiteur

| Option | Sens |
|---|---|
| `policy` | `fixed_window`, `sliding_window`, `token_bucket`, `compound` ou `no_limit` ; exactement un de `policy` et `service`. |
| `service` | L'identifiant d'un service `RateLimiterFactoryInterface`, comme un limiteur de la configuration `rate_limiter`. |
| `limit` | Les coups qu'une fenêtre permet, ou la taille d'un seau ; requis sauf pour `no_limit`, `compound` et `service`. |
| `interval` | La durée d'une fenêtre, telle que la lit `symfony/rate-limiter` : `'1 minute'`, `'15 minutes'`, `'1 month'`. |
| `rate.interval`, `rate.amount` | Le remplissage d'un seau à jetons : `amount` jetons à chaque `interval`. |
| `anchor_at` | Une fenêtre fixe alignée sur le calendrier à partir de ce moment. |
| `limiters` | Les limiteurs que compte un composé, chacun une politique ou un service déclaré à côté, jamais un composé. |
| `key` | La stratégie de clé d'une règle qui n'en nomme aucune, `ip` par défaut. |
| `amount` | Ce que consomme une règle qui n'en nomme aucun, `1` par défaut, jamais plus que `limit`. |
| `cache_pool`, `storage`, `lock_factory` | Le pool, le service de stockage ou la fabrique de verrous propres à ce limiteur. |
| `observe` | `true` compte et signale sans refuser : voir [Observer une limite](#observer-une-limite). `false` par défaut. |
| `on_store_failure` | Ce que fait le limiteur quand son stockage tombe : `auto`, `deny` ou `allow` ; voir [Quand le stockage tombe](#quand-le-stockage-tombe). `auto` par défaut. |

Chaque limiteur est construit une fois à la construction du conteneur : une limite absente, un intervalle que
`symfony/rate-limiter` ne sait pas lire, une ancre sur une autre politique, un composé de rien ou d'un limiteur inconnu
fait échouer la construction avec le chemin de l'option.

## Observer une limite

Un limiteur en observation compte chaque requête comme les autres, dans le même stockage, mais n'en refuse aucune.
Quand il aurait refusé, la requête continue, et le bundle :

- répartit `Application\Event\RateLimitObserved`, avec le limiteur, la clé hachée, la décision, la route et le
  formulaire, comme les porte `RateLimitExceeded` ;
- journalise un avertissement, `The rate limit "{limiter}" in observation would have refused a request.`, sur le canal
  `rate_limit` de Monolog, avec le limiteur, la route, le formulaire, la limite et les secondes d'attente, jamais la clé.

Sa décision est laissée hors des en-têtes de la réponse, puisque la requête n'a pas été limitée. On observe d'abord une
limite pour la mesurer sur du vrai trafic, puis on l'applique en retirant `observe` :

```yaml
phil_rate_limit:
    limiters:
        search: { policy: sliding_window, limit: 30, interval: '1 minute', observe: true }
```

Un limiteur d'un autre paquet ou de l'application observe avec `observe: true` dans son étiquette. À côté d'un limiteur
appliqué, un limiteur observé n'arrête jamais la requête ; celui qui est appliqué la refuse toujours.

## Bannir une clé trop souvent refusée

Un 429 ralentit un client ; il n'arrête pas celui qui insiste. Avec le bannissement, chaque refus d'un limiteur du
bundle — sur une route, le `#[RateLimit]` d'un contrôleur ou un formulaire — consomme sur le limiteur de pénalité pour
la clé de la requête. Quand le limiteur de pénalité refuse, la clé est bannie pour `duration` : chaque requête de la clé
reçoit un 429 sur `kernel.request`, après le routeur et avant le pare-feu, avec les secondes restantes en `Retry-After`
et sans en-têtes `RateLimit`. Une requête bannie n'authentifie rien, n'atteint aucun contrôleur et ne compte sur aucun
limiteur.

```yaml
phil_rate_limit:
    limiters:
        penalty: { policy: fixed_window, limit: 10, interval: '1 hour' }
    ban: { enabled: true, penalty: penalty, duration: '1 hour' }
```

Dix refus en une heure, puis une heure sans réponse. Le limiteur de pénalité est un limiteur comme un autre, avec sa
politique, son stockage et son verrou. Sa stratégie de clé est la clé bannie : `ip` par défaut, `ip_route` pour bannir
un client d'une seule route, ou un service `KeyResolver` qui n'a pas besoin de l'utilisateur. La construction refuse
`user` et `user_or_ip` : le pare-feu n'a pas encore trouvé l'utilisateur quand un bannissement est vérifié. Un
bannissement distribue `Application\Event\KeyBanned`, avec le limiteur de pénalité, la clé hachée, les secondes et la
route, et journalise un avertissement sur le canal `rate_limit`, jamais avec la clé. Le bannissement et chaque requête
qu'il refuse vont aussi au [canal d'abus commun](abuse.md).

Un limiteur de pénalité avec `observe: true` ne bannit rien : il journalise le bannissement qu'il aurait fait, pour
mesurer la limite d'abord. Les bannissements vivent dans `ban.cache_pool`, tenu à un stockage partagé par les serveurs
comme les limiteurs. Les refus des limiteurs propres au framework, hors du bundle, ne sont pas des pénalités.

Quand le stockage du limiteur de pénalité ou des bannissements tombe, le refus en cours garde son 429 et n'est pas
compté. Un bannissement qui ne peut pas être lu refuse la requête par un 503 ou la laisse passer, selon le
`on_store_failure` du limiteur de pénalité : voir [Quand le stockage tombe](#quand-le-stockage-tombe).

## Un stockage partagé par les serveurs

Dans l'environnement `prod`, la construction échoue sur un limiteur qui compte dans un stockage que chaque serveur garde
pour lui-même : son pool se termine sur l'adaptateur de système de fichiers, APCu, tableau ou système de
`symfony/cache`, ou son stockage est `InMemoryStorage` ou un `CacheStorage` qui reçoit un tel pool. Un client pourrait
sinon dépenser toute la limite sur chaque serveur. La vérification est la garde de `phil/rate-limit`, que le bundle
requiert. `cache.app` est sur le système de fichiers par défaut : donnez-lui un adaptateur partagé, ou nommez un pool
qui en a un.

```yaml
phil_rate_limit:
    single_server: true
```

`single_server: true` dit que l'application s'exécute sur un seul serveur, et désactive la vérification. Un limiteur de
la politique `no_limit` ne compte rien et n'est pas vérifié. Une fabrique nommée par `service` appartient à
l'application.

## Quand le stockage tombe

Un limiteur compte dans un stockage — Redis, une base de données, un pool de cache — et prend un verrou. Quand le
stockage ou le verrou tombe et lève une `RuntimeException` (une `RedisException`, une `PDOException`, la
`StoreUnavailable` d'un pool de cache, la `LockAcquiringException` d'un stockage de verrous injoignable), le limiteur ne
peut pas compter, et `on_store_failure` dit ce qu'il fait :

| Valeur | Une lecture (`GET`, `HEAD`, `OPTIONS`) | La soumission d'un formulaire, une requête d'une autre méthode |
|---|---|---|
| `auto` (défaut) | Passe, sans être comptée | Refusée |
| `deny` | Refusée | Refusée |
| `allow` | Passe, sans être comptée | Passe, sans être comptée |

`auto` refuse ce que laisser passer sans compter ouvrirait — un paiement, une inscription, un message, une connexion
par formulaire — et laisse passer les lectures, pour que le site ne tombe pas avec son stockage. Un limiteur qui garde
une lecture coûteuse, comme une recherche ou un export, gagne à être `deny` ; un limiteur qui garde une écriture que
personne n'abuse, `allow` :

```yaml
phil_rate_limit:
    limiters:
        payments: { policy: fixed_window, limit: 5, interval: '1 minute' }                       # auto: refused
        export: { policy: fixed_window, limit: 3, interval: '1 hour', on_store_failure: deny }
        catalog: { policy: sliding_window, limit: 300, interval: '1 minute', on_store_failure: allow }
```

Un refus répond `503 Service Unavailable` avec `Retry-After: 60` et sans en-tête de limite, jamais 429 : le client n'a
rien fait de mal. Un formulaire montre une erreur qui le dit. Une requête qui passe ne compte sur aucun limiteur et
n'ajoute aucun en-tête, et un limiteur en observation laisse passer toutes les requêtes. Dans les deux cas, le bundle
distribue `Application\Event\RateLimitStoreFailed`, avec le limiteur, s'il a refusé, la route et le formulaire, et
journalise une erreur sur le canal `rate_limit` avec la panne en `exception` — jamais la clé. Alertez dessus : une
limite qui ne peut pas compter ne protège rien.

Une exception HTTP que lance un limiteur à vous n'est pas une panne de son stockage, mais sa réponse à une requête qu'il
ne peut pas compter — un en-tête mal formé, un corps trop gros : elle arrive au client avec son propre statut, quoi que
dise `on_store_failure`, sauf si le limiteur est en observation.

Un pool de `symfony/cache` ne lève rien quand son serveur est en panne : il journalise l'erreur sur le canal `cache` et
répond comme si la clé était neuve. Le bundle y compte par le `StrictCacheStorage` de `phil/rate-limit`, qui lève une
exception quand le pool n'a pas enregistré le décompte, pour que le réglage s'applique. Un `storage` à vous lève la
sienne ; le `CacheStorage` de Symfony, nommé là, laisserait passer toutes les requêtes. Une panne reste invisible : un
pool qui ne peut pas lire un décompte, puis enregistre le nouveau, le fait repartir de zéro.
