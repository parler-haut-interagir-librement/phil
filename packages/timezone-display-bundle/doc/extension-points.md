# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the zone on the application's own user entity | Implement `AccountTimeZoneStoreInterface` and name the service in `phil_timezone_display.accounts` |
| Name the account otherwise than by the Symfony user's identifier | Implement `CurrentAccountInterface` and name the service in `phil_timezone_display.current_account` |
| Change the words beside a time or in the offer | Override the keys of the catalog `phil_timezone_display` |
| Change the markup | Override `@PhilTimezoneDisplay/time.html.twig` or `@PhilTimezoneDisplay/offer.html.twig`, or write the parts from `phil_displayed_time()` |
| Catch the bundle's exceptions | Catch `TimezoneDisplayBundleExceptionInterface` |

## The store of the accounts' zones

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

An account identifier is at most `AccountTimeZoneStoreInterface::MAX_ACCOUNT_LENGTH` bytes, 191: a longer one, or an
empty one, is treated as a visitor without an account, and never reaches the store.
