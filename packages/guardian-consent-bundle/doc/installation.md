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

## The sweep

Run the sweep once a day, from cron or Symfony Scheduler: it erases the requests left unanswered past their
retention and tells the members who reached the age of consent.

```sh
php bin/console phil:guardian-consent:sweep
```
