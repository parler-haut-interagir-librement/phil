<!-- phil-dev source-sha256=498d790be456c4f7312e5b3c8acdb632004df9dc4ea871a87fe856bb243ce354 -->
# Installation

```sh
composer require phil/availability
```

Le paquet exige PHP 8.5 ou une version plus récente, avec `ext-mbstring`, et installe `phil/reservation`,
`phil/almanac`, `phil/recurrence` et `psr/clock`. Il n'a ni service, ni table, ni configuration.

Pour lire les jours fériés d'un calendrier publié à une adresse, ajoutez `phil/calendar-import`, avec
lequel [`CalendarImportHolidays`](holidays.md#lire-une-adresse-icalendar) le lit :

```sh
composer require phil/calendar-import
```

Dans une application Symfony, déclarez les services que vous injectez, et nommez vos propres implémentations des ports :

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
