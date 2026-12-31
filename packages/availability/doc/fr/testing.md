<!-- phil-dev source-sha256=8dcaab5617f867f933de0b6b8f27074c68e1a34ab7b7ca055aaf21342ef0d7cc -->
# Tests

## Les tests du paquet

Les tests sont écrits et n'ont pas encore été lancés : `tests/Unit` porte sur les règles de chaque classe,
`tests/Integration` lit les heures d'une ressource par un `Bookable`.

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La bibliothèque n'a besoin ni de noyau, ni de base de données, ni de réseau.

## Tester une application

`AbsenceList` est un `AbsenceBook` gardé en mémoire. Pour les flux, figez l'horloge donnée à `FeedRefresher`, et
donnez-lui une source qui rend les événements de votre choix :

```php
use Phil\Availability\Contract\HolidaySource;
use Phil\Availability\Holidays\HolidayEvent;
use Phil\Availability\Holidays\HolidayFeed;

final readonly class FixedHolidays implements HolidaySource
{
    public function read(HolidayFeed $feed): array
    {
        return [new HolidayEvent('new-year', 'New Year', '2027-01-01')];
    }
}
```
