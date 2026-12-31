# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/delegated-accounts-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Security

- Refuses `phil/identity-provider-bundle` before 0.10.0-alpha, its latest security release, when installed; earlier
  versions are no longer accepted.

## 0.2.0-alpha - 2026-12-26

### Added

- `sign_in_right`: the right a delegation names for its actor to sign in through phil/identity-provider-bundle,
  `identity.sign-in` by default.

### Changed

- **Break.** Requires `phil/delegated-accounts` 0.2, which refuses a delegation without a right; `withheld_rights` holds
  `identity.sign-in` too by default. See [Upgrading](doc/upgrading.md#from-01-to-02).
- On MySQL and MariaDB, the identifiers of a new `phil_delegation` table take the `utf8mb4_bin` collation.

### Security

- **Break.** `AccountDelegations` allows an actor only when a delegation names the right to sign in, and no context: any
  delegation did, and whoever held one narrow right signed in, with a full session, as the account they act for on every
  site of the identity provider.
- Two accounts, or two delegations, whose identifiers differ only by case or accent stay apart on MySQL and MariaDB: a
  delegation of one held for the other.

- Refuses `phil/identity-provider-bundle` before 0.9.0-alpha, its latest security release, when installed; earlier
  versions are no longer accepted.

## 0.1.0-alpha - 2026-12-22

### Added

- `PhilDelegatedAccountsBundle` and its configuration `phil_delegated_accounts`: the stores, the DBAL connection and
  table names, the clock, the chain limit, the withheld rights, the source of minors, the lifetime of an acting chain
  and the identity provider; a table name, a withheld right or a lifetime that breaks its rule fails the container
  build.
- `DelegatedAccounts`, public, built from the configuration.
- `DbalDelegationStore`: the delegations in the table `phil_delegation`, ended and revoked ones kept, instants to the
  microsecond as integers, a row that breaks a rule of a delegation refused when read.
- `DbalActingStore`: the accounts each session acts for in the table `phil_delegation_session`, keyed by the SHA-256
  of the session id, each row dated for the purge.
- `DelegatedAccountsSchemaListener`: both tables in the schema the ORM generates, for `doctrine:migrations:diff`.
- The stores in memory, or the application's own, by `store` and `acting_store`.
- `AccountDelegations`: the `Delegations` port of `phil/identity-provider-bundle`, when it is installed, answered from
  the delegations; `identity_provider: false` leaves it out.
- `SwitchListeners`: every service implementing `SwitchListener`, tagged by autoconfiguration, told when a session
  switches.
- With `symfony/console`, `phil:delegated-accounts:purge-sessions`: the acting chains saved longer ago than
  `session_lifetime`, 30 days by default, forgotten.
- A Flex recipe that registers the bundle and keeps both stores on the default connection.
