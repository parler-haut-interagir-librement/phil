# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Inventory` | Every secret of the application, each declared once, 256 at most. |
| `SecretDefinition` | One secret: retirement, maximal age, propagation, generator, impact, placement, testers, rewrap. |
| `RetirementPolicy` | When a previous key leaves its ring: at once, after a window, after a rewrap, never. |
| `RetirementKind` | `Immediately`, `After`, `AfterRewrap` or `Forever`. |
| `KeyRing` | The ordered keys of one secret, at a revision. |
| `Key` | One version of a secret: its material, state and moments. |
| `KeyState` | `Pending`, `Staged`, `Current` or `Previous`. |
| `Rotator` | The steps of a rotation, `advance()`, compromise, status and report. |
| `Step` | A step `advance()` took, or why it stopped. |
| `Advance` | What `advance()` did to one secret. |
| `Compromise` | What became of one secret among several compromised: its new ring, or why its keys still serve. |
| `TestReport` | What the testers said of a staged key. |
| `TestResult` | What one tester said. |
| `SecretStatus` | Where one secret stands: age, due, overdue, rotation in flight, retirement, compromised keys. |
| `KeyRingHmac` | Signs, verifies in constant time and gives lookup hashes over a ring. |
| `KeyRingDocument` | A ring as a bounded JSON document, written and read strictly. |
| `Store\InMemoryKeyRingStore` | The rings in memory. |
| `Store\FileKeyRingStore` | The rings as files written atomically, mode 0600. |
| `Generator\GeneratorInterface` | Makes the material of a new key. |
| `Generator\RandomBytes` | Raw random bytes, 32 by default. |
| `Generator\RandomText` | Random base64url text, 43 characters by default. |
| `Contract\KeyRingStoreInterface` | Where the rings are kept. |
| `Contract\KeyTesterInterface` | A check of a staged key before it signs. |
| `Contract\RewrapProgressInterface` | What remains encrypted under a previous key. |
| `Contract\VerificationObserverInterface` | Told of a signature accepted under a previous key. |
| `Event\KeyCreated`, `Event\KeyStaged`, `Event\KeyPromoted`, `Event\KeyRetired` | A step taken, by secret and version. |
| `Event\SecretCompromised` | A secret compromised: the versions compromised and the one that now signs. |
| `Exception\SecretsRotationExceptionInterface` | Every exception of the package. |
| `Exception\InvalidConfiguration` | A definition, an inventory, a generator, a store or an algorithm out of its bounds. |
| `Exception\InvalidKeyRing` | A ring that breaks its rules, or a document that does not read as one. |
| `Exception\InvalidStep` | A step that cannot be taken now. |
| `Exception\StaleKeyRing` | A ring saved over a revision another process moved past. |
| `Exception\UnknownSecret` | A secret not declared, or not initialized. |
| `Exception\ForeignFailure` | An exception from outside the package, by its class and place, never its message. |
| `Exception\StorageFailure` | A store that could not read, lock or write. |
