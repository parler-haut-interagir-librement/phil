<!-- phil-dev source-sha256=8c111cd324e794c16c6474118921fac82964ccd2d541df32fd5daaf2499f6408 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

## Les ports écrits par l'application ou par un autre paquet

### `Limiter`

`Phil\RateLimitBundle\Application\Contract\Limiter` : un limiteur que nomment les règles. Enregistrez-le avec
l'étiquette `phil_rate_limit.limiter` et `name`, et au besoin `key`, `amount` et `observe`, un booléen qui signale ses
refus sans les appliquer.

| Méthode | Contrat |
|---|---|
| `consume(string $key, int $amount, Request $request): Decision` | Consomme et décide ; garde son état dans son stockage, jamais dans le service ; une exception HTTP qu'il lance est la réponse à une requête qu'il ne peut pas compter, toute autre `RuntimeException` une [panne de son stockage](configuration.md#quand-le-stockage-tombe) |

```yaml
services:
    app.quota_limiter:
        class: App\RateLimit\QuotaLimiter
        tags: [{ name: phil_rate_limit.limiter, key: user, amount: 1 }]
```

Le nom compte de 1 à 64 lettres, chiffres, `_`, `.` et `-` ; deux limiteurs d'un même nom, une étiquette sans nom, une
quantité inférieure à un ou une classe qui n'implémente pas l'interface font échouer la construction.

### `KeyResolver`

`Phil\RateLimitBundle\Application\Contract\KeyResolver` : pour qui compte une requête. Les services configurés
automatiquement sont des stratégies sous leur identifiant ; une étiquette `phil_rate_limit.key_resolver` avec
`strategy` donne un nom plus court.

| Méthode | Contrat |
|---|---|
| `keyOf(Request $request): ?string` | Une clé, de 1 à 200 octets, hachée quand elle identifie une personne ; `null` laisse la requête non comptée |

### `AddressNormalizer`

`Phil\RateLimitBundle\Application\Contract\AddressNormalizer` : l'adresse que hache la clé `ip`. Remplacez le service
`phil_rate_limit.network_address`, ou décorez `phil_rate_limit.key.ip`.

| Méthode | Contrat |
|---|---|
| `normalize(string $address): string` | Le texte haché à la place de l'adresse |

### `BanList`

`Phil\RateLimitBundle\Application\Contract\BanList` — les clés bannies pour un temps. Remplacer le service
`phil_rate_limit.ban_list` pour garder les bannissements ailleurs que dans un pool de cache.

| Méthode | Contrat |
|---|---|
| `secondsLeft(string $key): int` | Les secondes qui restent au bannissement de la clé, `0` quand elle n'est pas bannie ; une `RuntimeException` quand le bannissement ne peut pas être lu |
| `ban(string $key, int $seconds): void` | Bannit la clé à partir de maintenant, en remplaçant un bannissement en cours ; une `RuntimeException` quand il ne peut pas être gardé |

### `ClientAnonymizer`

`Phil\RateLimitBundle\Application\Contract\ClientAnonymizer` — ce que devient l'adresse du client dans un signalement
d'abus. Remplacer le service `phil_rate_limit.abuse.client` pour garder une autre forme de l'adresse, jamais l'adresse.

| Méthode | Contrat |
|---|---|
| `anonymize(string $address): ?string` | Le réseau de l'adresse, `null` quand le texte n'est pas une adresse |

### `AbuseMemory`

`Phil\RateLimitBundle\Application\Contract\AbuseMemory` — les signalements journalisés récemment. Remplacer le service
`phil_rate_limit.abuse.memory` pour les garder ailleurs que dans un pool de cache. Tant qu'il lève une exception, chaque
signalement est journalisé.

| Méthode | Contrat |
|---|---|
| `isNew(string $fingerprint, int $seconds): bool` | Si l'empreinte est nouvelle pour la fenêtre, retenue `$seconds` quand elle l'est |

## Services

| Service | Rôle |
|---|---|
| `Phil\RateLimitBundle\Application\RateLimitEnforcer` (public) | Soumet une requête à des règles, depuis du code qui limite à sa façon |
| `phil_rate_limit.key.ip`, `.user`, `.user_or_ip`, `.ip_route` | Les stratégies de clé |
| `phil_rate_limit.limiter.<name>`, `phil_rate_limit.factory.<name>` | Chaque limiteur configuré et sa fabrique |
| `phil_rate_limit.attribute.<name>` | Chaque limiteur, étiqueté ou d'un autre paquet, comme le nomme le `#[RateLimit]` de Symfony : une fabrique étiquetée `rate_limiter` |
| `Phil\RateLimitBundle\Infrastructure\RateLimiter\AttributeLimits` | Ce par quoi ces fabriques consomment |
| `Phil\RateLimitBundle\Application\Banishment`, `phil_rate_limit.ban_list` | Le bannissement progressif et sa liste, avec `ban.enabled` |
| `Phil\RateLimitBundle\Application\AbuseReporter` | Le canal d'abus commun, auquel les autres paquets signalent, avec `abuse.enabled` |

```php
$decision = $enforcer->enforce($request, [new Rule('exports', 5)]);
```

## Événements

| Événement | Quand |
|---|---|
| `Phil\RateLimitBundle\Application\Event\RateLimitExceeded` | Un limiteur a refusé une requête ou une soumission, avant la réponse |
| `Phil\RateLimitBundle\Application\Event\KeyBanned` | Une clé a dépassé la limite de pénalité et est bannie |
| `Phil\RateLimitBundle\Application\Event\AbuseDetected` | Un paquet a signalé un abus : chaque signalement, avant la déduplication du journal |
| `Phil\RateLimitBundle\Application\Event\RateLimitObserved` | Un limiteur en observation aurait refusé une requête ou une soumission, qui continue |
| `Symfony\Component\RateLimiter\Event\RateLimitExceededEvent` | L'événement de Symfony pour un refus : réparti par le bundle après `RateLimitExceeded` sur ses limiteurs, avec la clé hachée, et par l'écouteur de Symfony sur les limiteurs de la configuration du framework, avec la clé telle que Symfony l'a calculée |

## Gabarits et traductions

| Élément | Redéfinition |
|---|---|
| `@PhilRateLimit/too_many_requests.html.twig` | `templates/bundles/PhilRateLimitBundle/`, ou `error_template` |
| Le domaine `phil_rate_limit` | `translations/phil_rate_limit.<locale>.yaml` |
