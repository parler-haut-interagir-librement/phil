# Configuration

```yaml
phil_delegated_accounts:
    store: dbal                 # dbal, memory, or the id of a DelegationStore service
    acting_store: dbal          # dbal, memory, or the id of an ActingStore service
    dbal:
        connection: default
        delegation_table: phil_delegation
        session_table: phil_delegation_session
    clock: clock
    chain_limit: 1
    withheld_rights: [account.erase, identity.sign-in, payment]
    sign_in_right: identity.sign-in
    minors: App\Membership\Minors
    session_lifetime: P30D
    identity_provider: true
```

Every key is optional; with none, both stores are in the database of the default connection, and no guardian's
delegation holds.

| Key | Default | Meaning |
|---|---|---|
| `store` | `dbal` | Where the delegations live: a table of a DBAL connection, the memory of one process, or the id of a service implementing `Phil\DelegatedAccounts\Contract\DelegationStore`. |
| `acting_store` | `dbal` | Where the accounts each session acts for live: the same choices, with `Phil\DelegatedAccounts\Contract\ActingStore`. |
| `dbal.connection` | `default` | The DBAL connection of both database stores. |
| `dbal.delegation_table` | `phil_delegation` | The table of the delegations: up to 63 lowercase letters, digits or `_`, not starting with a digit. |
| `dbal.session_table` | `phil_delegation_session` | The table of the acting chains, by the same rule. |
| `clock` | `clock` | The PSR-20 clock that dates the acting chains and the purge. |
| `chain_limit` | `1` | How many accounts a session may act through, one after the other, from 1 to 5: keep it equal to `oidc.actor_chain_limit` of phil/identity-provider-bundle. |
| `withheld_rights` | `[account.erase, identity.sign-in, payment]` | The rights a delegate holds only when the grant names them. An empty list withholds none; a list of your own names `identity.sign-in` too. |
| `sign_in_right` | `identity.sign-in` | The right a delegation names, without a context, for its actor to sign in as the subject through phil/identity-provider-bundle. |
| `minors` | none | The id of a service implementing `Phil\DelegatedAccounts\Contract\Minors`. Without it, no guardian's delegation holds. |
| `session_lifetime` | `P30D` | The ISO 8601 duration after which the purge forgets an acting chain; longer than nothing. |
| `identity_provider` | `true` | Whether the `Delegations` port of phil/identity-provider-bundle is answered from the delegations, when that bundle is installed. |

## The services

| Service | Class |
|---|---|
| `Phil\DelegatedAccounts\DelegatedAccounts`, public | `DelegatedAccounts` |
| `Phil\DelegatedAccounts\Contract\DelegationStore` | An alias of the store chosen |
| `Phil\DelegatedAccounts\Contract\ActingStore` | An alias of the store chosen |
| `Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalDelegationStore` | With `store: dbal` |
| `Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalActingStore` | With `acting_store: dbal` |
| `Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DelegatedAccountsSchemaListener` | With a database store and `doctrine/orm` |
| `Phil\DelegatedAccounts\InMemoryDelegationStore`, `InMemoryActingStore` | With `memory` |
| `Phil\DelegatedAccountsBundle\Infrastructure\Listener\SwitchListeners` | Always: the switch listeners of the application |
| `Phil\IdentityProviderBundle\Application\Contract\Delegations` | An alias of `AccountDelegations`, with phil/identity-provider-bundle and `identity_provider: true` |
| `Phil\DelegatedAccountsBundle\Infrastructure\Console\PurgeSessionsCommand` | With `acting_store: dbal` and `symfony/console` |

## In the test environment

```yaml
when@test:
    phil_delegated_accounts:
        store: memory
        acting_store: memory
```
