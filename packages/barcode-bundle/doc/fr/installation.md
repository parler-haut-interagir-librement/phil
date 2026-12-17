<!-- phil-dev source-sha256=91b281a98018a8a05394c8b1db7c8b50711eb5f79d459b777a2a7811d498eac0 -->
# Installation

```sh
composer require phil/barcode-bundle
```

Avec Symfony Flex, la recette enregistre le bundle et écrit `config/packages/phil_barcode.yaml`. Sans elle, enregistrez
le bundle dans `config/bundles.php` :

```php
Phil\BarcodeBundle\PhilBarcodeBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente, Symfony 8.2.2 ou une version plus récente avec son Validator,
Twig 3.31.1 ou une version plus récente, et phil/barcode. Twig trouve le gabarit du bundle sous `@PhilBarcode` dès que
TwigBundle est enregistré.

## Le contrôleur Stimulus

Le contrôleur du champ de lecture est déclaré dans `assets/package.json` sous le nom `scanner`, de sorte que Symfony UX
l'enregistre sous le nom `phil--barcode-bundle--scanner`. Avec AssetMapper et symfony/stimulus-bundle, il est activé
dans `assets/controllers.json` à l'installation du paquet ; `@hotwired/stimulus` est sa seule dépendance de pair.
