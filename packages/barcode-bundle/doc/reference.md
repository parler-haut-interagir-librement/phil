# Reference

Every class and service of the bundle.

| Class or service | Role |
|---|---|
| `PhilBarcodeBundle` | The bundle and its configuration, `phil_barcode`. |
| `Application\Barcodes`, service `phil_barcode.barcodes` | Draws a code as SVG with the configured options, each overridable, and reads a scan with the configured scanner. |
| `Infrastructure\Twig\BarcodeExtension`, service `phil_barcode.twig_extension` | `barcode()`, as a function and a filter, and `barcode_scanner()`. |
| `Infrastructure\Validator\Attribute\Gtin` and `GtinValidator` | A GTIN of the lengths allowed, with its check digit. |
| `Infrastructure\Validator\Attribute\Upc` and `UpcValidator` | A UPC-A, or a UPC-E when allowed, with its check digit. |
| `Infrastructure\Validator\Attribute\Code128` and `Code128Validator` | A text a Code 128 holds. |
| `Infrastructure\Validator\Attribute\Gs1` and `Gs1Validator` | GS1 elements, with the identifiers required. |
| `templates/scanner.html.twig` | The scanner field. |
| `assets/src/scanner_controller.js` | The Stimulus controller of the scanner field, `phil--barcode-bundle--scanner`. |
| `assets/src/scanner.js` | What the field does with a code: prefix, stand-in, formats, announcement. |
| `translations/validators.fr.php` | The French messages of the constraints. |
| `recipe/0.1` | The Flex recipe: the bundle registered and `config/packages/phil_barcode.yaml`. |
