# Installation

```sh
composer require phil/guardian-consent-bundle
```

The package needs PHP 8.5 or later and Symfony 8.2 or later, with Doctrine ORM 3.8 and DoctrineBundle, Mailer, Twig
and the CSRF protection of Symfony Security (`framework.csrf_protection`), all of which a Symfony web application has.

## The bundle

Register the bundle in `config/bundles.php`, after DoctrineBundle:

```php
Phil\GuardianConsentBundle\PhilGuardianConsentBundle::class => ['all' => true],
```

The bundle maps its three models on the default entity manager by itself: nothing to add under `doctrine.orm`.

## The keys

Two secrets, of at least 32 bytes each, read from the environment or the secrets vault, never from a committed file:

```sh
php bin/console secrets:set GUARDIAN_CONSENT_TOKEN_KEY --random=48
php bin/console secrets:set GUARDIAN_CONSENT_GUARDIAN_KEY --random=48
```

- `token_keys` hash the tokens of the confirmation links. A new key goes first; the former ones follow, up to seven,
  so that the links already sent still open until they expire.
- `guardian_key` names a guardian from their address. It is never changed: a new key makes every guardian a new
  one, who may no longer withdraw what they granted before.

## The routes

```yaml
# config/routes/phil_guardian_consent.yaml
phil_guardian_consent:
    resource: '@PhilGuardianConsentBundle/config/routes.php'
    prefix: /guardian-consent
```

## The firewall

The member's pages, `/request` and `/handover`, need a member signed in; the guardian's page, `/confirm/{token}`, is
reached without an account:

```yaml
# config/packages/security.yaml
security:
    access_control:
        - { path: ^/guardian-consent/(request|handover), roles: ROLE_USER }
```

## The tables

The three tables, `phil_guardian_consent_minor`, `phil_guardian_consent_request` and `phil_guardian_consent_proof`,
come from the ORM's schema: a migration creates them.

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

### Collation of the keys

On MySQL and MariaDB, whose default collations fold case and accents, `member_id` and `guardian_id` take `utf8mb4_bin`,
set on the mapping by `BinaryKeysListener`: the age and the consents of `Ann` are never those of `ann`. PostgreSQL and
SQLite compare these identifiers byte by byte already.

### Upgrading from 0.2

The table `phil_guardian_consent_minor` gains `handover_tried_at`, empty: `doctrine:migrations:diff` writes the
migration, to run before the new code. A `Notifier` or a `MinorStore` of the application's own follows the contracts of
`phil/guardian-consent` 0.2.

If a date of birth was corrected after a member had confirmed their choices, registering them again forgets the
handover made too young. To repair every record at once instead, run this once:

```sql
-- MySQL and MariaDB
UPDATE phil_guardian_consent_minor SET handover_noticed_at = NULL, handed_over_at = NULL
WHERE DATE_FORMAT(handed_over_at, '%Y-%m-%d') < consent_age_on;
-- PostgreSQL
UPDATE phil_guardian_consent_minor SET handover_noticed_at = NULL, handed_over_at = NULL
WHERE TO_CHAR(handed_over_at, 'YYYY-MM-DD') < consent_age_on;
```

The database compares in UTC. East of Greenwich, a choice made in the first hours of the right day may be asked again,
which harms nothing; west of it, a choice made the evening before may escape the statement.

An email template of your own needs the changes of [Pages and messages](pages.md#the-emails).

### Upgrading from 0.1

Until 0.2, these columns kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings them to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL
8.4 and MariaDB 11.8. The server rewrites the tables and holds the writes meanwhile: choose a quiet moment for a large
one. Every row is kept. On PostgreSQL and SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** Registering `ann` when `Ann` was registered replaced
the date `Ann` reaches the age of consent with that of `ann`, and added no row: `ann` has none, and is to be registered
again, with the date of `Ann` checked. The consents of one were those of the other. An erasure made for one of the two
also removed the age and the proofs of the other, which cannot be undone from the tables.

## The sweep

Run the sweep once a day, from cron or Symfony Scheduler: it erases the requests left unanswered past their
retention and tells the members who reached the age of consent. A notice that fails is tried again by the next run, and
so is the notice of a member without an address; when one failed, the command names the member and the class of the
error, and ends in failure, for the scheduler to show it.

```sh
php bin/console phil:guardian-consent:sweep
```
