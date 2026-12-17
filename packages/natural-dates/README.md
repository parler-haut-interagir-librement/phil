# phil/natural-dates

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/natural-dates/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/natural-dates)

**Read dates typed in words, in French and English, and have the person confirm the reading before it is saved.**

phil/natural-dates is a plain PHP library.

A form that asks for a date in words gets "jeudi prochain 19 h", "next Thursday 7 pm", "au printemps", "the week of
November 16" or "du 14 au 16 novembre". This library reads such a text from a reference moment and a timezone the
application gives it, never from the server's clock, and returns a reading: a start, an end, and how precise the text
was. An imprecise date stays a period: "au printemps" is March 1 to June 1, not March 1 at midnight.

The reading is said back to the person as a question, "Samedi 14 novembre, 19 h 00 ?", and is saved only once they
confirm it: the confirmation carries the fingerprint of the reading shown, and a reading that changed in the meantime
is refused. A text the library cannot read is refused with its reason and the word at fault, never guessed.

## Status

| Part | State |
|---|---|
| `DateReader`: a text read from an explicit reference moment, timezone and language | Implemented |
| French and English: days, months, numbers in words, times, parts of the day, seasons, offsets, intervals | Implemented |
| `Reading`: an imprecise date kept as a period, narrowed to a day or a time chosen by the person | Implemented |
| The question that says the reading back, and the confirmation that checks its fingerprint | Implemented |
| `ConfirmedDate`: stored as an array and read back strictly | Implemented |
| `Language`: another language added by the application | Implemented |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Usage](doc/usage.md) | Reading a text, the period kept, the question, the confirmation and storing. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and its fuzz target. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/natural-dates
```

```php
use Phil\NaturalDates\{DateReader, ReadingContext};

$timezone = new DateTimeZone('America/Toronto');
$context = new ReadingContext(new DateTimeImmutable('now', $timezone), $timezone, 'fr-CA');

$reading = new DateReader()->read('samedi prochain 19 h', $context);
$reading->question();       // "Samedi 14 novembre, 19 h 00 ?", shown to the person with the fingerprint below
$reading->fingerprint();    // sent back with their answer

$confirmed = $reading->confirm($fingerprintSentBack);
$confirmed->toArray();      // text, start, end, timezone, precision and interval, to store
```

## Requirements

PHP 8.5 or later, with the `mbstring` extension.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
