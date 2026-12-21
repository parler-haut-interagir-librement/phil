# Extension points

| To | Do |
|---|---|
| Tell who is a minor, for the guardians' delegations | Implement `Phil\DelegatedAccounts\Contract\Minors` and name the service in `minors`; return null when the age is unknown, and the delegation does not hold |
| Forget what was cached about an account when a session leaves it | Implement `Phil\DelegatedAccounts\Contract\SwitchListener`: an autoconfigured service is tagged `phil_delegated_accounts.switch_listener` and told of each switch |
| Keep the delegations or the acting chains elsewhere | Implement `DelegationStore` or `ActingStore` of the library and name the service in `store` or `acting_store` |
| Create the tables without the ORM | Call `configureSchema()` of `DbalDelegationStore` and `DbalActingStore` on the schema of a migration |
| Answer the identity provider otherwise | Set `identity_provider: false` and alias `Phil\IdentityProviderBundle\Application\Contract\Delegations` to your own service |
| Grant, revoke and switch | Call `DelegatedAccounts`; the bundle has no pages yet |

## Stability

The configuration keys, the service ids above, the table layouts and the tag are the public surface: they change only
with a new minor version while the bundle is below 1.0, and are listed in the CHANGELOG when they do. The classes under
`Infrastructure` are final; use them through the library's interfaces.
