# Announcements

An `Announcement` is one message of the bar. It is a value: an edit builds a new announcement with the same
identifier, which `Board::replace()` puts in the old one's place.

```php
use Phil\AnnouncementBar\Announcement;
use Phil\AnnouncementBar\AnnouncementLink;
use Phil\AnnouncementBar\Level;

$announcement = new Announcement(
    id: 'new-hours',
    message: 'From May 1, the front desk opens at 10.',
    level: Level::Info,
    link: new AnnouncementLink('/hours', 'See the new hours'),
    startsAt: new DateTimeImmutable('2027-04-20 08:00', $zone),
    endsAt: new DateTimeImmutable('2027-05-08 00:00', $zone),
    dismissible: true,
);
```

## The identifier

Chosen by the application, stable while the announcement is edited: lowercase ASCII letters, digits and inner
hyphens, 64 at most, such as `spring-sale-2027` or the number of a database row. It names the announcement in the
board and in the visitor's dismissals.

## The message

One line of plain text, 280 characters at most once trimmed: a bar holds one line on a wide screen and two or three
on a phone. Control characters, line breaks and the bidirectional embeddings, overrides and isolates are refused, since
they can make a text read differently from what it says; right-to-left scripts are welcome. The text is not markup:
the application escapes it like any other text, which Twig does by default.

## The link

`AnnouncementLink` holds a target and a label of 80 characters at most.

- A target that starts with a single `/` is a path of the site, kept as given, query and fragment included; a
  backslash or a space is refused.
- Any other target must be an absolute `http` or `https` address. `phil/url` reads it as a browser does and
  normalises it: `HTTPS://Example.ORG:443/notice` becomes `https://example.org/notice`. `external` is then true, for
  an application that marks such links.
- `javascript:`, `data:`, `mailto:`, `//host` and `/\host` are refused.

## The level

`Level` says how pressing an announcement is.

| Level | For | ARIA role |
|---|---|---|
| `Info` | News or a reminder: a sale, an opening, a new feature | `region` |
| `Warning` | Something that may change what the visitor does: a delay, planned maintenance | `region` |
| `Urgent` | Something the visitor must know now: an outage, a cancellation, a safety notice | `alert` |

`precedes()` orders the levels: urgent before warning, warning before info. The board uses it to choose.

## The period

`startsAt` and `endsAt` are optional instants. The announcement is live from its start, included, to its end,
excluded; an end not after the start is refused. `isLiveAt($now)` tells whether it is live.

## Dismissible or not

A dismissible announcement disappears for a visitor who closed it. An announcement that must stay in view, such as an
outage notice, sets `dismissible: false`: it shows whatever the visitor closed before.

## The fingerprint

`fingerprint()` gives sixteen hexadecimal digits of a SHA-256 hash of what the visitor reads: the level, the message,
the link's target and label. The period, the audience and the identifier do not change it: moving the end of an
announcement does not bring it back to visitors who closed it, while rewording it does. `dismissalKey()` gives
`<id>.<fingerprint>`, the key a dismissal is kept under.
