# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `DateReader` | Reads a text in the language of its context; French and English by default. |
| `ReadingContext` | The reference moment, the timezone, the language tag and the `Preference` of a reading. |
| `Preference` | Whether an incomplete date leans to the future or to the past. |
| `Reading` | The start, exclusive end and precision of a text read; its question, fingerprint and confirmation. |
| `Precision` | How precise a reading is: a minute, a part of the day, a day, days, a week, a month, a season, a year. |
| `ConfirmedDate` | A reading the person confirmed, stored as an array and read back strictly. |
| `Season` | The meteorological seasons, winter starting in December. |
| `Unit` | The units of an offset or a period: minute, hour, day, week, weekend, month, year. |
| `Language` | A language the reader reads: its words, and how it says a reading back. |
| `Language\French`, `Language\English` | The languages read by default. |
| `Word`, `WordKind` | What a word of a language means. |
| `Exception\NaturalDatesException` | Implemented by every exception of the package. |
| `Exception\UnreadableDate`, `Exception\Problem` | A text refused, with its reason and the word at fault. |
| `Exception\ImpreciseDate` | A period asked for as a moment. |
| `Exception\InvalidChoice` | A day or a time chosen outside the reading. |
| `Exception\StaleConfirmation` | A confirmation given for another reading. |
| `Exception\InvalidStoredDate` | A stored confirmed date that breaks a rule, with its key. |
| `Exception\UnsupportedLanguage` | A language tag no language reads. |
| `Exception\InvalidLanguage` | A language whose code or phrases break the rules. |
