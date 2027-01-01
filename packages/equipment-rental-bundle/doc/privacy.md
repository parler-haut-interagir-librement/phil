# Privacy

A rental keeps its renter as the identifier your application gives, never an e-mail address: the library refuses one. Who
rented what, when, and the notes about the pieces are still personal data.

- **Export**: with `phil/privacy-bundle`, the module `equipment_rental` gives the rentals of a person, their dates, their
  pieces, their notes and their amounts. The reference of the payment provider is left out.
- **Erasure**: a rental closed and settled forgets its person, its references, its notes and its photos. The pieces and
  the dates stay, since a turnaround may still be running.
- **Waiting**: a rental whose pieces are out, or that is not settled, keeps its person. The report says `Survives`, and
  `phil:equipment-rental:forget` finishes once it is settled. A deposit to settle is thus also what delays an erasure.
- **Retention**: the same command removes the rentals closed and settled more than `keep_days` ago.

## What stays elsewhere

The stockroom writes the note of a piece in its journal too, with the rental as its holder. `phil/stockroom-bundle` has
no way to forget it yet: the report says `Survives` for these notes. Ask your staff not to write a name in a note.

The events, the exceptions and the logs of the bundle carry identifiers only.

Without `phil/privacy-bundle`, call `HolderErasure::erase()` yourself.
