# Installation

```sh
composer require phil/currency-display
```

The package needs PHP 8.5 or later, with the `intl` extension, which writes amounts and dates and finds the currency
of a region, the `dom` and `libxml` extensions, which read the European Central Bank's XML, and the `zip` extension,
which opens the archive of its history.

The bank sources take a `Symfony\Contracts\HttpClient\HttpClientInterface`, such as `symfony/http-client`; the cache
takes a `Symfony\Contracts\Cache\CacheInterface`, such as a pool of `symfony/cache`, and a PSR-20 clock, such as
`symfony/clock`.

## In a Symfony application

The Flex recipe registers `Phil\CurrencyDisplay\PhilCurrencyDisplayBundle`, writes
`config/packages/phil_currency_display.yaml` and imports the route of the currency menu at `POST /currency`:

```yaml
# config/routes/phil_currency_display.yaml
phil_currency_display:
    resource: '@PhilCurrencyDisplayBundle/config/routes.php'
    prefix: /currency
    trailing_slash_on_root: false
```

The bundle uses the services of FrameworkBundle — `http_client`, `cache.app`, `translator`, `request_stack` — and
TwigBundle; the translator must be enabled for the sentences of the filter. Its options are in
[Configuration](configuration.md).
