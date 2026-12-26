# Privacy

## What is kept

| Table | About a person |
|---|---|
| `phil_editorial_item` | The identifier of the author, and what a title says of someone. |
| `phil_editorial_batch` | Nothing, but what a title says of someone. |
| `phil_editorial_feed_token` | The identifier of the account, when its address was made, and the digest of its secret. |

The bundle keeps no history of who changed what.

## Export and erasure

With `phil/privacy-bundle`, the module `editorial_calendar` answers the requests:

- **Export**: the items the person is the author of, and when their secret address was made.
- **Erasure**: the items stay, under the author `erased`; the secret address is deleted. Delete an item yourself when its
  title names the person.

The subject of the request must be the identifier kept: the author of the items and, for the secret address, what
`CalendarAccess::person()` returns. When your accounts sign in with an email address, that method returns the address by
default: write a `CalendarAccess` that returns the identifier your privacy requests use.
