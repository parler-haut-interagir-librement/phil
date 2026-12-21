# phil/barcode-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/barcode-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/barcode-bundle)

**Barcodes in a Symfony shop: EAN, UPC, ISBN and GS1 codes drawn in Twig, GTIN, UPC, Code 128 and GS1 constraints,
and a scanner field fed by a handheld scanner or the camera.**

phil/barcode-bundle integrates `phil/barcode` with Symfony. The library alone suits an application without Symfony.

- `barcode()`, a Twig function and filter, draws a code as inline SVG sized in millimetres, with the configured sizes
  and colours, each overridable for one code;
- `barcode_scanner()` renders an accessible field that a handheld scanner types into as a keyboard, with a camera
  button where the browser's Barcode Detection API reads codes, and a live region that announces each code; its
  Stimulus controller dispatches every code read;
- the constraints `Gtin`, `Upc`, `Code128` and `Gs1` check what a form receives, with their messages in English and in
  French; Symfony's own `Isbn` checks an ISBN;
- the `Barcodes` service draws codes and reads scans with the configured scanner settings.

## Status

| Part | State |
|---|---|
| `PhilBarcodeBundle` and its configuration `phil_barcode` | Implemented and tested |
| `barcode()` and `barcode_scanner()` in Twig, the `Barcodes` service | Implemented and tested |
| The constraints `Gtin`, `Upc`, `Code128` and `Gs1`, and their French messages | Implemented and tested |
| The Stimulus controller of the scanner field | Implemented and tested under Node's test runner |
| The Flex recipe, in `recipe/0.1` | Prepared |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, and the Stimulus controller. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Twig](doc/twig.md) | `barcode()` and its options. |
| [Validation](doc/validation.md) | The constraints, their options and their codes. |
| [Scanner field](doc/scanner.md) | `barcode_scanner()`, its controller, its events and its accessibility. |
| [Extension points](doc/extension-points.md) | The services to replace, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\BarcodeBundle\PhilBarcodeBundle::class => ['all' => true],
```

```twig
{{ barcode(product.gtin) }}
{{ barcode_scanner('code', {label: 'Scan an article'|trans, submit: true}) }}
```

```php
use Phil\BarcodeBundle\Infrastructure\Validator\Attribute\Gtin;

final class Product
{
    #[Gtin]
    public string $gtin = '';
}
```

## Requirements

PHP 8.5 or later, Symfony 8.2.2 or later with its Validator, Twig 3.32.1 or later, and phil/barcode. The scanner field
needs Stimulus, through Symfony UX and AssetMapper.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
