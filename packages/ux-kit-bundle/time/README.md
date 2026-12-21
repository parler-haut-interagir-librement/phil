# Time

A date, a time or both, written whole by the server in the language of the page, inside a `time` machines read; with
`isLocal`, written again in the reader's zone.

```twig {"preview":true}
<twig:Time datetime="2026-12-20 19:30" dateStyle="long" timeStyle="short" hasZone />
```

## Installation

::: installation

The words come from ICU, through `format_datetime` of `twig/intl-extra`: install the `intl` extension of PHP, without
which only English is written. The zone and the reader's time are said by the messages `time.zone` and `time.local` of
the `phil_ux_kit` domain, which the bundle gives in English and in French.

## Usage

```twig
{# A date: Dec 20, 2026, its datetime the day. #}
<twig:Time :datetime="post.publishedAt" />

{# A date and a time, the zone named: December 20, 2026 at 2:30 PM (EST). #}
<twig:Time :datetime="event.startsAt" dateStyle="long" timeStyle="short" timezone="America/Toronto" hasZone />

{# Written again in the zone of the browser, in Paris: December 20, 2026 at 8:30 PM (your time, GMT+1). #}
<twig:Time :datetime="event.startsAt" dateStyle="long" timeStyle="short" isLocal />
```

`dateStyle` is `none`, `short`, `medium`, `long` or `full`; `timeStyle` is `none`, `short` or `medium`; `zoneStyle` is
`short` or `long`. Nothing is written for a `datetime` null or empty.

The `time` has no class of its own: the base of `phil/ux-css` gives every `time` tabular figures, so its digits keep
their width when the controller writes it again. A `class` given is written on it.

## Accessibility

A `time` element, read as its text, which says the moment whole rather than in figures left to guess. Its `datetime` is
the instant with its offset, or the day for a date alone. A `locale` other than the page's is written in `lang`. The
zone is named in words. With `isLocal`, the controller writes once, when it connects, and says it is the reader's
time; it is no live region. Without a script, the server's time stays, its zone named.

The props, states, edge cases and tests of the component are in its [`component.json`](component.json).
