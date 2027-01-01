# Testing

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite runs without a kernel, a database or a network. `tests/Fixture/FakeMicrosoft` stands for Microsoft: the
discovery document of each tenant, a key set with an RSA key made for the run, and a token endpoint that answers with
the ID token a test signed. The host names are pinned, so phil/safe-http resolves nothing and still applies its guard.

## The fuzz target

`tests/Fuzz/microsoft-claims.php` reads JSON nobody wrote as what Microsoft says of a person. It accepts only an
identity within its bounds, its address never verified, or `Refused`:

```sh
composer fuzz -- microsoft-claims
```
