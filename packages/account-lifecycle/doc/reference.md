# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `LifecyclePolicy` | The durations: inactivity, notice, up to 8 reminders, deactivation, erase mode, notice after a relation. |
| `Lifecycle` | The pure decision: `decide()` and `deactivateAt()`. |
| `LifecycleRunner` | Carries out the decisions: `run()`, `process()` and `keepAlive()`. |
| `AccountSnapshot` | What the lifecycle reads of an account: last activity, verified contact, end of the last relation, tags, guardians, wards. |
| `LifecycleState` | Where a warned account stands: stage, warning, erasure, reminders handled, next look, revision. |
| `Decision` | An action, the state that follows, the next look, the reminder. |
| `Action` | `None`, `Warn`, `Remind`, `Deactivate`, `Erase` and `Reactivate`. |
| `Stage` | `Warned`, `Deactivated` and `Erasing`, once the runner has claimed the erasure. |
| `EraseMode` | `Delete`, the default, and `Anonymize`. |
| `Notice` and `NoticeKind` | A warning or a reminder to send, with its keep-alive token. |
| `KeepAliveTokens` and `KeepAliveClaim` | The tokens of the keep-alive link, and what a verified one says. |
| `RunReport` | What a run did: accounts looked at, actions, failures, completeness, and the accounts whose event a listener failed to take. |
| `ExemptTags` | An exemption rule on the tags of the snapshot. |
| `SharedGuardianActivity` | An exemption rule that shares activity between a child's account and its guardians'. |
| `InMemoryLifecycleStateStore` | The states in memory. |
| `Contract\AccountSourceInterface` | The application's accounts. |
| `Contract\LifecycleStateStoreInterface` | Where the states are kept. |
| `Contract\NoticeSenderInterface` | Sends the notices. |
| `Contract\EraserInterface` | Erases an account. |
| `Contract\DeactivatorInterface` | Deactivates and reactivates an account. |
| `Contract\ExemptionRuleInterface` | Keeps an account out of the lifecycle. |
| `Event\AccountWarned`, `ReminderSent`, `AccountDeactivated`, `AccountErased`, `AccountReactivated` | The PSR-14 events, identifiers only. |
| `Exception\AccountLifecycleExceptionInterface` | Every exception of the package. |
| `Exception\InvalidPolicy`, `InvalidAccount`, `InvalidKeys`, `StaleLifecycleState` | What goes wrong. |
