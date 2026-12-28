# Installation

```sh
composer require phil/membership-bundle
```

Then register the bundle in `config/bundles.php`, after DoctrineBundle:

```php
Phil\MembershipBundle\PhilMembershipBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2 or later and the Doctrine ORM 3.8 or later. Without DoctrineBundle the
bundle registers no service: an application storing memberships otherwise declares them itself, with its own
`MembershipRepository`.

## The tables

With DoctrineBundle, the bundle maps its domain models — `phil_membership`, `phil_membership_attached` and
`phil_membership_use` — and Doctrine Migrations generates them with the application's own:

```sh
bin/console doctrine:migrations:diff
```

### Collation of the keys

On MySQL and MariaDB, whose default collations fold case and accents, the members, the beneficiaries, the reference of a
source and that of a use take `utf8mb4_bin`, set on the mapping by `BinaryKeysListener`: `ann` never holds the
membership of `Ann`, and the order `a-1` is not the order `A-1`. PostgreSQL and SQLite compare these identifiers byte by
byte already.

### Upgrading from 0.1

Until 0.2, these columns kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings them to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL
8.4 and MariaDB 11.8. The server rewrites the tables and holds the writes meanwhile: choose a quiet moment for a large
one. Every row is kept. On PostgreSQL and SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** When `Ann` held a membership, `ann` was in good
standing with it, and the export of one gave the memberships of the other. A renewal or a cancellation for the order
`a-1` also reached the memberships of `A-1`: check the memberships whose references differ by case. The list of the
members in good standing gave one of the two only.

`utf8mb4_bin` ignores the spaces that end a text. The bundle compares the members and the references of the sources with
their length, so that `ann` followed by a space never has what is of `ann`; a membership attaches one of the two, and
counts one of two uses whose references differ so. If the tables already hold both, the migration stops on `Duplicate
entry` without losing a row; find them before it, delete those with the spaces, then run it again:

```sql
SELECT membership_id, RTRIM(member) FROM phil_membership_attached
GROUP BY membership_id, BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
SELECT membership_id, RTRIM(usage_ref) FROM phil_membership_use
GROUP BY membership_id, BINARY RTRIM(usage_ref), RTRIM(usage_ref) HAVING COUNT(*) > 1;
```

## The member card's address

The address a member card's QR code opens is imported under the prefix the application chooses:

```yaml
# config/routes/phil_membership.yaml
phil_membership:
    resource: '@PhilMembershipBundle/config/routes.php'
    prefix: /membership
```

The QR code itself is drawn by the application, with phil/qr-code-bundle for instance:

```twig
{{ qr_code(url('phil_membership_card', {code: membership.cardCode})) }}
```

## Optional packages

| Package | What it adds |
|---|---|
| phil/commerce-subscription-bundle | Required: its events grant and extend the memberships its offers pay. |
| symfony/console | The command `phil:membership:remind-renewals`. |
| phil/privacy-bundle | The memberships in a member's access request. |
