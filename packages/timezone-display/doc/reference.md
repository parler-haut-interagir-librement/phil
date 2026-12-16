# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `DisplayTimeZone` | The zone the server writes a time in: the account's, else the event's, else the site's. |
| `LocalTimeFormatter` | Writes a time with ICU, and the attributes with which the browser rewrites it. |
| `DisplayedTime` | The instant in UTC, the time shown, the visitor's time beside it, and the `<time>` attributes. |
| `FormattedTime` | A time in one zone: its text, the zone's name, abbreviation and city. |
| `FormatStyle` | How much of a date or a time to write, named as `Intl.DateTimeFormat` names it. |
| `EventTime` | The start of an event: an instant, its venue's or organizer's zone, and its attendance. |
| `Attendance` | In person, where the venue's time counts, or online. |
| `ReportedTimeZone` | Reads the zone a browser reports, an IANA name only. |
| `TimeZoneOffer` | Whether to offer the browser's zone, and the zone to save once the visitor accepts. |
| `Exception\TimezoneDisplayException` | Every exception the library throws. |
| `Exception\InvalidTimeZone` | A zone sent that is not an IANA zone name. |

| Controller | Role |
|---|---|
| `phil--timezone-display--local-time` | Rewrites a `<time>` in the browser's zone; for an in-person event, adds the browser's time beside the venue's. |
| `phil--timezone-display--browser-time-zone` | Fills in the browser's zone in the offer's form, and shows it. |
