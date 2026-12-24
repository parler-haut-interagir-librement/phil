# Hostile input

A mailbox open to the world receives messages written to break their reader. The reader holds to three rules: it never
throws on a message, it never does more work than its limits allow, and it never acts on what a message holds.

## The limits

| `Limits` | Default | What it bounds |
|---|---|---|
| `maxBytes` | 25 MiB | The octets of the message read; the rest is not read |
| `maxDepth` | 12 | The nesting of multiparts and held messages, the message itself counted |
| `maxParts` | 256 | The parts read in all, the message itself counted |
| `maxHeaders` | 500 | The header fields read in each part |
| `maxParameters` | 32 | The parameters read in one header field |
| `maxHeaderBytes` | 1 MiB | The octets of header lines read in each part |

Each is at least 1; `InvalidLimits` says so otherwise. A part cut by a limit is marked `incomplete`: the message cut at
`maxBytes`, a multipart whose parts ran past `maxParts`, a container at `maxDepth` whose parts are left unread and kept
as its body, a part whose header lines ran past `maxHeaderBytes`, `maxHeaders` or `maxParameters`. The parts read before the limit are kept. A header
field that `maxHeaderBytes` cuts is left out whole, since half a boundary would split the parts elsewhere; the body still
starts after the empty line.

## Hidden attachments

A sender can write a message that two programs read differently, so that the recipient sees a file the analysis never
saw. The reader finds what the standards let it find: comments beside a type, a boundary, a disposition or a transfer
encoding are skipped, as is white space before the colon of a field. What remains open to several readings marks the
part `incomplete`:

- `Content-Type`, `Content-Disposition` or `Content-Transfer-Encoding` given twice with different values, or a parameter
  given twice; `filename` beside `filename*` is a common courtesy and does not count;
- a section of a parameter missing, a comment never closed, a boundary percent-encoded or outside ASCII;
- a carriage return alone in the header lines, which some programs take for a line break;
- a `multipart/` or `message/` type that cannot be read, a multipart without a usable boundary, or one whose text holds
  no part;
- a part opened after the closing line of its multipart;
- a transfer encoding other than `7bit`, `8bit`, `binary`, `base64` and `quoted-printable`;
- a `message/partial`, whose file comes in pieces over several messages.

Before trusting `attachments()`, look for `incomplete` on every part, those of held messages included, and hold or refuse
the message that has it:

```php
$doubtful = array_any(iterator_to_array($message->walk(true), false), static fn (Part $part): bool => $part->incomplete);
```

## Bounded work

Every search for a boundary or an empty line stays inside its part, in windows that grow from 4 KiB to 1 MiB, so that a
boundary never closed does not send each part scanning to the end of the message. A boundary repeated inside a line
does not have that line read again. Header fields and the groups of `fieldGroups()` are read one at a time, up to the
number asked for. The parts of a message share its
octets rather than copying them, and bodies are decoded only when asked, in chunks of 64 KiB. Thousands of parts,
nesting far deeper than the limit and a megabyte of text each cost milliseconds, as the benchmarks measure.

## What is refused

- A media type that is not a type and a subtype of token characters takes the default of its place.
- A boundary longer than 200 characters or holding a control character leaves the multipart unsplit.
- A header line without a colon, or whose name is not printable, is skipped.
- A parameter section number past three digits is skipped.
- A character set unknown to both mbstring and iconv, a name holding a `/` that iconv would read as its options, or
  one that names a transfer encoding or entities rather than a character set, is
  read as UTF-8 with its invalid sequences replaced.

## What is never done

- Nothing in a message is run, included, unserialized or fetched: no HTML is rendered, no URL is followed, no
  `Content-Location` is resolved.
- A file name is never a path: directories, control characters and leading dots are removed.
- Every text the reader gives — decoded fields, display names, parameters, `text()` — is valid UTF-8.
- Addresses are not validated, and so not trusted: a `Mailbox` is what the sender wrote.
