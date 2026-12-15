# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `DelegatedAccounts` | Grants and revokes delegations, checks a right, switches a session, answers the `act` questions, lists the delegations ending during a shift and the history |
| `Delegation` | One account acting for another, with exact rights, from a start until an end, an open end or an unknown end |
| `DelegationKind` | `Guardian` for a minor's account, `Assistant` for anyone else |
| `DelegationStatus` | `Upcoming`, `Active`, `Expired`, `Revoked` or `EndUnknown` at a moment |
| `ActingChain` | The accounts a session acts for, in the order they were taken |
| `Rights` | Normalizes the names of rights, names those a grantor lacks, lists those a pattern matches |
| `Contract\DelegationStore` | Where the delegations are kept, ended ones included |
| `Contract\ActingStore` | Where the chain of each session is kept |
| `Contract\Minors` | Whether an account belongs to a minor at a moment |
| `Contract\SwitchListener` | Told of each switch, to forget what was cached about the account left |
| `InMemoryDelegationStore`, `InMemoryActingStore` | Stores for tests and scripts |
| `NoMinors` | The source of an application that knows no ages: no guardian acts |
| `Exception\DelegatedAccountsException` | Every exception of the package |
| `Exception\InvalidDelegation` | A delegation, an identifier or a right that breaks a rule of its form |
| `Exception\DelegationRefused` | A delegation that cannot be granted, with the rights the grantor lacks |
| `Exception\SwitchRefused` | A switch that no delegation allows, that loops or that passes the limit |
