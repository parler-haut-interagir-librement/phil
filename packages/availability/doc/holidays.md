# Holidays

A `Holiday` has a key, a name, a first day and a number of days. A `HolidayCalendar` holds those of one source or
several, 5000 at most, and is given to `ResourceAvailability`.

## From an almanac

`phil/almanac` computes the dates, with no network:

```php
use Phil\Almanac\Almanac;
use Phil\Almanac\Definition;
use Phil\Almanac\Rule\RuleParser;
use Phil\Availability\Holidays\AlmanacHolidays;
use Phil\Availability\Holidays\HolidayCalendar;

$zone = new DateTimeZone('America/Toronto');
$almanac = new Almanac([
    new Definition('canada-day', 'Canada Day', RuleParser::parse('07-01'), tags: ['closed']),
    new Definition('good-friday', 'Good Friday', RuleParser::parse('easter - 2 days'), tags: ['closed']),
], $zone);

$calendar = new HolidayCalendar(AlmanacHolidays::between($almanac, '2027-01-01', '2028-12-31', $zone, ['closed']));
```

## Holidays worked

Name in `worked` the holidays the resource works on, by key or by name:

```php
$calendar = new HolidayCalendar($holidays, worked: ['good-friday', 'Remembrance Day']);
```

A feed often gives a holiday another key each year: its name holds from one year to the next.

## From a feed

`FeedRefresher` reads feeds again and saves a `FeedState` for each, through the `FeedStateStore` port:

```php
use Phil\Availability\Holidays\DailyRefresh;
use Phil\Availability\Holidays\FeedRefresher;
use Phil\Availability\Holidays\HolidayCalendar;
use Phil\Availability\Holidays\HolidayFeed;

$refresher = new FeedRefresher($source, $states, $clock, new DailyRefresh(4, 30, new DateTimeZone('America/Toronto')));
$refresher->refreshDue([new HolidayFeed('holidays-ca', $address)]);

$calendar = new HolidayCalendar($states->load('holidays-ca')?->holidays ?? []);
```

Run `refreshDue()` often, every fifteen minutes for example: `DailyRefresh` lets a feed be read once a day, after its
time. A feed that failed is read again after `retryMinutes`, 60 by default.

- **A failure keeps the last holidays read.** `isFailing()`, `failure`, `failures` and `succeededAt` tell what to show an
  administrator.
- **A feed without a holiday is a failure.** A calendar emptied by mistake does not open every holiday. To stop using a
  feed, stop reading its state.
- Each read keeps the holidays from 31 days before today to 731 days after. Raise `ahead` if bookings are taken further
  ahead.

`toArray()` gives a state as plain values to keep as JSON, and `fromArray()` reads it back, checked.

The address of a private calendar carries its secret. Keep it as you keep a password: neither the state nor a message
of the library holds it.

## Reading an iCalendar address

`CalendarImportHolidays` reads a feed with `phil/calendar-import`, which you install next to the library. It refuses
private networks, bounds the time and the bytes of a read, and checks the text:

```php
use Phil\Availability\Holidays\CalendarImportHolidays;
use Phil\CalendarImport\Source\IcsUrlSource;

$source = new CalendarImportHolidays(IcsUrlSource::create(), new DateTimeZone('America/Toronto'));
```

- **Only whole-day events are holidays.** Those at an hour, without a name or longer than a year are left out.
- **The timezone is that of a calendar that names none.** It matters for the feeds, Outlook's among them, that write the
  end of a repeated holiday as a time in UTC in place of a day.
- **A failure says its kind, never the address.** `FeedState::$failure` then holds a value of `FeedProblem`:

```php
use Phil\Availability\Holidays\FeedProblem;

$message = null === $state->failure ? null : match (FeedProblem::of($state->failure)) {
    FeedProblem::Address => 'The address is not one that can be read.',
    FeedProblem::Unreachable => 'The calendar did not answer.',
    FeedProblem::Status => 'The calendar answered with an error.',
    FeedProblem::Refused => 'The address leads to a private network, or redirects.',
    FeedProblem::TooLarge => 'The calendar is too large.',
    FeedProblem::Invalid => 'The answer is not a calendar.',
    FeedProblem::Other => 'The calendar gives no holiday for the period read.',
};
```

To read another format, implement the `HolidaySource` port.

`HolidayExpander` lays the events out over the period read: rules, dates added and taken away, occurrences moved or
cancelled. The refresher calls it; a source gives events as the feed writes them.
