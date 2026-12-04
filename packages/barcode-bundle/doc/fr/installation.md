<!-- phil-dev source-sha256=ff134c49ce8ac4f810f4c558efb0c7780229b2b4eed57e42c1725a61ad840c71 -->
# Installation

```sh
composer require phil/barcode-bundle
```

Avec Symfony Flex, la recette enregistre le bundle et écrit `config/packages/phil_barcode.yaml`. Sans elle, enregistrez
le bundle dans `config/bundles.php` :

```php
Phil\BarcodeBundle\PhilBarcodeBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente, Symfony 8.2 ou une version plus récente avec son Validator,
Twig 3.31.1 ou une version plus récente, et phil/barcode. Twig trouve le gabarit du bundle sous `@PhilBarcode` dès que
TwigBundle est enregistré.

## Le contrôleur Stimulus

Le contrôleur du champ de lecture est déclaré dans `assets/package.json` sous le nom `scanner`, de sorte que Symfony UX
l'enregistre sous le nom `phil--barcode-bundle--scanner`. Avec AssetMapper et symfony/stimulus-bundle, il est activé
dans `assets/controllers.json` à l'installation du paquet ; `@hotwired/stimulus` est sa seule dépendance de pair.
