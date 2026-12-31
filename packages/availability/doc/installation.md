# Installation

```sh
composer require phil/availability
```

The package needs PHP 8.5 or later with `ext-mbstring`, and installs `phil/reservation`, `phil/almanac`,
`phil/recurrence` and `psr/clock`. It has no service, no table and no configuration.

To read the holidays of a calendar published at an address, add `phil/calendar-import`, which
[`CalendarImportHolidays`](holidays.md#reading-an-icalendar-address) reads it with:

```sh
composer require phil/calendar-import
```

In a Symfony application, declare the services you inject, and name your own implementations of the ports:

```php
// config/services.php
use App\Availability\DoctrineAbsenceBook;
use App\Availability\DoctrineFeedStates;
use Phil\Availability\Contract\AbsenceBook;
use Phil\Availability\Contract\FeedStateStore;
use Phil\Availability\Contract\HolidaySource;
use Phil\Availability\Forwarder;
use Phil\Availability\Holidays\CalendarImportHolidays;
use Phil\Availability\Holidays\FeedRefresher;
use Phil\CalendarImport\Source\EventSource;
use Phil\CalendarImport\Source\IcsUrlSource;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()->defaults()->autowire();

    $services->set(DoctrineAbsenceBook::class)->alias(AbsenceBook::class, DoctrineAbsenceBook::class);
    $services->set(DoctrineFeedStates::class)->alias(FeedStateStore::class, DoctrineFeedStates::class);
    $services->set(EventSource::class, IcsUrlSource::class)->factory([IcsUrlSource::class, 'create']);
    $services->set(CalendarImportHolidays::class)->alias(HolidaySource::class, CalendarImportHolidays::class);
    $services->set(Forwarder::class);
    $services->set(FeedRefresher::class);
};
```
