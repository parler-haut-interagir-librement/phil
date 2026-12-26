# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Read the passkeys from the application's own table | Implement `Contract\CredentialSource` |
| Keep challenges elsewhere than in the session, such as a cache for an API without session | Use `Cache\CacheStore`, or implement `Contract\ChallengeStore` |
| Keep confirmations in a database, with an atomic `consume()` | Implement `Contract\ConfirmationStore`, or put it under `Symfony\LockedStore` |
| Keep apart the sign-ins of an API without session in `Cache\CacheStore` | Implement `Contract\StoreScope` with the stable identifier of the sign-in |
| Decide how fresh each action must be | Give each `SensitiveAction` its `maxAge` |
| Send the person to the confirmation page | The firewall's `re_authentication_entry_point`, the application's own |
| Make the whole site recently authenticated after a confirmation | Call `Symfony\AuthenticationProofs::record()` |
