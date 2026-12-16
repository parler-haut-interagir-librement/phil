# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the account's zone | Save the `DateTimeZone` that `TimeZoneOffer::accept()` gives, by its name, on your account |
| Remember a declined offer | Keep a flag on the account or in a cookie, and pass it to `TimeZoneOffer::shouldOffer()` |
| Write shorter or longer times | Build `LocalTimeFormatter` with other `FormatStyle` cases; the controller follows them |
| Word the times | Place the parts of `FormattedTime` in your own template and translations, "for you" included |
| Style the controllers' output | Mark up the targets as you wish; the controllers only fill their text and `hidden` |
