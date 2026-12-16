<!-- phil-dev source-sha256=dcf7e8687b50a3ee13d6bbbc37c24881d879f79a6964f9f96c53f13aad5e3ade -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder le fuseau sur l'entité d'utilisateur de l'application | Implémentez `AccountTimeZoneStoreInterface` et nommez le service dans `phil_timezone_display.accounts` |
| Nommer le compte autrement que par l'identifiant de l'utilisateur Symfony | Implémentez `CurrentAccountInterface` et nommez le service dans `phil_timezone_display.current_account` |
| Changer les mots à côté d'une heure ou dans la proposition | Redéfinissez les clés du catalogue `phil_timezone_display` |
| Changer le balisage | Redéfinissez `@PhilTimezoneDisplay/time.html.twig` ou `@PhilTimezoneDisplay/offer.html.twig`, ou écrivez les parties à partir de `phil_displayed_time()` |
| Attraper les exceptions du bundle | Attrapez `TimezoneDisplayBundleExceptionInterface` |

## Le magasin des fuseaux des comptes

```php
use Phil\TimezoneDisplayBundle\Application\Contract\AccountTimeZoneStoreInterface;

final readonly class UserTimeZones implements AccountTimeZoneStoreInterface
{
    public function zoneOf(string $account): ?DateTimeZone { /* the user's zone, or null */ }
    public function hasDeclined(string $account): bool { /* whether the user declined the offer */ }
    public function save(string $account, DateTimeZone $zone): void { /* keep the zone, clear the refusal */ }
    public function decline(string $account): void { /* remember the refusal, keep the zone */ }
    public function forget(string $account): void { /* erase both */ }
}
```

Un identifiant de compte compte au plus `AccountTimeZoneStoreInterface::MAX_ACCOUNT_LENGTH` octets, 191 : un plus
long, ou un vide, est traité comme un visiteur sans compte, et n'atteint jamais le magasin.
