# Installation

```sh
composer require phil/announcement-bar
```

The package needs PHP 8.5 or later with `ext-mbstring`, and `phil/url`, which reads the absolute addresses of links
as a browser reads them.

## A first bar

The application builds a `Board` from the announcements it stores, in the editors' order, and a `Visitor` from the
request. `select()` gives the announcement to show, or null.

```php
use Phil\AnnouncementBar\Announcement;
use Phil\AnnouncementBar\Audience;
use Phil\AnnouncementBar\Board;
use Phil\AnnouncementBar\Dismissals;
use Phil\AnnouncementBar\Level;
use Phil\AnnouncementBar\Visitor;
use Phil\AnnouncementBar\Visitors;

$board = new Board([
    new Announcement(
        'spring-sale',
        'Spring sale: 20 % off every workshop until Sunday.',
        startsAt: new DateTimeImmutable('2027-04-01 00:00', $zone),
        endsAt: new DateTimeImmutable('2027-04-05 00:00', $zone),
        audience: new Audience(paths: ['/workshops']),
    ),
    new Announcement(
        'volunteer-briefing',
        'Volunteers: the briefing moves to room B.',
        Level::Warning,
        audience: new Audience(Visitors::SignedIn, roles: ['ROLE_VOLUNTEER']),
    ),
]);

$visitor = new Visitor(
    $request->getPathInfo(),
    signedIn: null !== $user,
    roles: $user?->getRoles() ?? [],
    locale: $request->getLocale(),
    dismissals: Dismissals::fromString($request->cookies->getString('announcements')),
);

$announcement = $board->select($visitor, $clock->now());
```

## Times

Every method that depends on the time takes the current instant from the application's clock: the library reads no
clock of its own, which keeps it testable and the same on every server. Instants are compared as instants, whatever
their time zones.

## Bounds

Every value is checked when it is built, and `Exception\InvalidAnnouncement` or `Exception\InvalidPlacement` names
what is refused.

| Value | Bound |
|---|---|
| Identifier | 1 to 64 lowercase ASCII letters, digits and inner hyphens |
| Message | 1 to 280 characters, on one line |
| Link label | 1 to 80 characters, on one line |
| Link path | 1 to 2,048 bytes of visible ASCII |
| Audience lists | 50 entries each |
| Role | 1 to 100 bytes of visible ASCII |
| Path of an audience or a visitor | 1 to 512 bytes of visible ASCII, from `/` |
| Roles of a visitor | 100 |
| Board | 500 announcements |
| Dismissals | 50 keys, a stored text of 4,100 bytes |
