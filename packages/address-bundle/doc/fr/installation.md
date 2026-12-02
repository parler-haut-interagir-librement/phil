<!-- phil-dev source-sha256=cbc8505f3f325d9299fba7501bf641f6d2375ca068de6c8faa57a5a041529aea -->
# Installation

| Prérequis | Version | Pourquoi |
|---|---|---|
| PHP | 8.5 ou plus récent | Le plancher que déclare le bundle |
| `ext-intl` | toute version | La langue de la requête, `Locale` |
| `phil/address` | ^0.1@dev | Les adresses, les formats et les subdivisions |
| `symfony/form`, `symfony/options-resolver`, `symfony/intl` | ^8.2 | Le formulaire et son champ de pays |
| `symfony/validator` | ^8.2 | `ValidAddress` |
| `symfony/http-foundation` | ^8.2 | Le point de terminaison des formats |
| `symfony/translation-contracts` | ^3.8 | Libellés et messages traduits, lorsqu'un traducteur est présent ; la locale courante des filtres Twig, lue à partir du `LocaleSwitcher` |
| `symfony/dependency-injection`, `symfony/config` | ^8.2 | La classe du bundle et sa configuration |
| `doctrine/dbal`, `symfony/routing`, `twig/twig` | facultatif | Le type de colonne, la route du point de terminaison, les filtres |
| `symfony/translation` | ^8.2 | Le `LocaleSwitcher`, dont les filtres suivent la locale, et qui rend sa locale à la page après une sous-requête |

```sh
composer require phil/address-bundle
```

```php
// config/bundles.php
return [
    // ...
    Phil\AddressBundle\PhilAddressBundle::class => ['all' => true],
];
```

## Configuration

```yaml
phil_address:
    default_country: CA                         # the country of a new address; null asks for it
    format_url: /address-format/__COUNTRY__     # the endpoint the Stimulus controller reads; null leaves it out
```

```yaml
# config/routes/phil_address.yaml
phil_address:
    resource: '@PhilAddressBundle/config/routes.php'
    prefix: /address-format
```

Avec Symfony UX, le contrôleur Stimulus se trouve dans `assets/`, déclaré dans son `package.json`.
