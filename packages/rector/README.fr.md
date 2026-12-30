<!-- phil-dev source-sha256=0d9fc1ac990d4a2476bba3134de1e4d7a9fd060d03ea93f7884885bc173a22bc -->
# phil/rector

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/rector/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/rector)

**Des règles Rector qui font passer une application d'une version d'un paquet PHIL à la suivante, appliquées seulement quand cette version est installée.**

Une ligne dans `rector.php`, et `vendor/bin/rector process` renomme dans votre code les classes, les méthodes et les
attributs qu'une nouvelle version a changés. Les règles d'une version que vous n'avez pas encore installée l'attendent.

## État

| Partie | État |
|---|---|
| `phil/ddd-bundle`, de la 0.2 à la 0.7 | Implémenté |
| Sept autres paquets, dont un renommage règle les ruptures | Implémenté |
| YAML, NEON, gabarits et migrations | Non couverts : voyez [ce qui reste à faire à la main](doc/fr/rules.md#ce-qui-reste-à-faire-à-la-main) |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, et les étapes d'une mise à niveau. |
| [Règles](doc/fr/rules.md) | Ce qui change pour chaque paquet, depuis quelle version, et ce qui reste à faire à la main. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, et comment lire leurs exemples. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require --dev phil/rector
```

```php
// rector.php
use Phil\Rector\PhilSetList;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([__DIR__.'/src', __DIR__.'/tests'])
    ->withImportNames()
    ->withSets([PhilSetList::COMPOSER_BASED]);
```

Mettez un paquet à jour, puis lancez `vendor/bin/rector process --dry-run`.

## Prérequis

PHP 8.5 ou une version plus récente, et Rector 2.9.2 ou une version plus récente, que l'application installe.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
