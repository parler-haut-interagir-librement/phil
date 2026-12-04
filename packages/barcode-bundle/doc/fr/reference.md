<!-- phil-dev source-sha256=10b88a6be86eaf479132d23b125d91ffdc0a0d2fb33adcc8d4bf578898a3088c -->
# Référence

Chaque classe et chaque service du bundle.

| Classe ou service | Rôle |
|---|---|
| `PhilBarcodeBundle` | Le bundle et sa configuration, `phil_barcode`. |
| `Application\Barcodes`, service `phil_barcode.barcodes` | Dessine un code en SVG avec les options configurées, chacune pouvant être remplacée, et lit une saisie avec le lecteur configuré. |
| `Infrastructure\Twig\BarcodeExtension`, service `phil_barcode.twig_extension` | `barcode()`, comme fonction et comme filtre, et `barcode_scanner()`. |
| `Infrastructure\Validator\Attribute\Gtin` et `GtinValidator` | Un GTIN des longueurs permises, avec son chiffre de contrôle. |
| `Infrastructure\Validator\Attribute\Upc` et `UpcValidator` | Un UPC-A, ou un UPC-E quand il est permis, avec son chiffre de contrôle. |
| `Infrastructure\Validator\Attribute\Code128` et `Code128Validator` | Un texte que contient un Code 128. |
| `Infrastructure\Validator\Attribute\Gs1` et `Gs1Validator` | Des éléments GS1, avec les identifiants exigés. |
| `templates/scanner.html.twig` | Le champ de lecture. |
| `assets/src/scanner_controller.js` | Le contrôleur Stimulus du champ de lecture, `phil--barcode-bundle--scanner`. |
| `assets/src/scanner.js` | Ce que fait le champ d'un code : préfixe, substitut, formats, annonce. |
| `translations/validators.fr.php` | Les messages français des contraintes. |
| `recipe/0.1` | La recette Flex : le bundle enregistré et `config/packages/phil_barcode.yaml`. |
