# Security

## Where requests go

An `AddressBook` is an HTTPS address with a host name, checked by `phil/url`: plain HTTP, an IP address, `localhost`,
a query or a fragment are refused. Every request goes to the book's own scheme, host and port, and the client never
follows a redirect, so the credentials are sent to the book's host only.

Every path the server answers with must stay in the book: the same origin, under the book's path once dot segments are
resolved, without a query. An answer naming another path is refused as a whole with `CardDavError`, so that a server
cannot make the client read or write outside the book. The paths the application passes are checked the same way.

## Credentials

`Credentials::basic()` takes a user name and an application password, `Credentials::bearer()` a token. The secret is a
sensitive parameter, absent from stack traces, and from `var_dump()` and `print_r()`, which show only the scheme. No
message of the package holds a credential, an address or a card.

## The XML of the answers

Answers are read with `Dom\XMLDocument`, without network access. One that declares a DTD or an entity is refused before
its text is read, whatever its encoding, so that no entity is ever expanded or fetched.

## Limits

| Limit | Value |
|---|---|
| Silence before the server is given up | 10 seconds |
| A whole request | 60 seconds |
| An answer, read chunk by chunk and given up beyond | 16 MiB (`CardDavClient::MAX_ANSWER_BYTES`) |
| Cards read by one report | 50 (`CardDavClient::BATCH`) |
| Pages of changes read by one pull | 20 by default (`maxPages`) |
| Changes and removals gathered by one pull, and cards read, those the server adds unasked included | 50 000 by default (`maxCards`) |
| Bytes gathered by one pull, of the changes, then of the cards | 64 MiB by default (`maxBytes`) |
| A vCard | 1 MiB and 5 000 lines (`VCardReader::MAX_BYTES`, `MAX_LINES`) |
| A synchronization token | 1 024 printable ASCII characters |
| A `UID` naming a new card | 200 letters, digits, dots, dashes and underscores |

The vCard reader and the reading of the answers are fuzzed: see [Testing](testing.md).
