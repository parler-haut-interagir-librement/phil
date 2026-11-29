# Dismissals

`Dismissals` holds the announcements one visitor closed, one key per announcement: `<id>.<fingerprint>`, the version
they read. An announcement whose text, link or level changes gets a new fingerprint and shows again.

```php
use Phil\AnnouncementBar\Dismissals;

$dismissals = Dismissals::fromString($request->cookies->getString('announcements'));

// The visitor closes the announcement.
$dismissals = $dismissals->with($board->get('spring-sale'))->prunedTo($board->all());

$response->headers->setCookie(Cookie::create('announcements', $dismissals->toString(), '+1 year'));
```

| Method | Gives |
|---|---|
| `none()` | No dismissal |
| `fromString($stored)` | The dismissals of a stored text |
| `has($announcement)` | Whether this version of the announcement was closed |
| `with($announcement)` | The dismissals with this version closed, replacing an earlier version of it |
| `without($id)` | The dismissals without any version of the announcement |
| `prunedTo($announcements)` | Only the versions still published, which keeps the stored text short |
| `keys()` | The keys, oldest first |
| `toString()` | The text to store: the keys joined by `~` |

Dismissals are immutable: each method gives new dismissals.

## The stored text

The keys are joined by `~`: letters, digits, `-`, `.` and `~` only, safe in a cookie, a URL and the browser's storage
without encoding. Fifty keys at most are kept; when one more is added, the oldest is dropped.

The stored text comes from the browser, so `fromString()` never fails: a text longer than 4,100 bytes gives no
dismissal, a key it does not recognise is dropped, and when an identifier appears twice the later key wins. A damaged
cookie only shows announcements again.

## Where to keep them

A dismissal is a preference the visitor sets, not a measure of them. Keep it where the application keeps such
preferences:

- a first-party cookie, `HttpOnly` when the server renders the bar, `SameSite=Lax`, with a lifetime the privacy
  policy states;
- the browser's `localStorage`, when a Stimulus controller hides the bar on the client;
- the member's settings, so a dismissal follows them from one device to another.

It needs no identifier of the visitor and is never sent to a third party.
