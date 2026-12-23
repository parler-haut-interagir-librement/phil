# RelativeTime

A moment written whole by the server, in the language of the page, then by a script as the time from now, which it keeps right.

```twig {"preview":true}
<twig:RelativeTime datetime="2026-11-09 12:00" />
```

## Installation

::: installation

## Usage

```twig
<twig:RelativeTime datetime="2026-11-09 12:00" />
```

## Examples

### The date the server writes

`dateStyle` and `timeStyle` are those of ICU, as in `Time`; there is no format written by hand.

```twig {"preview":true}
<twig:RelativeTime datetime="2026-11-09 12:00" dateStyle="full" timeStyle="none" />
```

## Accessibility

A `time` element with its machine-readable date. The date written by the server follows the time from now, read by screen readers, and never in a `title`, which neither a keyboard nor a touch screen reaches. It is no live region: the text changes without interrupting anyone. Without a script, or past `limit`, the date stands alone.
