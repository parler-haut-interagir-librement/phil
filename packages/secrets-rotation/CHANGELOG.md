# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/secrets-rotation` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Security

- `compromiseAll()` stopped at the first secret that failed, a damaged ring or a full one, and left the next ones with
  their leaked keys, which still verified. Every secret is now tried before the first failure is thrown.
- Rotations could fill a ring to its 32 keys, after which its leaked key could not be compromised. No rotation starts
  any more in a ring of 24 keys or more: the last places are for compromises.

### Added

- `Rotator::compromiseEach()` and `Rotator::compromiseInventory()`, which give a `Compromise` per secret: its new ring,
  or why its keys still serve. A secret another process moved past is tried once more.
- `Rotator::hasRings()`: whether the store holds any ring of the inventory, a damaged one included.
- `SecretDefinition::outrunsRetirement()`: whether the rotations fill the ring faster than its keys retire.
- `Exception\ForeignFailure`: an exception from outside the package, by its class and place, never its message.

### Changed

- **A ring of 24 to 32 keys no longer rotates**, until previous keys retire: see [Upgrading](doc/upgrading.md).
- The refusal of a full ring says what makes room: a shorter retirement policy, or a longer maximal age.
- `FileKeyRingStore::load()` names the secret whose file does not read.
- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.1.0-alpha - 2026-12-08

### Added

- `Inventory` of 256 secrets at most and `SecretDefinition`: retirement policy, maximal age, propagation delay,
  generator, impact, placement, testers and rewrap progress.
- `KeyRing` and `Key`: the current key, the staged one, the previous ones from the newest and the pending one; one
  current key, one rotation in flight, 32 keys at most, versions never given twice; `materials()` for a framework's
  secret and its fallbacks, `lookupKeys()` for a keyed lookup.
- `Rotator`: `create()`, `stage()`, `test()` and `promote()` after AWS Secrets Manager, then `retire()`, each saved at the
  revision it read and replayable; `advance()` for a daily task; `compromise()` of one key or of a whole ring and
  `compromiseAll()`; `status()` and `report()` with age, due, overdue, rotation in flight, next retirement and compromised
  keys.
- `RetirementPolicy`: `immediately()`, `after()`, `afterRewrap()` and `forever()`; compromised keys never retire.
- `KeyRingHmac`: signature under the current key, constant-time verification under every verifying key, lookup hashes,
  an observer of signatures under a previous key; MD5 and SHA-1 refused.
- `Store\InMemoryKeyRingStore`, `Store\FileKeyRingStore` (mode 0600, lock, atomic rename) and `KeyRingDocument`, a JSON
  document of 256 KiB at most read strictly.
- `Generator\RandomBytes` and `Generator\RandomText`; the events `KeyCreated`, `KeyStaged`, `KeyPromoted`, `KeyRetired`
  and `SecretCompromised`, by identifier only.
- The ports `KeyRingStoreInterface`, `KeyTesterInterface`, `RewrapProgressInterface` and
  `VerificationObserverInterface`; the exceptions under `Exception\`.
- Materials hidden from dumps, keys and rings refusing PHP serialization.
- The fuzz target `key-ring-document` and the benchmark `KeyRingBench`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
