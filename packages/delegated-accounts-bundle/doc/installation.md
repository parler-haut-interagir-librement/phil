# Installation

## Requirements

- PHP 8.5 or later.
- Symfony 8.2, Doctrine DBAL 4.6 and DoctrineBundle for the stores in the database.
- `doctrine/orm`, to add the tables to the schema it generates; without it, create them from
  `DbalDelegationStore::configureSchema()` and `DbalActingStore::configureSchema()` in a migration.
- `symfony/console`, for `phil:delegated-accounts:purge-sessions`.
- `phil/identity-provider-bundle`, optional, for the `act` claim of its tokens.

## Installing

```sh
composer require phil/delegated-accounts-bundle
```

The Flex recipe registers `PhilDelegatedAccountsBundle` and copies `config/packages/phil_delegated_accounts.yaml`,
which keeps both stores on the default DBAL connection. Without Flex, add the bundle to `config/bundles.php`:

```php
return [
    // ...
    Phil\DelegatedAccountsBundle\PhilDelegatedAccountsBundle::class => ['all' => true],
];
```

## The tables

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

The migration creates `phil_delegation`, one row per delegation, and `phil_delegation_session`, one row per session
that acts for another account. Rename them under `dbal`.

## Guardians

A guardian's delegation holds only while the application says the subject is a minor. Name a service implementing
`Phil\DelegatedAccounts\Contract\Minors` in `minors`; without it, no guardian's delegation holds. See
[Extension points](extension-points.md).

## The identity provider

With phil/identity-provider-bundle installed, the bundle aliases its `Delegations` port to `AccountDelegations`. Keep
`chain_limit` equal to its `oidc.actor_chain_limit`, 1 by default in both.

A token names who acts, not what they may do: the site that receives it opens an ordinary session of the account acted
for. So a delegation opens one only when it names the right `identity.sign-in` and no context. That right is withheld:
grant it with `allowWithheldRights: true`, to those who may do elsewhere all that the account may. Without it, the
client gets `access_denied`; the person switches back to sign in for themself.

## The purge

Run `phil:delegated-accounts:purge-sessions` once a day, from cron or the Scheduler: it forgets the chains of sessions
older than `session_lifetime`.
