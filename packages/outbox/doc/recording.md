# Recording

A library records an event with `Outbox::record()`, inside the transaction of the write the event describes:

```php
$connection->transactional(function () use ($outbox, $holder, $set): void {
    $this->completions->add($holder, $set);
    $outbox->record('sets.set_completed', ['set' => $set->code, 'holder' => $holder->id], orderingKey: 'holder:'.$holder->id);
});
```

The record commits with the write, or rolls back with it: no event is told for a write that never happened, and no
write stays without its event. A record made outside a transaction is written on its own, as any statement is.

`record()` returns the record's `RecordId`, which the listeners receive and which stays the same across deliveries.

## The event type

The type names the event, such as `sets.set_completed`: 1 to 120 lowercase letters and digits, in words joined by `.`,
`_` or `-`. The outbox records only the types of its allowlist, which is the set of types its [codecs](codecs.md)
rebuild: `record()` throws `UnknownEventType` for any other, before anything is written. A type is part of the stored
data; renaming one is a change of the stored records, and the codec of the old name stays until they are relayed.

## The payload

The payload holds the few identifiers the codec rebuilds the event from, by name:

| Bound | Value |
|---|---|
| Values | strings, integers, booleans or null; never a float, a list, an object or a nested value |
| Names | 1 to 64 letters, digits or `_`, starting with a lowercase letter |
| A string | valid UTF-8, at most 255 bytes, without `@` or whitespace |
| The payload | at most 16 values, at most 4,096 bytes of JSON |

A payload carries identifiers only, never personal data nor heavy data: the codec reads the rest again from where the
library keeps it when the event is rebuilt. A delivered record is kept until its retention ends, and personal data in
it would outlive its erasure from the library's own tables. `record()` throws `InvalidRecord` for a payload out of its
bounds.

A string with `@` or whitespace, Unicode spaces included, is refused: that is how an address, a name or a sentence
arrives, and an identifier carries neither. `Payload::withText()` takes such strings, under the other bounds, for a
value the application knows is no personal data; `record()` never does. A payload read back from a store takes them
too, so that a record written that way is still relayed.

## The ordering key

An ordering key names the aggregate whose records are relayed in the order they were recorded, one after the other,
such as `holder:7`: a record waits while an earlier record of its key is not delivered. Records without a key are
relayed in any order, side by side. See [Relaying](relaying.md#the-order-of-a-key).

## The idempotency key

An idempotency key records an event once for its type: recording again a type and key already kept adds nothing and
returns the identifier of the first record. Use it when the write itself may run twice, such as a completion checked
again after a retry. The key is kept with the record, and forgotten when the record is purged after its retention.

A key, ordering or idempotency, is 1 to 190 visible ASCII characters, compared byte by byte.

A key is an identifier too, like the payload: build it from identifiers, such as `completion:42:7`, never from an
address, a name or any other personal data. A key is kept with its record until the record is purged or discarded,
quoted in the message of an `InvalidRecord`, and shown by the commands of the dead records.

## The clock

The outbox dates the record by its PSR-20 clock. Without one, it reads the global clock of `symfony/clock`,
`Clock::get()` in UTC, which `ClockSensitiveTrait::mockTime()` freezes in a test. Moments are kept to the second.
