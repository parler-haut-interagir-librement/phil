<!-- phil-dev source-sha256=e9e93f87a7085cec704d33893ab17e8500ed6424bb24eaf9f9ab69d983e2192e -->
# Configuration

```yaml
phil_delegated_accounts:
    store: dbal                 # dbal, memory, ou l'identifiant d'un service DelegationStore
    acting_store: dbal          # dbal, memory, ou l'identifiant d'un service ActingStore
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

Chaque clé est facultative ; sans aucune, les deux stockages sont dans la base de données de la connexion par défaut,
et aucune délégation de tuteur ne tient.

| Clé | Défaut | Sens |
|---|---|---|
| `store` | `dbal` | Où vivent les délégations : une table d'une connexion DBAL, la mémoire d'un processus, ou l'identifiant d'un service qui implémente `Phil\DelegatedAccounts\Contract\DelegationStore`. |
| `acting_store` | `dbal` | Où vivent les comptes pour lesquels agit chaque session : les mêmes choix, avec `Phil\DelegatedAccounts\Contract\ActingStore`. |
| `dbal.connection` | `default` | La connexion DBAL des deux stockages en base de données. |
| `dbal.delegation_table` | `phil_delegation` | La table des délégations : jusqu'à 63 minuscules, chiffres ou `_`, sans chiffre au début. |
| `dbal.session_table` | `phil_delegation_session` | La table des chaînes, selon la même règle. |
| `clock` | `clock` | L'horloge PSR-20 qui date les chaînes et la purge. |
| `chain_limit` | `1` | Par combien de comptes une session peut agir, l'un après l'autre, de 1 à 5 : gardez-la égale à `oidc.actor_chain_limit` de phil/identity-provider-bundle. |
| `withheld_rights` | `[account.erase, identity.sign-in, payment]` | Les droits qu'un délégué n'a que si l'octroi les nomme. Une liste vide n'en retient aucun ; votre propre liste nomme aussi `identity.sign-in`. |
| `sign_in_right` | `identity.sign-in` | Le droit que nomme une délégation, sans contexte, pour que son acteur se connecte au nom du sujet par phil/identity-provider-bundle. |
| `minors` | aucun | L'identifiant d'un service qui implémente `Phil\DelegatedAccounts\Contract\Minors`. Sans lui, aucune délégation de tuteur ne tient. |
| `session_lifetime` | `P30D` | La durée ISO 8601 après laquelle la purge oublie une chaîne ; plus longue que rien. |
| `identity_provider` | `true` | Si le port `Delegations` de phil/identity-provider-bundle répond à partir des délégations, quand ce bundle est installé. |

## Les services

| Service | Classe |
|---|---|
| `Phil\DelegatedAccounts\DelegatedAccounts`, public | `DelegatedAccounts` |
| `Phil\DelegatedAccounts\Contract\DelegationStore` | Un alias du stockage choisi |
| `Phil\DelegatedAccounts\Contract\ActingStore` | Un alias du stockage choisi |
| `Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalDelegationStore` | Avec `store: dbal` |
| `Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalActingStore` | Avec `acting_store: dbal` |
| `Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DelegatedAccountsSchemaListener` | Avec un stockage en base de données et `doctrine/orm` |
| `Phil\DelegatedAccounts\InMemoryDelegationStore`, `InMemoryActingStore` | Avec `memory` |
| `Phil\DelegatedAccountsBundle\Infrastructure\Listener\SwitchListeners` | Toujours : les écouteurs de bascule de l'application |
| `Phil\IdentityProviderBundle\Application\Contract\Delegations` | Un alias de `AccountDelegations`, avec phil/identity-provider-bundle et `identity_provider: true` |
| `Phil\DelegatedAccountsBundle\Infrastructure\Console\PurgeSessionsCommand` | Avec `acting_store: dbal` et `symfony/console` |

## Dans l'environnement de test

```yaml
when@test:
    phil_delegated_accounts:
        store: memory
        acting_store: memory
```
