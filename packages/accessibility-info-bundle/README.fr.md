<!-- phil-dev source-sha256=af5377134b7275f4c068f6647f18c15fcb643503b37fe5d34f675a6f599663a3 -->
# phil/accessibility-info-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/accessibility-info-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/accessibility-info-bundle)

**phil/accessibility-info dans Symfony : la page publique d'accessibilité d'un lieu ou d'un événement, les manques
montrés à ses organisateurs, et les besoins d'accès déclarés par les participants, scellés et lus par les seuls
organisateurs.**

phil/accessibility-info-bundle intègre `phil/accessibility-info` à Symfony. La bibliothèque seule convient à une
application sans Symfony.

## État

| Partie | État |
|---|---|
| `PhilAccessibilityInfoBundle` et sa configuration `phil_accessibility_info` | Implémenté et testé |
| La page publique, en anglais et en français, avec sa description schema.org | Implémenté et testé |
| La page des organisateurs : les manques, chacun avec son paragraphe de CAN-ASC-5.2.1, et les besoins déclarés mis en regard des offres | Implémenté et testé |
| Les besoins d'accès des participants, scellés par Symfony KeyManagement | Implémenté et testé |
| Les tables, par Doctrine DBAL, ajoutées au schéma de la connexion | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Utilisation](doc/fr/usage.md) | Publier les renseignements, la page des organisateurs, les besoins d'accès des participants. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les étiquettes à compléter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et les serveurs que lisent ses tests d'intégration. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\AccessibilityInfoBundle\PhilAccessibilityInfoBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_accessibility_info.yaml
phil_accessibility_info: ~
```

```yaml
# config/routes/phil_accessibility_info.yaml
phil_accessibility_info:
    resource: '@PhilAccessibilityInfoBundle/config/routes.php'
```

```php
$infos->save(InfoKey::of('salon-2026'), $info); // servi à /infos-accessibilite/salon-2026
```

## Prérequis

PHP 8.5 ou une version plus récente, et Symfony 8.2 ou une version plus récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
