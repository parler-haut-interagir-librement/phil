# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `RecordingPublisher` | The publisher of `phil/migration` that keeps the notes of its recorded transports and passes the other transports on. |
| `WhatsNew` | The panel's service: `latest()`, `unread()`, `markAllRead()`. |
| `NoteLine` | A note as written: its text, category and audience; `parse()`, `toLine()`. |
| `ReleaseNote` | A note kept: its identifier, line, locale and moment. |
| `Category` | New, improved or fixed. |
| `Audience` | Members or administrators; `reads()`. |
| `Changelog` | A section in the manner of Keep a Changelog from the notes; `section()`. |
| `Feed\ReleaseNotesFeed` | The notes of a locale for members, as a `FeedSource` of `phil/feed-bundle`. |
| `Contract\ReleaseNotesStore`, `InMemoryReleaseNotesStore` | Where the notes are kept. |
| `Contract\ReadMarkers`, `InMemoryReadMarkers` | When each member last read the notes. |
| `Exception\ReleaseNotesExceptionInterface` | Every exception of the package. |
| `Exception\InvalidReleaseNote` | A note, a locale, a member, a transport or a page size refused. |
