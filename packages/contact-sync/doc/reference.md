# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `AddressBook` | The address of a book on a CardDAV server and its credentials; checks the paths the server answers with. |
| `Credentials` | HTTP Basic with an application password, or a bearer token; the secret never shows. |
| `CardDavClient` | The client: `pull()`, `changes()`, `cards()`, `save()` and `delete()`. |
| `SyncToken` | The server's mark of the book's last state, given back to ask only for what changed. |
| `ChangePage` | One answer to a synchronization report: changed paths with their entity tags, removed paths, the next token, truncated or not. |
| `Pull` | The changes since a token: the cards read whole, the removed paths, the next token, complete or not. |
| `RemoteCard` | A card as the server holds it: its path, its entity tag and its vCard. |
| `SaveOutcome` | What became of a card written: `Saved` or `Conflict`. |
| `Saved` | The card is written; its new entity tag, when the server gave a strong one. |
| `Conflict` | Nothing is written: the application's vCard and the server's version, for review. |
| `DeleteOutcome` | What became of a card deleted: `Deleted`, `AlreadyGone` or `Conflict`. |
| `VCardReader` | Reads one vCard into a card, keeping the lines the card does not map. |
| `VCardReading` | A vCard read: the card, the kept lines, the notices and the groups of the lines; writes the card back with its kept lines. |
| `Exception\ContactSyncException` | What every exception of the package implements. |
| `Exception\CardDavError` | The server is not reached, refuses, or answers with what cannot be read; names the operation and the status. |
| `Exception\InvalidSyncToken` | The server no longer knows the token: pull again without one. |
| `Exception\WeakEntityTag` | A card cannot be written nor deleted over a weak entity tag: nothing was sent. |
| `Exception\UnreadableVCard` | A vCard that cannot be read. |

`Multistatus` is internal: the client's reading of the server's answers.
