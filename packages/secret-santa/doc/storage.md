# Storage

## The JSON codec

`JsonCodec` turns draws and rules into small, versioned JSON, for a column, a cache or an export:

```json
{"v":1,"pairs":[["ana","ben"],["ben","chloe"],["chloe","ana"]]}
{"v":1,"forbidden":[["ana","felix"]],"apart":[["chloe","david","emma"]]}
```

Pairs come in byte order of the givers; groups keep their members in byte order and the order they were added in.
Decoding checks every field and refuses, with `Exception\InvalidEncoding`, what it does not know: not JSON, nesting
deeper than a draw has, another version, a missing or unknown field, a pair that is not two identifiers, a draw that is
not one gift per participant, more rules than allowed. It reads at most `maxBytes` bytes — 1 MiB by default, which holds
a full draw of 1,000 participants with identifiers of 255 bytes; the limit goes from 256 bytes to 16 MiB.

## Columns

A relational store may keep one row per gift instead — exchange, giver, receiver — and rebuild the draw with
`Draw::fromPairs()`, which checks it again. A unique index on (exchange, giver) and another on (exchange, receiver)
keep the table consistent.

## Keeping a draw private

A stored draw says who gives to whom. The library never logs it and never shows it whole; keeping it private is the
application's part:

- show each giver only `receiverOf()` their own identifier;
- keep the draw where only the people allowed to see it read it, encrypted at rest when the store is shared;
- do not show the organizer the whole draw by default: an organizer who takes part would learn who gives to them;
- keep a seed of a [verifiable draw](verifiable-draws.md) as secret as the draw until its reveal.
