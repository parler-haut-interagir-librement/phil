# Testing

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite runs without a kernel, a database or a network. `XSignInTest` stands for X with Symfony's
`MockHttpClient`: it checks every request sent, and answers with what each test chose. The host names are pinned, so
phil/safe-http resolves nothing and still applies its guard.

## The fuzz target

`tests/Fuzz/x-profile.php` reads JSON nobody wrote as what X says of a person. It accepts only an identity within its
bounds, its address never verified, or `Refused`:

```sh
composer fuzz -- x-profile
```
