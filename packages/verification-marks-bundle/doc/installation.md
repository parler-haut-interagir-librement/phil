# Installation

```sh
composer require phil/verification-marks-bundle
```

The Flex recipe registers the bundle, writes `config/packages/phil_verification_marks.yaml` and
`config/routes/phil_verification_marks.yaml`. Without Flex, register the bundle in `config/bundles.php`:

```php
Phil\VerificationMarksBundle\PhilVerificationMarksBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2.2 or later, Twig 3.32.1 or later and Doctrine DBAL 4.6 or later.

## The profile address

A site is confirmed when its page links back, with `rel="me"`, to the member's profile on the application. The bundle
learns that address from the route of the profile page, given the member's identifier, or from a service implementing
`ProfileAddressesInterface`:

```yaml
phil_verification_marks:
    profile:
        route: app_profile          # its parameter "id" takes the identifier
```

The address is absolute: the router needs the application's host, which a request gives, and which a command or a
worker takes from `framework.router.default_uri`. Without a profile address the pages offer no site to confirm.

## The tables

The marks live in the table `phil_verification_marks` and the domain challenges in `phil_verification_challenges`, on
the configured Doctrine connection. With doctrine/orm installed, the bundle adds them to the schema the ORM generates,
so that the next migration creates them:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Without the ORM, create them from `VerificationMarksTables::configure()`; [Storage](storage.md) describes their columns.

## The routes

```yaml
# config/routes/phil_verification_marks.yaml
phil_verification_marks:
    resource: '@PhilVerificationMarksBundle/config/routes.php'
    prefix: /verification
```

The pages need symfony/security-bundle with a firewall, and `framework.csrf_protection`; without either, the container
refuses to build and says so.

## The reads

The sites and the files of the domains are read through phil/safe-http on the application's `http_client`, or a native
client when there is none: private, loopback and reserved addresses are refused, before the request and on every
redirect. Give the reads a User-Agent that names the site and a way to reach whoever runs it, in `http.user_agent`.

The TXT records are read through `dns_get_record()`, the system resolver. An application that reads them otherwise —
DNS over HTTPS, a resolver of its own — gives a service implementing `TxtRecordsInterface` in `dns.resolver`.

## The rechecks

A link or a domain is checked again a period after its last check. Turn the schedule on and consume it:

```sh
bin/console messenger:consume scheduler_phil_verification_marks
```

Or run `bin/console phil:verification-marks:recheck` from a cron job. [Proofs](proofs.md) explains a round.
