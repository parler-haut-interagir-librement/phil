<!-- phil-dev source-sha256=deecb0276221b93f631c8dfbbcafaa811451dc407d0afe3f86cba839afcc767a -->
# Référence

| Classe | Rôle |
|---|---|
| `Phil\DelegatedAccountsBundle\PhilDelegatedAccountsBundle` | Le bundle : la configuration `phil_delegated_accounts` et ses services |
| `Phil\DelegatedAccountsBundle\Infrastructure\DependencyInjection\DelegatedAccountsServices` | Enregistre les services ; les noms des stockages et le marqueur des écouteurs de bascule en constantes |
| `Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalDelegationStore` | Les délégations dans une table DBAL ; `TABLE`, `configureSchema()` |
| `Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalActingStore` | Les chaînes dans une table DBAL indexée par l'empreinte de l'identifiant de session ; `TABLE`, `configureSchema()`, `purge()` |
| `Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DelegatedAccountsSchemaListener` | Les deux tables dans le schéma que génère l'ORM |
| `Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\Microseconds` | Les instants en microsecondes entières depuis l'époque Unix, relus en UTC |
| `Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\TableName` | La forme que doit avoir un nom de table configuré |
| `Phil\DelegatedAccountsBundle\Infrastructure\IdentityProvider\AccountDelegations` | Le port `Delegations` de phil/identity-provider-bundle, répondu par `DelegatedAccounts` |
| `Phil\DelegatedAccountsBundle\Infrastructure\Listener\SwitchListeners` | Chaque écouteur de bascule de l'application, averti à son tour |
| `Phil\DelegatedAccountsBundle\Infrastructure\Console\PurgeSessionsCommand` | `phil:delegated-accounts:purge-sessions` |

## Exceptions

| Exception | Quand |
|---|---|
| `Symfony\Component\Config\Definition\Exception\InvalidConfigurationException` | Un nom de table, un droit retenu, le droit de se connecter, une limite de chaîne ou une durée de vie enfreint sa règle, à la construction du conteneur |
| `UnexpectedValueException` | Une ligne gardée n'est pas une que le stockage a écrite : un type inconnu, un indicateur de fin autre que 0 ou 1, des droits ou des comptes qui ne sont pas une liste de noms, une colonne du mauvais type |
| `JsonException` | Des droits ou des comptes gardés qui ne sont pas du JSON, ou imbriqués plus profondément qu'une liste |
| `Phil\DelegatedAccounts\Exception\InvalidDelegation` | Une ligne gardée enfreint une règle d'une délégation |
| `InvalidArgumentException` | Un instant au-delà de ce que tient un entier de 64 bits en microsecondes |
