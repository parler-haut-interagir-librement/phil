# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel: the session store, the check, the voter, the Twig functions
on the real templates and catalogs, the form's answer, the configuration and the recipe. In the monorepo, Infection
holds the package at 100 % of covered mutants, and the fuzz target `age-gate-bundle-target` reads any bytes as the page
the form comes back to.

The functional suite, under `tests/Functional`, boots a small application with FrameworkBundle, SecurityBundle and
TwigBundle: a page for everyone that starts no session, the form answered as a browser posts it, the answer that stands
for the visit, the voter, and a forged answer refused.

## Testing an application

A test answers the form as a visitor does, by posting a bracket with the form's token, or skips it by calling
`AgeDeclarations::declare()` within the request. Set the clock with `Symfony\Component\Clock\Clock::set()` to fix the
moment of the signal.
