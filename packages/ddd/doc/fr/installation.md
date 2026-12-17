<!-- phil-dev source-sha256=b675befff42b8caa40f76600a0453baf1123eacd1d05487979d6aebc5ef7baf3 -->
# Installation

## Prérequis

- PHP 8.5 ou plus récent
- `symfony/uid` 8.2 ou plus récent
- `phpstan/phpstan` 2.3 ou plus récent, seulement pour charger les règles

## Installer

```bash
composer require phil/ddd
```

La bibliothèque n'enregistre rien : ses classes se chargent quand le code les nomme. Une application Symfony qui veut
les bus sur Messenger installe [phil/ddd-bundle](https://github.com/parler-haut-interagir-librement/ddd-bundle), qui
exige phil/ddd.

## Charger l'extension PHPStan

Avec `phpstan/extension-installer`, rien à faire : phil/ddd déclare `extension.neon` dans son `composer.json`.
Sinon, incluez-la :

```neon
# phpstan.neon
includes:
    - vendor/phil/ddd/extension.neon
```
