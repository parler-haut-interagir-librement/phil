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
