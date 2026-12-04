# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Draw codes or read scans in a service | Inject `Phil\BarcodeBundle\Application\Barcodes`, the alias of `phil_barcode.barcodes` |
| Replace how codes are drawn or scans read | Decorate or replace the service `phil_barcode.barcodes` |
| Render the scanner field another way | Override the template `@PhilBarcode/scanner.html.twig` in `templates/bundles/PhilBarcodeBundle/scanner.html.twig`, keeping the controller's targets and values |
| React to a code read in the browser | Listen to `phil--barcode-bundle--scanner:scanned` and `phil--barcode-bundle--scanner:failed` |
| Check a code in a form | Use the constraints `Gtin`, `Upc`, `Code128` and `Gs1`, and Symfony's `Isbn` |

The services are stateless: they hold only the configuration, the same for every request of a long-running worker.
