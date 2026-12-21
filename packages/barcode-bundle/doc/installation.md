# Installation

```sh
composer require phil/barcode-bundle
```

With Symfony Flex, the recipe registers the bundle and writes `config/packages/phil_barcode.yaml`. Without it,
register the bundle in `config/bundles.php`:

```php
Phil\BarcodeBundle\PhilBarcodeBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2.2 or later with its Validator, Twig 3.32.1 or later, and phil/barcode.
Twig finds the bundle's template under `@PhilBarcode` once TwigBundle is registered.

## The Stimulus controller

The scanner field's controller is declared in `assets/package.json` as `scanner`, so that Symfony UX registers it as
`phil--barcode-bundle--scanner`. With AssetMapper and symfony/stimulus-bundle, it is enabled in
`assets/controllers.json` when the package is installed; `@hotwired/stimulus` is its only peer dependency.
