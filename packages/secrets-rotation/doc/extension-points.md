# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Check a key before it signs | Implement `Contract\KeyTesterInterface` and pass it in the secret's `testers`. A tester that throws holds the promotion back as a refusal does, but its exception crosses `advance()`: refuse with a reason instead. |
| Retire a key once its values are encrypted again | Implement `Contract\RewrapProgressInterface` and use `RetirementPolicy::afterRewrap()`. |
| Keep the rings elsewhere | Implement `Contract\KeyRingStoreInterface`: save atomically, over the revision the ring was read at, else `StaleKeyRing`. |
| Hear of signatures under a previous key | Implement `Contract\VerificationObserverInterface` and pass it to `KeyRingHmac`. |
| Make the material another way | Implement `Generator\GeneratorInterface`, 16 to 1 024 bytes from a secure source. |
| Act on a rotation | Listen to `Event\KeyCreated`, `KeyStaged`, `KeyPromoted`, `KeyRetired` and `SecretCompromised`. |
