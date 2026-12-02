# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `TrustLevels` | The service: `stateOf()`, `levelOf()`, `allows()`, `require()`, `isNewcomer()`, `evaluate()`, `grant()`, `restrict()`, `release()`. |
| `TrustLadder` | The levels in order and the privileges they open; `default()`, `fromArray()`, `allows()`, `privilegesAt()`, `minimumFor()`. |
| `Level` | A rung: what reaches it, what keeps it, its grace, whether it is granted by hand only. |
| `Requirement`, `RequirementKind` | A condition on the activity: a count at least or at most, or a membership at least that long. |
| `Activity` | When the member joined and the counts of acts the application measured. |
| `Privilege` | The names of the privileges of the default ladder. |
| `TrustState` | Where a member stands: level, since when, since when it is no longer kept, the pin. |
| `Pin`, `PinKind` | A level set by hand: a grant (floor) or a restriction (ceiling), by whom, why, when. |
| `TrustChange`, `ChangeReason` | A change of level, the privileges opened and closed, and why. |
| `Pseudonyms` | Pseudonyms for trusted members: `mask()` and `unmask()`. |
| `Pseudonym`, `PseudonymRecord` | A handle in a context; who wears it, since when. |
| `Duration` | The ISO 8601 durations of the configuration, bounded to ten years. |
| `Identifier` | The checks of members, names, contexts and reasons. |
| `Contract\TrustStoreInterface`, `InMemoryTrustStore` | Where the levels are kept. |
| `Contract\PseudonymStoreInterface`, `InMemoryPseudonymStore` | Where the pseudonyms are recorded. |
| `Event\TrustLevelChanged` | Dispatched after a change of level is saved. |
| `Event\PseudonymAssumed`, `Event\PseudonymUnmasked` | Dispatched when a pseudonym is first worn, and each time it is unmasked. |
| `Exception\TrustLevelsExceptionInterface` | Every exception of the package. |
| `Exception\InvalidTrustLevel`, `InvalidTrustLadder` | A value or a configuration refused. |
| `Exception\PrivilegeMissing`, `UnknownPseudonym` | A privilege the level does not open; a handle no member wears there. |
