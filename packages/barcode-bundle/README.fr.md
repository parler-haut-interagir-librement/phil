<!-- phil-dev source-sha256=8c9c6dc68be365631e55bb650603abd3b82f2a8d622b741127c43ceda1420595 -->
# phil/barcode-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/barcode-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/barcode-bundle)

**Des codes-barres dans une boutique Symfony : codes EAN, UPC, ISBN et GS1 dessinés dans Twig, contraintes GTIN, UPC,
Code 128 et GS1, et un champ de lecture alimenté par un lecteur à main ou par la caméra.**

phil/barcode-bundle intègre `phil/barcode` à Symfony. La bibliothèque seule convient à une application sans Symfony.

- `barcode()`, une fonction et un filtre Twig, dessine un code en SVG intégré dimensionné en millimètres, avec les
  tailles et les couleurs configurées, chacune pouvant être remplacée pour un code ;
- `barcode_scanner()` produit le rendu d'un champ accessible dans lequel un lecteur à main tape comme un clavier, avec
  un bouton de caméra là où l'API Barcode Detection du navigateur lit les codes, et une région dynamique qui annonce
  chaque code ; son contrôleur Stimulus émet un événement pour chaque code lu ;
- les contraintes `Gtin`, `Upc`, `Code128` et `Gs1` vérifient ce que reçoit un formulaire, avec leurs messages en
  anglais et en français ; la contrainte `Isbn` de Symfony vérifie un ISBN ;
- le service `Barcodes` dessine les codes et lit les saisies avec les réglages configurés du lecteur.

## État

| Partie | État |
|---|---|
| `PhilBarcodeBundle` et sa configuration `phil_barcode` | Implémenté et testé |
| `barcode()` et `barcode_scanner()` dans Twig, le service `Barcodes` | Implémenté et testé |
| Les contraintes `Gtin`, `Upc`, `Code128` et `Gs1`, et leurs messages français | Implémenté et testé |
| Le contrôleur Stimulus du champ de lecture | Implémenté et testé avec l'exécuteur de tests de Node |
| La recette Flex, dans `recipe/0.1` | Préparée |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation et le contrôleur Stimulus. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Twig](doc/fr/twig.md) | `barcode()` et ses options. |
| [Validation](doc/fr/validation.md) | Les contraintes, leurs options et leurs codes. |
| [Champ de lecture](doc/fr/scanner.md) | `barcode_scanner()`, son contrôleur, ses événements et son accessibilité. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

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

## Prérequis

PHP 8.5 ou une version plus récente, Symfony 8.2.2 ou une version plus récente avec son Validator, Twig 3.32.1 ou une
version plus récente, et phil/barcode. Le champ de lecture exige Stimulus, par Symfony UX et AssetMapper.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
