# Installation

```sh
composer require phil/content-templates
```

The package needs PHP 8.5 or later with `ext-mbstring`, and `psr/clock`.

## Building the services

`TemplateRenderer` fills a template; it takes a PSR-20 clock, which writes `{{ today }}` and `{{ now }}`.
`TemplateLibrary` offers the templates of a store where content is written, and fills the one picked with the renderer.

```php
$renderer = new TemplateRenderer($clock);
$library = new TemplateLibrary($store, $renderer);
```

`InMemoryTemplateStore` keeps templates in memory: for tests, scripts, and templates the application writes in its
code. An application that lets people edit templates implements `Contract\TemplateStoreInterface` on its database. Both
services keep nothing between calls, so one instance of each serves every request of a worker.
