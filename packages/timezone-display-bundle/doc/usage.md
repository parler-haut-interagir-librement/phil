# Usage

## The zone the server writes in

`VisitorTimeZone` picks the zone of the visitor being answered: their account's when they chose one, else the event's
when the time is an event's, else the site's. It reads the account once per request, however many times a page shows a
time, and forgets it between the requests of a worker.

```twig
{{ phil_time_zone() }}                      {# America/Toronto: the account's, else the site's #}
{{ phil_time_zone('Europe/Paris') }}        {# the account's, else the event's #}
```

A zone is a `DateTimeZone` or an IANA name; a name that is not one throws `InvalidTimeArgument`, a mistake of the
template.

## A time

`phil_local_time(instant)` writes a time that belongs to no venue, such as the moment of a message, in the visitor's
zone and the request's locale:

```twig
{{ phil_local_time(message.postedAt) }}
```

```html
<time datetime="2026-12-11T22:30:00Z" data-controller="phil--timezone-display--local-time" …>
    <span data-phil--timezone-display--local-time-target="text">Dec 11, 2026, 5:30 PM</span>
    <abbr data-phil--timezone-display--local-time-target="abbreviation">EST</abbr></time>
```

The `local-time` controller rewrites the date, the time and the zone's short name in the browser's zone.

## An event

`phil_event_time(instant, zone, attendance)` writes the time of an event, held `in-person` by default:

```twig
{{ phil_event_time(game.startsAt, game.venueZone) }}
{{ phil_event_time(stream.startsAt, stream.zone, 'online') }}
```

In person, the venue's time is the one that counts: it is written in the venue's zone, with its city, then the
visitor's time, "7:00 PM EST in Toronto, 1:00 AM GMT+1 for you". The visitor's part is hidden when the server knows no
other zone or when the offsets agree at that instant; the controller fills it in and shows it when the browser's offset
differs. Online, the time is written in the visitor's zone alone, as `phil_local_time()` writes it.

The words "in Toronto" and "for you" come from the catalog `phil_timezone_display`, in English and French; override
`time.at_venue` and `time.for_visitor` in the application's translations to change them.

## A template of the application's own

`phil_displayed_time(instant, zone = null, attendance = 'online')` gives the library's `DisplayedTime` — the instant in
UTC, the time shown, the visitor's, and the attributes of the `<time>` element — for a template that words the parts
itself. Escape the attributes as any other:

```twig
{% set time = phil_displayed_time(game.startsAt, game.venueZone, 'in-person') %}
<time{% for name, value in time.attributes %} {{ name }}="{{ value }}"{% endfor %}>…</time>
```

## The offer of the browser's zone

`phil_time_zone_offer()` writes the offer for an account signed in that has no zone and has not declined, and nothing
otherwise:

```twig
{{ phil_time_zone_offer() }}
```

The form is `hidden`: the `browser-time-zone` controller fills in the browser's zone and shows it, and it stays hidden
when the browser reports none or runs no JavaScript. Nothing is sent until the visitor answers.

Its answer posts to the route `phil_timezone_display_offer` with a CSRF token:

| Answer | What happens |
|---|---|
| `accept` | The zone the browser filled in is saved on the account, unless the account chose one since the page was shown. A name that is not an IANA zone gives 422 and saves nothing. |
| `decline` | The refusal is remembered, so that the account is not asked again; a zone already saved stays. |
| anything else | 422. |

A form without its token gives 403. The visitor is then sent back, by a 303, to the page they answered from, when it is
a path of the site; to `/` otherwise, so that the form cannot send anyone elsewhere. A visitor who is not signed in is
sent back with nothing saved.
