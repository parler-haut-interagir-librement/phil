# Storage

## The codec

`LineCodec` encodes a line — its policy, its state and every ticket — to JSON, and decodes it back:

```php
use Phil\VirtualQueue\LineCodec;

$codec = new LineCodec();
$json = $codec->encode($line);
$line = $codec->decode($json);
```

The JSON carries its version, `"v": 1`, and times as Unix timestamps. Decoding refuses with `InvalidEncoding`:

- more than 8 MiB, or more than 8 levels of nesting;
- a member missing, unknown, out of order or of the wrong kind;
- a time before 1970 or after the year 9999;
- a policy, a ticket or a line the library would not build: a setting out of range, times that do not match a status,
  tickets not numbered from 1, a group that does not match a number, a party or requeues beyond the policy.

The exception's previous exception says which check failed. A line of 5,000 tickets is about 800 KB of JSON and
decodes in about 27 ms; a line of 300 tickets, in about 1.5 ms.

## Two requests at once

A line is one state: two requests that load it, change it and save it at the same time would lose one of the changes.
`Line::version()` grows with every change; the application saves the line only over the version it loaded, and
starts again when another request saved first:

```sql
UPDATE queue_line SET state = :state, version = :new WHERE id = :id AND version = :loaded
```

A lock on the line, from the Symfony Lock component for one, serves as well. `Line::restore()` rebuilds a line from
tickets the application keeps in rows of its own, with the same checks as the codec.

## Ticket codes

`TicketCode::generate()` gives ten characters of the Crockford base 32 alphabet — digits and capitals without `I`,
`L`, `O` and `U` —, 50 bits from the system's secure random source. `TicketCode::normalize()` reads what a visitor
typed: dashes and spaces dropped, capitals, `O` read as `0`, `I` and `L` as `1`; it returns null for anything else,
and reads at most 32 bytes. `TicketCode::format()` writes a code in two groups of five, `7KQ2M-XW9PD`, easier to read
aloud.

A code is the visitor's proof of their ticket: the application keeps it out of logs and of URLs other people see, and
limits the attempts of one address to look codes up.
