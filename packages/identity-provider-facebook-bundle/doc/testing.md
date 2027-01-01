# Testing

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite runs without a kernel, a database or a network. `FacebookSignInTest` stands for Facebook with Symfony's
`MockHttpClient`: it checks every request sent, and answers with what each test chose. The host names are pinned, so
phil/safe-http resolves nothing and still applies its guard.

## The fuzz target

`tests/Fuzz/facebook-profile.php` reads JSON nobody wrote as what Facebook says of a person. It accepts only an
identity within its bounds, its address never verified, or `Refused`:

```sh
composer fuzz -- facebook-profile
```
