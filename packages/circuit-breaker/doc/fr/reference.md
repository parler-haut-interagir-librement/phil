<!-- phil-dev source-sha256=8e983dc376cd92c9892c04bce45dd9ce4022379d67b620569b67e0dd712eca26 -->
# Référence

| Type | Genre | Rôle |
|---|---|---|
| `Phil\CircuitBreaker\CircuitKey` | `final readonly class` | Ce que protège un disjoncteur : `of()`, `equals()`, `MAX_LENGTH` |
| `Phil\CircuitBreaker\CircuitPolicy` | `final readonly class` | Quand un circuit s'ouvre et comment il se rétablit : `of()`, `trips()` |
| `Phil\CircuitBreaker\CircuitState` | énumération | `closed`, `open`, `half_open` |
| `Phil\CircuitBreaker\CircuitSnapshot` | `final readonly class` | L'état à un instant et ses transitions pures : `closed()`, `restore()`, `at()`, `record()`, `recordSuccess()`, `recordFailure()`, `permitsCalls()` |
| `Phil\CircuitBreaker\CircuitBreaker` | `final readonly class` | Un disjoncteur : `isAvailable()`, `state()`, `record()`, `recordSuccess()`, `recordFailure()` |
| `Phil\CircuitBreaker\CallOutcome` | `final readonly class` | Comment s'est passé un appel : `succeeded()` ou `failed()`, avec sa durée en millisecondes quand elle a été mesurée |
| `Phil\CircuitBreaker\CircuitBreakers` | `final readonly class` | Les disjoncteurs d'une application par clé : `get()`, `has()`, `keys()` |
| `Phil\CircuitBreaker\CircuitOverrides` | `final readonly class` | Plusieurs forçages interrogés ensemble ; vide, il ne force rien |
| `Phil\CircuitBreaker\Event\CircuitTransition` | interface | Un changement d'un circuit : `key`, `state`, `previous`, `at` |
| `Phil\CircuitBreaker\Event\CircuitOpened` | `final readonly class` | Le circuit s'est ouvert |
| `Phil\CircuitBreaker\Event\CircuitHalfOpened` | `final readonly class` | Le circuit est passé en demi-ouverture |
| `Phil\CircuitBreaker\Event\CircuitClosed` | `final readonly class` | Le circuit s'est fermé |
| `Phil\CircuitBreaker\Contract\CircuitStateStore` | interface | L'endroit où vivent les états : `load()`, `save()` |
| `Phil\CircuitBreaker\Contract\CircuitOverride` | interface | Si un opérateur a forcé l'ouverture d'un circuit : `isForcedOpen()` |
| `Phil\CircuitBreaker\Exception\CircuitBreakerException` | interface | Chaque exception de la bibliothèque |
| `Phil\CircuitBreaker\Exception\InvalidCircuit` | `final class` | Une clé, une politique ou un registre dont la bibliothèque ne peut rien faire |
| `Phil\CircuitBreaker\Exception\UnknownCircuit` | `final class` | Un disjoncteur demandé pour une clé non déclarée |
