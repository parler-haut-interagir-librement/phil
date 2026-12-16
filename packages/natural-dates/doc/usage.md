# Usage

## Reading a text

`DateReader::read()` takes the text and a `ReadingContext`: the reference moment the text is read from, the timezone
its dates fall in, the language tag of the person, and whether an incomplete date leans to the future or the past.

```php
use Phil\NaturalDates\{DateReader, Preference, ReadingContext};

$timezone = new DateTimeZone('America/Toronto');
$context = new ReadingContext(new DateTimeImmutable('2026-11-12 15:30', $timezone), $timezone, 'fr-CA');
$reader = new DateReader();

$reading = $reader->read('jeudi prochain 19 h', $context);
$reading->start;            // 2026-11-19 19:00 in Toronto
$reading->end;              // 2026-11-19 19:01: the end is exclusive
$reading->precision;        // Precision::Minute
```

The library reads no clock: give it the moment the person typed the text, in the timezone of the event or of the
account. A form about a past event — a game played, an expense — passes `Preference::Past`, so that "samedi" is last
Saturday and "le 20" the last 20th.

The language is the primary subtag of the tag given, "fr" for "fr-CA". French and English are read by default; a
`DateReader` built with other languages reads only those.

## An imprecise date stays a period

A text names what it names, and no more:

| Text | Start | End | Precision |
|---|---|---|---|
| "demain" | November 13, 00:00 | November 14, 00:00 | `Day` |
| "demain soir" | November 13, 17:00 | November 14, 00:00 | `PartOfDay` |
| "la semaine prochaine" | Monday, November 16 | Monday, November 23 | `Week` |
| "fin novembre" | November 21 | December 1 | `Days` |
| "au printemps" | March 1, 2027 | June 1, 2027 | `Season` |
| "du 14 au 16 novembre" | November 14 | November 17 | `Day`, an interval |

`isMoment()` tells a moment from a period. `moment()` refuses a period with `ImpreciseDate`: an appointment needs a
day and a time, and the person is asked for them. `withDay()` narrows a period to a day within it, and `withTime()`
narrows a day or a part of a day to a time within it; both refuse a choice outside the reading with `InvalidChoice`.

Seasons are meteorological, as in the northern hemisphere: winter is December to February, and named by both its
years. Weeks start on Monday. "Next Thursday" is the next Thursday after today.

## A text refused

A text the library cannot read is refused with `UnreadableDate`: its `problem` says why, and its `fragment` names the
word at fault when there is one.

```php
try {
    $reader->read('demain à 19 h à 20 h', $context);
} catch (UnreadableDate $unreadable) {
    $unreadable->problem;   // Problem::Contradiction
    $unreadable->fragment;  // "20 h"
}
```

The reasons are an empty text, a text longer than 200 characters or not UTF-8, an unknown word, a word in the wrong
place, a part named twice, a date or a time that does not exist, a weekday that is not the date's, a time without a
day for a period, an interval that ends before it starts, a year outside 1000 to 9999, and a text that names no date.

## The question, then the confirmation

Show the person the question, and keep the fingerprint of the reading with it, in the form:

```php
$reading->question();       // "Jeudi 19 novembre, 19 h 00 ?"
$reading->fingerprint();    // a hidden field of the form
```

When they confirm, read the text again from the same context and confirm it with the fingerprint sent back. A
reading that differs from the one shown — another reference moment, another day after midnight, a text changed — is
refused with `StaleConfirmation`, and the question is asked again.

```php
$confirmed = $reader->read($text, $context)->confirm($fingerprint);
```

The question names the year only when it is not the reference's, and an interval that crosses months names both.

## Storing a confirmed date

`ConfirmedDate::toArray()` gives the text typed, the start and the end in ISO 8601 with their offset, the timezone,
the precision and whether it is an interval. `ConfirmedDate::fromArray()` reads it back and refuses any other shape
with `InvalidStoredDate`, which names the key at fault.
