# Reference

## The bundle

| Class | Role |
|---|---|
| `PhilTimezoneDisplayBundle` | The bundle, its configuration `phil_timezone_display` and its compiler pass. |

## Application

| Class | Role |
|---|---|
| `Application\VisitorTimeZone` | The zone of the visitor being answered, the offer and its answer for their account; reset between requests. |
| `Application\Contract\AccountTimeZoneStoreInterface` | The zone each account chose, and whether it declined the offer. |
| `Application\Contract\CurrentAccountInterface` | The account of the request being answered. |
| `Application\Exception\TimezoneDisplayBundleExceptionInterface` | Every exception the bundle throws. |
| `Application\Exception\InvalidTimeArgument` | A zone or an attendance a template names that the bundle does not know. |

## Infrastructure

| Class | Role |
|---|---|
| `Infrastructure\Twig\LocalTimeExtension` | `phil_local_time()`, `phil_event_time()`, `phil_displayed_time()` and `phil_time_zone()`. |
| `Infrastructure\Twig\TimeZoneOfferExtension` | `phil_time_zone_offer()`. |
| `Infrastructure\Http\OfferController` | The answer to the offer, at the route `phil_timezone_display_offer`. |
| `Infrastructure\Http\OfferGuard` | The CSRF token of the offer, and the page of the site a visitor goes back to. |
| `Infrastructure\Doctrine\DbalAccountTimeZoneStore` | The accounts' zones in the table `phil_timezone_display_accounts`. |
| `Infrastructure\Doctrine\TimezoneDisplayTables` | The table: `account` (primary key), `time_zone`, `declined`. |
| `Infrastructure\Doctrine\TimezoneDisplaySchemaListener` | Adds the table to the schema the ORM generates. |
| `Infrastructure\Memory\InMemoryAccountTimeZoneStore` | The accounts' zones in memory, for tests. |
| `Infrastructure\Security\TokenCurrentAccount` | The Symfony user's identifier as the account. |
| `Infrastructure\Privacy\TimezoneDisplayPrivacy` | The export and the erasure of phil/privacy-bundle, module `timezone_display`. |
| `Infrastructure\DependencyInjection\TimezoneDisplayServices` | The services, each integration wired only when what it needs is there. |
| `Infrastructure\DependencyInjection\RequirementsPass` | Refuses the offer without the CSRF protection. |

## Templates and catalogs

| File | Role |
|---|---|
| `templates/time.html.twig` | The `<time>` element of a time or an event. |
| `templates/offer.html.twig` | The offer's form. |
| `translations/phil_timezone_display.{en,fr}.php` | `time.at_venue`, `time.for_visitor` and the offer's words. |
