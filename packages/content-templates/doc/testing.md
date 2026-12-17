# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network, on the in-memory store. In the
monorepo, Infection holds the package at 100 % of covered mutants.

Three fuzz targets, run by `phil-dev fuzz`, read any bytes: `template-body` builds a template from them and fills it,
checking that a value never comes out unescaped and that the text stays within its bound; `ujo-body` does the same with
a UJO template, checking too that the filled document is JSON whose blocks are named once each; `markdown-sections`
previews and replaces a section, checking that the heading and the new content are kept.

## Testing code that uses templates

Build the library on `InMemoryTemplateStore` and a renderer on Symfony's `MockClock`, so `{{ today }}` is fixed:

```php
$library = new TemplateLibrary(
    new InMemoryTemplateStore(Template::of('thanks', 'Thanks', Purpose::SupportReply, 'Thank you, {{ author.name }}.')),
    new TemplateRenderer(new MockClock('2026-12-04 10:00:00')),
);

self::assertSame('Thank you, Ana.', $library->use('thanks', Purpose::SupportReply, null, [], Context::of(['author.name' => 'Ana']))->text);
```
