# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Store announcements in rows of your own | Build `Announcement` values from your rows, in your order, and pass them to `Board` |
| Keep the editors' order | Use `add()` and `move()` with `before` or `after`, then store the order of `all()` |
| Show the bar | Call `select()` with a `Visitor` built from the request, and render it as [Rendering](rendering.md) shows |
| List every notice | Call `shown()` |
| Keep dismissals in a cookie, the browser's storage or the member's settings | Store `Dismissals::toString()` and read it with `fromString()` |
| Expire a cached page or board | Use `nextChange()` |
| Word the bar's label and button | Translate them in the application |
| Target by something else, such as a plan or a country | Filter the announcements before building the board, or build one board per segment |

## What is stable

- The values of `Level` and `Visitors`, fit for database columns and translation keys.
- The fingerprint: SHA-256 of the level, the message, the link's target and label, joined by NUL bytes, cut to
  sixteen hexadecimal digits. A change to it would show every closed announcement again, and takes a minor version.
- The stored text of `Dismissals`: keys `<id>.<fingerprint>` joined by `~`.
- The choice of `select()`: the most pressing level first, then the board's order.

## Exceptions

Every exception implements `Exception\AnnouncementBarExceptionInterface`:

- `Exception\InvalidAnnouncement`: an identifier, a message, a link, a period, an audience or a visitor outside its
  bounds; when `phil/url` refused a link's address, its exception is the previous one;
- `Exception\InvalidPlacement`: an identifier the board already holds or does not know, an announcement placed both
  before and after another or against itself, a board beyond its limit.
