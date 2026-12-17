# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network: the store on SQLite in memory, the page on real
Twig, routing and translation. In the monorepo, Infection holds the package at 100 % of covered mutants.

## Testing code that uses the templates

Set the store in memory and save the templates the test needs through `TemplateStoreInterface`:

```yaml
# config/packages/test/phil_content_templates.yaml
phil_content_templates:
    store: memory
```

```php
$store = static::getContainer()->get(TemplateStoreInterface::class);
$store->save(Template::of('thanks', 'Thanks', Purpose::SupportReply, 'Thank you.'));
```

With Symfony's `MockClock` as the `clock` service, `{{ today }}` is fixed.
