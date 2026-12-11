# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Give the accounts | Implement `Contract\AccountSourceInterface`: find an account, list the inactive ones by identifier in ascending byte order after a cursor, record activity. |
| Keep the states elsewhere | Implement `Contract\LifecycleStateStoreInterface`: save over the revision the state carries and remove at it, else `StaleLifecycleState`; list the due states by identifier after a cursor. |
| Send the warnings and reminders | Implement `Contract\NoticeSenderInterface`; throw when a notice fails, so the next run sends it again. |
| Erase the accounts | Implement `Contract\EraserInterface`, where the erasers of the application's personal data plug in; erasing an erased account does nothing. |
| Deactivate before the erasure | Implement `Contract\DeactivatorInterface` and set `deactivateBefore`; both methods do nothing on an account already in that state. |
| Keep accounts out | Implement `Contract\ExemptionRuleInterface`, or use `ExemptTags` on the tags of the snapshot, and `SharedGuardianActivity` for children's accounts and their guardians'. |
| Act on the lifecycle | Listen to `Event\AccountWarned`, `ReminderSent`, `AccountDeactivated`, `AccountErased` and `AccountReactivated`. |
