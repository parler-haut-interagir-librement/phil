# Upgrade

[Français](UPGRADE.fr.md)

What changes from one minor version of `phil/participant-safety-info` to the next, and what an application does about
it. The [changelog](CHANGELOG.md) lists every change.

## From 0.1 to 0.2

### A store has four more methods

A class that implements `Contract\SafetyInfoStore` adds `keepUntil()`, `participantsKeptUntilBefore()`, `events()` and
`deleteOfEvent()`, described in [Extension points](doc/extension-points.md). They read and write the columns the store
already has: the records of 0.1 stay as they are, and no migration is needed.

### An event that is postponed

An application that postpones an event asks its participants again, with `awaitingAgreement()` and `renew()`. Without
their answer, the information goes away at the date they knew, as before. See
[An event that moves](doc/access-rules.md#an-event-that-moves).
