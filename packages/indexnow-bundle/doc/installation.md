# Installation

```sh
composer require phil/indexnow-bundle symfony/http-client
```

Symfony Flex applies the recipe: it registers the bundle, writes `config/packages/phil_indexnow.yaml` and
`config/routes/phil_indexnow.yaml`, and adds `INDEXNOW_KEY` to `.env`. The bundle submits in production only: the
recipe turns it off in `dev` and `test`. Without Flex, register the bundle in `config/bundles.php`:

```php
Phil\IndexnowBundle\PhilIndexnowBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2.2 or later, and an HTTP client, such as `symfony/http-client`, as the
service `http_client`.

## The key

Each site has its own key, 8 to 128 letters, digits or hyphens. Anyone may read it in its file, but it lives in the
secrets, so that a copy of the code does not submit for the site:

```sh
php -r 'echo bin2hex(random_bytes(16)), PHP_EOL;'
php bin/console secrets:set INDEXNOW_KEY --env=prod
```

## The route of the key file

The route `phil_indexnow_key_file` serves `/{key}.txt` at the root of the site, at a low priority: a text file the
application serves itself, such as `/llms-full.txt`, keeps its route. A key whose file lives in a folder,
given by `key_location`, vouches only for the addresses under that folder; import the route a second time under it:

```yaml
# config/routes/phil_indexnow.yaml
phil_indexnow:
    resource: '@PhilIndexnowBundle/config/routes.php'

phil_indexnow_guide:
    resource: '@PhilIndexnowBundle/config/routes.php'
    prefix: /guide
    name_prefix: guide_
```
