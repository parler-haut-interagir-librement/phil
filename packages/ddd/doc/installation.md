# Installation

## Requirements

- PHP 8.5 or later
- `symfony/uid` 8.2 or later
- `phpstan/phpstan` 2.3 or later, only to load the rules

## Installing

```bash
composer require phil/ddd
```

The library registers nothing: its classes are loaded when the code names them. A Symfony application that wants the
buses on Messenger installs [phil/ddd-bundle](https://github.com/parler-haut-interagir-librement/ddd-bundle), which
requires phil/ddd.

## Loading the PHPStan extension

With `phpstan/extension-installer`, nothing to do: phil/ddd declares `extension.neon` in its `composer.json`.
Otherwise, include it:

```neon
# phpstan.neon
includes:
    - vendor/phil/ddd/extension.neon
```
