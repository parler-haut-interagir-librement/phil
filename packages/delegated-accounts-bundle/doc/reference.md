# Reference

| Class | Role |
|---|---|
| `Phil\DelegatedAccountsBundle\PhilDelegatedAccountsBundle` | The bundle: the `phil_delegated_accounts` configuration and its services |
| `Phil\DelegatedAccountsBundle\Infrastructure\DependencyInjection\DelegatedAccountsServices` | Registers the services; the store names and the switch listeners' tag as constants |
| `Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalDelegationStore` | The delegations in a DBAL table; `TABLE`, `configureSchema()` |
| `Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalActingStore` | The acting chains in a DBAL table keyed by the hash of the session id; `TABLE`, `configureSchema()`, `purge()` |
| `Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DelegatedAccountsSchemaListener` | Both tables in the schema the ORM generates |
| `Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\Microseconds` | Instants as whole microseconds since the epoch, read back in UTC |
| `Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\TableName` | The form a configured table name must have |
| `Phil\DelegatedAccountsBundle\Infrastructure\IdentityProvider\AccountDelegations` | The `Delegations` port of phil/identity-provider-bundle, answered by `DelegatedAccounts` |
| `Phil\DelegatedAccountsBundle\Infrastructure\Listener\SwitchListeners` | Every switch listener of the application, told in turn |
| `Phil\DelegatedAccountsBundle\Infrastructure\Console\PurgeSessionsCommand` | `phil:delegated-accounts:purge-sessions` |

## Exceptions

| Exception | When |
|---|---|
| `Symfony\Component\Config\Definition\Exception\InvalidConfigurationException` | A table name, a withheld right, the sign-in right, a chain limit or a lifetime breaks its rule, at the container build |
| `UnexpectedValueException` | A stored row is not one the store wrote: an unknown kind, an end flag other than 0 or 1, rights or accounts that are not a list of names, a column of the wrong type |
| `JsonException` | Stored rights or accounts that are not JSON, or nested deeper than a list |
| `Phil\DelegatedAccounts\Exception\InvalidDelegation` | A stored row breaks a rule of a delegation |
| `InvalidArgumentException` | An instant beyond what a 64-bit integer of microseconds holds |
