# Reference

## Domain

| Class | Role |
|---|---|
| `Domain\ValueObject\Rule` | One rule of a route default or a form: limiter, amount, key strategy |
| `Domain\ValueObject\Decision` | What a limiter answered, and which of two decisions leaves less |
| `Domain\HeaderStyle` | `draft`, `legacy`, `both`, `none` |
| `Domain\StoreFailure` | `auto`, `deny`, `allow`: what a limiter does when its storage fails |
| `Domain\Exception\RateLimitException` | The marker of the bundle's exceptions |
| `Domain\Exception\InvalidRateLimit` | A rule written wrong |
| `Domain\Exception\UnknownLimiter` | A limiter or a key strategy nothing declares |

## Application

| Class | Role |
|---|---|
| `Application\Contract\Limiter` | The port of a limiter |
| `Application\Contract\KeyResolver` | The port of a key strategy |
| `Application\Contract\AddressNormalizer` | The port of the address's normalization |
| `Application\Contract\BanList` | The port of the list of the banned keys |
| `Application\Contract\ClientAnonymizer` | The port of the client's address in a report of abuse |
| `Application\Contract\AbuseMemory` | The port of the reports of abuse logged lately |
| `Application\Limiters` | The limiters and their defaults, by name |
| `Application\KeyResolvers` | The key strategies, by name |
| `Application\IdentifierKey` | `normalize()`: the form of a username or an e-mail address a key is built from, as Symfony's login throttling builds its own |
| `Application\RateLimitRules` | The route default and the form option read as rules |
| `Application\RateLimitEnforcer` | Holds a request to its rules, consumes one limit for a hashed key, keeps the tightest decision for the headers |
| `Application\RateLimitHeaders` | The headers of a decision |
| `Application\Banishment` | The progressive ban: the penalty of each refusal, the ban past the penalty limit, the check of a request |
| `Application\Event\KeyBanned` | The event of a ban |
| `Application\AbuseReporter` | The common channel of abuse: the event of each report, one line of the `abuse` log channel per kind, client and route each window |
| `Application\Event\AbuseDetected` | The event of a report of abuse |
| `Application\Event\RateLimitExceeded` | The event of a refusal |
| `Application\Event\RateLimitObserved` | The event of a refusal a limiter in observation did not enforce |
| `Application\Event\RateLimitStoreFailed` | The event of a limiter whose storage failed, the request refused or let through |
| `Application\Exception\TooManyRequests` | The `429` of a refusal |
| `Application\Exception\RateLimitUnavailable` | The `503` of a request a limiter whose storage failed refuses |

## Infrastructure

| Class | Role |
|---|---|
| `Infrastructure\Http\RateLimitListener` | `kernel.controller`: the route default; `kernel.response`: the headers |
| `Infrastructure\Http\BanListener` | `kernel.request`, between the router and the firewall: the refusal of a banned key |
| `Infrastructure\Ban\CacheBanList` | The bans in a PSR-6 pool, each expiring with its ban |
| `Infrastructure\Abuse\CacheAbuseMemory` | The reports of abuse logged lately in a PSR-6 pool, each expiring with its window |
| `Infrastructure\Http\TooManyRequestsResponder` | `kernel.exception`: the problem in JSON or the page, for the bundle's refusals and those of Symfony's attribute |
| `Infrastructure\Key\ClientIpKey`, `UserKey`, `UserOrIpKey`, `IpRouteKey`, `TokenKey` | The five key strategies |
| `Infrastructure\IpAnonymizer\NetworkAddress` | The client's network with phil/ip-anonymizer |
| `Infrastructure\IpAnonymizer\TruncatedClient` | The client's network in a report of abuse, with phil/ip-anonymizer |
| `Infrastructure\RateLimiter\SymfonyLimiter` | A factory of symfony/rate-limiter as a limiter |
| `Infrastructure\RateLimiter\AttributeLimiterFactory` | A limiter of the bundle as Symfony's `#[RateLimit]` names it, tagged `rate_limiter` |
| `Infrastructure\RateLimiter\AttributeLimiter` | The limiter of one key it creates: it consumes, and neither reserves nor resets |
| `Infrastructure\RateLimiter\AttributeLimits` | The key of Symfony's attribute turned into a key of the bundle, and the consumption through the enforcer |
| `Infrastructure\Form\RateLimitTypeExtension` | The submissions of forms |
| `Infrastructure\DependencyInjection\RateLimitServices` | The services of the configuration |
| `Infrastructure\DependencyInjection\LimitersPass` | The tagged limiters and strategies, their factories for Symfony's attribute, and the build's checks |
| `Infrastructure\Http\RateLimitCacheWarmer` | Stops the build on a route default or a `#[RateLimit]` that names what nothing declares |
| `PhilRateLimitBundle` | The bundle and its configuration; it adds the `RateLimitGuard` of `phil/rate-limit`, which refuses a store local to each server in `prod` unless `single_server` is set |

## Files

| File | Role |
|---|---|
| `templates/too_many_requests.html.twig` | The refusal page |
| `translations/phil_rate_limit.en.php`, `phil_rate_limit.fr.php` | The words of the page and of the form error |
