# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the delegations | Implement `Contract\DelegationStore` over the application's database; never delete a row, it is the history; compare the accounts byte by byte, whatever the collation of the database |
| Keep the chain of a session | Implement `Contract\ActingStore` in the session, or in a table keyed by its id |
| Tell a minor's account | Implement `Contract\Minors`, for instance over phil/guardian-consent |
| Forget cached rights | Implement `Contract\SwitchListener` and pass it to `DelegatedAccounts` |
| Fill the `act` claim | Write the adapter of phil/identity-provider-bundle's `Delegations` port shown in [Usage](usage.md) |
| Audit who acted | Record the actor and the subject of each action: `actingAs()` and `actingFor()` give both |
