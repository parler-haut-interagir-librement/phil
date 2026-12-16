# Usage

## The zone the server writes in

The server does not know the browser's zone, and never guesses it from an IP address. `DisplayTimeZone` picks the
zone it writes a time in: the account's, when the visitor saved one, else the event's, else the site's.

```php
$zones = new DisplayTimeZone(new DateTimeZone('America/Toronto'));   // the site's zone
$zone = $zones->resolve($account?->timeZone(), $event?->zone());
```

The page then rewrites the time in the browser's zone, where it is known.

## The `<time>` element

`LocalTimeFormatter` writes a time with ICU for a locale, in the date and time styles it was built with — `Medium`
and `Short` by default, named as `Intl.DateTimeFormat` names them so that the browser keeps the same length.
`format()` takes a time that belongs to no venue, such as the moment of a message; `formatEvent()` takes an
`EventTime`. Both give a `DisplayedTime`:

| Property | Holds |
|---|---|
| `datetime` | The instant in UTC, ISO 8601, such as `2026-12-12T00:00:00Z`. |
| `shown` | A `FormattedTime`: the date and time, the zone's IANA name, its abbreviation at that instant (`EST`, `UTC+1`) and its city (`Toronto`, none for `UTC`). |
| `visitor` | For an in-person event, the same parts in the visitor's zone when its offset differs; otherwise null. |
| `attributes` | The attributes of the `<time>` element: `datetime` and those of the `local-time` controller. |

Escape the attributes as any other, and word the parts in your own template and translations:

```html
<time datetime="2026-12-12T00:00:00Z" data-controller="phil--timezone-display--local-time" …>
    <span data-phil--timezone-display--local-time-target="text">Dec 11, 2026, 7:00 p.m.</span>
    <abbr data-phil--timezone-display--local-time-target="abbreviation">EST</abbr>
</time>
```

The controller reads the instant from `datetime`, writes it in the browser's zone with `Intl.DateTimeFormat` and
puts the date and time in its `text` targets, the zone's short name in its `abbreviation` targets. Without
JavaScript, or when the browser reports no zone, the server's time stays.

## In-person events

An `EventTime` holds an instant, the zone of its venue or organizer, and its `Attendance`. For an event held
`InPerson`, the venue's time is the one that counts: `shown` is written in the venue's zone, and `visitor` holds the
time in the visitor's zone only when its offset differs at that instant. Two zones that share an offset that day —
Toronto and New York — show one time.

In the page, the visitor's part goes in a `visitor` target, `hidden` when the server had no visitor time to show:

```html
<time …>
    <span data-phil--timezone-display--local-time-target="text">7:00 p.m.</span> in Toronto
    <span data-phil--timezone-display--local-time-target="visitor" hidden>,
        <span data-phil--timezone-display--local-time-target="visitorText"></span>
        <abbr data-phil--timezone-display--local-time-target="visitorAbbreviation"></abbr> for you</span>
</time>
```

The controller leaves the venue's time as it is, fills the `visitorText` and `visitorAbbreviation` targets with the
browser's time, and shows the `visitor` part only when the browser's offset differs from the venue's. An `Online`
event is shown in the visitor's zone alone, as `format()` does.

## Offering the browser's zone

`TimeZoneOffer::shouldOffer()` says whether to show the offer: only to an account without a zone, which has not
declined. Render the form `hidden`, with the `browser-time-zone` controller:

```html
<form method="post" hidden data-controller="phil--timezone-display--browser-time-zone">
    Use <strong data-phil--timezone-display--browser-time-zone-target="name"></strong> as your time zone?
    <input type="hidden" name="time_zone" data-phil--timezone-display--browser-time-zone-target="field">
    <button name="answer" value="accept">Yes</button>
    <button name="answer" value="decline">No</button>
</form>
```

The controller fills in the browser's zone and shows the form; it stays hidden when the browser reports none. Nothing
is sent until the visitor answers. On "accept", `TimeZoneOffer::accept()` reads the zone sent and gives the
`DateTimeZone` to save on the account, or throws `InvalidTimeZone`; on "decline", record that the visitor declined,
and save no zone.

`ReportedTimeZone::parse()` reads a zone a browser reports: an IANA name exactly as the tz database writes it,
compatibility names such as `Asia/Calcutta` included. An offset, an abbreviation such as `PST` or another case is
refused.
