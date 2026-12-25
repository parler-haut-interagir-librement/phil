# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/secret-santa-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.0-alpha.

### Added

- `GiftExchanges`: exchanges opened by an organizer, in person or by post, drawn by phil/secret-santa under rules and a
  loop policy; each giver reads their own receiver.
- The organizer's overview: participants, whether the exchange is drawn and who has not given an address yet, never a
  pair; the draw returns nothing.
- Anonymous questions from the giver to their receiver, at most 20 by default, answered once; the receiver never reads
  who asked, an unknown question is refused like someone else's.
- The receiver's address shown to their giver alone, by post only, from the moment the organizer chose.
- Sealing at rest: the draw, addresses, questions and answers sealed with XChaCha20-Poly1305 under a key derived from
  the bundle's secret, each bound to its place, a question and its answer to
  their giver too; the question table names the giver alone.
- The Doctrine DBAL store, its three tables added to the schema the ORM generates, and a memory store for tests.
- `withdrawAddress()`, and the export and erasure of phil/privacy-bundle: a person's address, questions and answers. Their
  identifier stays in the exchange and its sealed draw until it is closed.
- `close()`, which forgets an exchange with everything kept with it.
- The Flex recipe, with a sealing secret read from `SECRET_SANTA_SECRET`, which it adds to `.env`, empty: each site sets
  its own.
- The package skeleton, its documentation in `doc/`, and `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`,
  each with its French twin beside it.
