<!-- phil-dev source-sha256=2c445d03c65b0c296d502744d790a64c40e491157b7874ead412af518d08776f -->
# Installation

```sh
composer require phil/currency-display
```

Le paquet exige PHP 8.5 ou une version plus récente, avec l'extension `intl`, qui écrit les montants et les dates et
trouve la devise d'une région, les extensions `dom` et `libxml`, qui lisent le XML de la Banque centrale européenne,
et l'extension `zip`, qui ouvre l'archive de son historique.

Les sources bancaires reçoivent un `Symfony\Contracts\HttpClient\HttpClientInterface`, comme celui de
`symfony/http-client` ; le cache reçoit un `Symfony\Contracts\Cache\CacheInterface`, comme un pool de
`symfony/cache`, et une horloge PSR-20, comme celle de `symfony/clock`.

## Dans une application Symfony

La recette Flex enregistre `Phil\CurrencyDisplay\PhilCurrencyDisplayBundle`, écrit
`config/packages/phil_currency_display.yaml` et importe la route du menu des devises à `POST /currency` :

```yaml
# config/routes/phil_currency_display.yaml
phil_currency_display:
    resource: '@PhilCurrencyDisplayBundle/config/routes.php'
    prefix: /currency
    trailing_slash_on_root: false
```

Le bundle se sert des services de FrameworkBundle — `http_client`, `cache.app`, `translator`, `request_stack` — et de
TwigBundle ; le traducteur doit être activé pour les phrases du filtre. Ses options sont dans
[Configuration](configuration.md).
