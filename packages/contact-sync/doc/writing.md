# Writing and deleting

## Writing a card

`CardDavClient::save()` writes a card's vCard at its path:

```php
$outcome = $client->save($book, $href, $vcard, $etag);
```

With the entity tag the application stored, the card is written only if the server still holds that version
(`If-Match`). Without one, the card is written only if the path is new (`If-None-Match: *`); `AddressBook::cardHref()`
names a new card after its `UID`.

The outcome is a `Saved` or a `Conflict`:

| Outcome | Means | The application |
|---|---|---|
| `Saved` | The server keeps the card. `etag` is its new entity tag, or null when the server answered without one, or with a weak one. | Stores the new tag; when null, the next pull gives it. |
| `Conflict` | The card changed on the server since the version the application knew; nothing was written. | Shows `ours`, the vCard it sent, beside `theirs`, the server's version, or null when the server no longer has the card. |

A conflict is never settled by the client: both versions are kept, and the person, or a rule of the application,
chooses. Writing the chosen version again with `theirs->etag` then succeeds, unless the card changed once more.
When the server fails to give its version, `save()` throws `CardDavError`: nothing was written, and `theirs` is null
only when the server no longer has the card.

Some servers give weak entity tags, `W/"…"`, which no write can be conditioned on. Their cards can be read, not written:
show them as read-only when `RemoteCard::hasStrongEtag()` is false. `save()` and `delete()` throw `WeakEntityTag` for
such a tag, before any request.

## Writing back what was read

To write a card read from the server, the application writes `VCardReading::toVCard()`, which adds the lines the card
does not map back to it: see [vCards](vcard.md#writing-a-card-back).

## Deleting a card

`CardDavClient::delete()` deletes a card only if the server still holds the version of that entity tag, and says what
became of it:

| `DeleteOutcome` | Means |
|---|---|
| `Deleted` | The server deleted the card. |
| `AlreadyGone` | The server no longer had the card: the application forgets it all the same. |
| `Conflict` | The card changed on the server since; nothing was deleted, and the next pull gives the new version. |
