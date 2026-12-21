# Installation

```sh
composer require phil/age-gate-bundle
```

The Flex recipe registers the bundle, writes `config/packages/phil_age_gate.yaml` and
`config/routes/phil_age_gate.yaml`. Without Flex, register the bundle in `config/bundles.php`:

```php
Phil\AgeGateBundle\PhilAgeGateBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2.2 or later and Twig 3.32.1 or later. The answer lives in the session:
enable `framework.session`. The form is translated: enable `framework.translator`.

## The route

```yaml
# config/routes/phil_age_gate.yaml
phil_age_gate:
    resource: '@PhilAgeGateBundle/config/routes.php'
    prefix: /age
```

The form posts to it, and needs `framework.csrf_protection`; without it, the container refuses to build unless
`phil_age_gate.form` is `false`.

## The voter

With symfony/security-bundle, `is_granted('PHIL_AGE_GATE', …)` asks the bundle's voter, on any page a firewall covers;
the visitor need not sign in. Without Security, the Twig function `phil_age_gate()` decides alone.

## The session

The bundle reads the session only when the visitor already has one: a page for everyone starts none, and stays
cacheable. The form starts it, for its CSRF token. The answer then lasts as long as the session, and ends with it,
sign-out included.
