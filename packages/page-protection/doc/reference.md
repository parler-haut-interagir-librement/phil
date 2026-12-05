# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `ProtectionDecider` | Whether a person may make a gesture on a page, with the cascade of editing. |
| `ProtectionDecision` | The answer, the protection to show, and the explanation of a refusal. |
| `Protections` | The service: protect, change, lift, read the journal, purge the ended ones, erase a member. |
| `Protection` | One protection of a page for a gesture: level, reason, member, start, end, cascade. |
| `Gesture` | `Edit`, `Move`, `Delete` or `Create`; only `Edit` cascades. |
| `Subject` | The checks of a subject, and the subject `title:<slug>` of a title kept from creation. |
| `Level` | A level's name and its rule on the conditions of content access. |
| `Levels` | The catalogue of 1 to 32 levels, ranked by their order. |
| `JournalEntry` | One line of the journal. |
| `JournalAction` | `Protected`, `Changed`, `Lifted` or `Expired`. |
| `InMemoryProtectionStore` | The store in memory, for tests and scripts. |
| `InMemoryJournal` | The journal in memory, for tests and scripts. |
| `InMemoryInclusions` | The inclusions in memory, for tests and scripts. |
| `Contract\ProtectionStoreInterface` | Where the protections live, several subjects read at once. |
| `Contract\JournalInterface` | Where the journal lives. |
| `Contract\InclusionsInterface` | Which pages include which. |
| `Event\PageProtected` | A protection was set or changed. |
| `Event\ProtectionLifted` | A member lifted a protection. |
| `Event\ProtectionExpired` | The purge removed an ended protection. |
| `Exception\PageProtectionExceptionInterface` | Every exception of the package. |
| `Exception\InvalidProtection` | A value out of its bounds. |
| `Exception\InvalidLevels` | A catalogue of levels that cannot be built. |
| `Exception\ProtectionRefused` | The member does not pass a level the change asks, named by `$level`. |
| `Exception\UnknownProtection` | No protection guards the gesture on the subject. |

`LevelJudge` is internal: it evaluates each level once for a decision.
