# Testing

## The package's tests

The tests are written and have not been run yet: `tests/Unit` holds the rules of each class, `tests/Integration` reads
the hours of a resource through a `Bookable`.

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The library needs no kernel, database or network.

## Testing an application

`AbsenceList` is an `AbsenceBook` held in memory. For the feeds, freeze the clock given to `FeedRefresher`, and give it a
source that returns the events of your choice:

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
