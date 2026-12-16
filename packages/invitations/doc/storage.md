# Storage

The invitations live in an `InvitationStoreInterface`. Each change is one atomic step of the store, conditioned on the
state it changes.

## In memory

`InMemoryInvitationStore` keeps the invitations in the process: for tests and scripts. One process alone writes it, so
each change is atomic by construction; everything is lost at the end of the process.

## Doctrine DBAL

`DbalInvitationStore` keeps them in two tables of a Doctrine DBAL connection, on PostgreSQL, MySQL, MariaDB or SQLite,
moments as Unix timestamps:

| Table | Holds |
|---|---|
| `phil_invitation` | One row per invitation: its kind, scope and inviter, its grant as JSON, its creation and expiry, the hash of its address or its allowed domains, its uses and sends again, its revocation and decline, and the hash of its current link, unique. |
| `phil_invitation_acceptance` | One row per person who accepted: the invitation and the member, unique together, and the moment. |

The names are the constructor's second and third arguments. `configureSchema()` adds both tables to a schema that lacks
them: the one a migration builds, or the one the ORM generates, from a listener of its `postGenerateSchema` event.
Identifier columns compare byte by byte: on MySQL and MariaDB they take `utf8mb4_bin`.

The writes:

- **Accepting** runs in a transaction: an existing acceptance of the member is found and returned, while the link it
  came through is still the invitation's; otherwise one `UPDATE` counts the use where the invitation still has that
  link, is neither revoked nor declined, has not expired and has a use left, and the acceptance row is written. Of two
  people taking the last place, one wins; the same person accepting in two requests at once is recorded once; a link
  resent in between accepts nothing.
- **Declining** is one conditional `UPDATE` on the same link; **revoking** and **replacing the link** are each one
  conditional `UPDATE` too, which changes nothing when the invitation is no longer in the state it needs.

## Purging

```php
$invitations->purge('P30D');
```

`purge()` deletes the invitations, and their acceptances, that expired, were revoked or were declined longer ago than the
retention, an ISO 8601 duration: thirty days by default. A scheduled task runs it, so that an ended invitation does not
outlive what the application keeps.
