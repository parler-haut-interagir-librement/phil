# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/mime-reader` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Security

- An attachment could be hidden from the analysis: a message written so that the program of its recipient showed a file,
  while the reader found none and said nothing. A comment beside `boundary`, a type, a disposition or a transfer
  encoding, quotes around one of them and white space before the colon of a field are now read as RFC 5322 has them, and
  a `boundary` is no longer decoded as encoded words.
- A part is now also marked `incomplete` when it can be read in several ways: a field that says how to read it, or a
  parameter, given twice with different values; a section of a parameter missing; a comment never closed; fields past
  `maxHeaders` or parameters past `maxParameters`, which were dropped without a word; a carriage return alone in the
  header lines; a multipart whose type cannot be read, without a usable boundary or whose text holds no part; a part
  opened after the closing line; an unknown transfer encoding; a `message/partial`. An application that holds or refuses
  incomplete messages needs no change; one that ignores `incomplete` should check it before it trusts `attachments()`.
- A line that repeats the boundary of its multipart without starting with it was read again to its end for each
  repetition: 200 KB of it took close to half a second, a time that grew with the square of the length. The reader now
  looks for delimiters at the starts of lines only (audit P-39).
- The header lines of a part were all split before `maxHeaders` applied, so a header of 5 MB took more than 70 MB of
  memory. Fields are read one at a time up to that limit, and `Limits` gains `maxHeaderBytes`, 1 MiB by default: past
  it, the header lines are not read, the field cut there is left out and the part is marked incomplete (audit P-76).
- `Part::fieldGroups()` split the whole body before `$groups` applied: it now reads one group at a time and stops at the
  last one asked for.

### Added

- `HeaderValue::$incomplete` and `Headers::$incomplete`, which say the same of one field and of the header lines.

### Changed

- `HeaderValue::$value` no longer holds the quotes around it nor its comments. The values of `filename` and `name` keep
  their parentheses, since mailers write `filename=report (1).pdf` without quotes.
- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.1.0-alpha - 2026-11-20

### Added

- `MimeReader`, which reads an Internet message (RFC 5322) and its MIME structure (RFC 2045, 2046) from a string or a
  stream: multiparts of every subtype split at their boundaries, `message/rfc822` and `message/global` read as the
  message they hold, the parts of `multipart/digest` read as messages by default, encoded containers decoded first.
  It never throws on a message.
- `Limits`: the octets, depth, parts, header fields and parameters read in one message; a part a limit cuts is marked
  incomplete. Every search stays inside its part.
- `Part`: header fields, media type and parameters, transfer encoding, child parts and held message; `content()`,
  `text()`, `writeTo()` and `stream()`, which decode base64 and quoted-printable on demand and in chunks and convert
  character sets to UTF-8, by mbstring or, for the sets it does not know, iconv; `disposition()`, `filename()`
  without any directory, `isAttachment()`, `textBody()`, `htmlBody()`, `attachments()`, `walk()`, `find()`,
  `fieldGroups()` for delivery status, disposition notification and feedback report fields, and
  `create()` for parts built from values.
- `Headers`: fields unfolded in their order, names compared without case, `decoded()` for encoded words (RFC 2047),
  `parameterized()` and `mailboxes()`.
- `HeaderValue`: a value and its parameters, sections and character sets (RFC 2231) joined and decoded.
- `Mailbox`: an address as written, its decoded display name and its domain.
- `MimeReaderException`, `InvalidLimits` and `InvalidStream`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- The fuzz target of the reader and the benchmarks of messages of ordinary and hostile shape.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
