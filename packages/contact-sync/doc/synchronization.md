# Synchronization

## Pulling the changes

`CardDavClient::pull()` gives everything that changed in a book since a token, or every card without one:

```php
$pull = $client->pull($book, $token);

$pull->cards;     // list<RemoteCard>: the cards changed or added, read whole
$pull->removed;   // list<string>: the paths of the cards removed
$pull->token;     // SyncToken: store it, and give it to the next pull
$pull->complete;  // false when the client stopped at its page limit
```

The application applies the cards and the removals, then stores the token, in that order: if it fails in between, the
next pull from the old token gives the same changes again, and applying a card twice does no harm.

Each `RemoteCard` holds its `href`, the path of the card in the book, which names it from then on; its `etag`, the
entity tag of this version, which the application stores to write the card later; and its `vcard`, the text the server
holds, which [`VCardReader`](vcard.md) reads.

A path is in `removed` only when the server said so, by a `404` or a `410`. When the server fails for one card, with a
`503` for instance, or says nothing of a card asked for, `pull()` throws `CardDavError`: nothing is applied, the old
token stays good, and the next pull asks for that card again. A card the server always refuses stops every pull:
`changes()`, then `cards()` with fewer paths at a time, read the others.

## Large books and truncated answers

A server may send part of the changes only, and mark its answer as truncated (RFC 6578, `507` on the book itself).
`pull()` then asks again from the token of that page, until the server sends the rest or the client has read
`maxPages` pages, 20 by default:

```php
$client = new CardDavClient($httpClient, maxPages: 50);
```

When it stops at the limit, `complete` is false: the cards and removals so far are right, and pulling again from
`token` gives the rest. The changed cards are then read 50 at a time (`addressbook-multiget`). A card the server
says is gone between the two steps is counted among the removed.

A pull gathers `maxCards` changes and removals, 50 000 by default, and `maxBytes` bytes of them, 64 MiB by default. A
page that goes past either is left to the next pull: `complete` is false, and `token` is that of the page before. When
the first page alone goes past them, or when the cards read do, `pull()` throws `CardDavError`: raise the limits, or read
the book page by page with `changes()`, then its cards with `cards()`, storing each batch before the next one.

## An expired token

A server forgets old tokens. It then refuses the report with `DAV:valid-sync-token`, and `pull()` throws
`InvalidSyncToken`. The application pulls again without a token, which gives every card, and compares the paths with
those it holds: a path it holds that is not in the answer was removed while the token was forgotten.

```php
try {
    $pull = $client->pull($book, $token);
} catch (InvalidSyncToken) {
    $pull = $client->pull($book);   // every card; the paths not listed were removed
}
```

## One step at a time

`pull()` is made of two calls an application may make itself:

| Method | Gives |
|---|---|
| `changes(AddressBook, ?SyncToken)` | One `ChangePage`: the changed paths with their entity tags, the removed paths, the next token, and whether the answer was truncated. |
| `cards(AddressBook, list<string>)` | The `RemoteCard` of at most 50 paths, as the server holds them now; a path the server no longer has, or says nothing of, is left out, which does not mean it was removed: the next `changes()` says so. |

## Errors

Every method throws `CardDavError` when the server cannot be reached, refuses the request, or answers with what cannot
be read; its `operation` and `status` say which and how. A failure of one card in an answer is one of them: `operation`
is then `one card of a synchronization report` or `one card of a multiget report`, and `status` that of the card, so
that a `403` on one card is not taken for refused credentials. Its message never holds an address, a credential nor a card.
