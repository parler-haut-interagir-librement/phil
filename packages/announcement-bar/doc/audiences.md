# Audiences

An `Audience` says who sees an announcement. Every condition must hold; an empty list sets no condition, so
`new Audience()` takes everyone.

```php
use Phil\AnnouncementBar\Audience;
use Phil\AnnouncementBar\Visitors;

new Audience(
    visitors: Visitors::SignedIn,
    roles: ['ROLE_VOLUNTEER', 'ROLE_STAFF'],
    paths: ['/festival'],
    excludedPaths: ['/festival/checkout'],
    locales: ['fr'],
);
```

| Condition | Holds when |
|---|---|
| `visitors` | `Everyone`; `SignedIn` for signed-in visitors; `Guests` for the others |
| `roles` | the visitor is signed in and holds at least one of them |
| `paths` | the page is at one of the paths or under it |
| `excludedPaths` | the page is at none of the paths, nor under them |
| `locales` | the page's language tag is one of them or a variant of one |

## Paths

A path starts with `/`; its query and fragment are dropped. `/events` takes `/events` and `/events/2027`, not
`/eventsx`; a trailing slash changes nothing, and `/` takes every page. Paths are compared byte for byte, as the
application gives them: pass the path the router matched, such as Symfony's `Request::getPathInfo()`.

## Languages

Language tags are compared in lowercase with hyphens, `fr_CA` being `fr-ca`. A tag takes itself and its variants:
`fr` takes `fr-CA` and `fr-BE`, `en-GB` takes only `en-GB`. A visitor without a locale is outside an audience that
sets languages.

## What an audience is not

An audience decides what a page shows, not what a visitor may read. An announcement's text is no secret: a message
for staff only belongs behind the application's access control, not in an announcement targeted at a role.

## The visitor

`Visitor` carries what the application knows of the visitor of one page: the path, whether they are signed in, their
roles, the page's language tag and their dismissals. Roles are visible ASCII without spaces, 100 bytes each and 100 at
most.
