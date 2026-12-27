<!-- phil-dev source-sha256=2aaeb9cd419f2374d2fc05666626ebeffa12e3170615ff3949b66e23130b87d8 -->
# Curated lists bundle

**phil/curated-lists dans Symfony : les listes thématiques et leurs entrées gardées dans votre base par Doctrine DBAL,
contributions ouvertes selon le niveau de confiance, effacées avec le compte.**

Le bundle inscrit le service `CuratedLists` de
[phil/curated-lists](https://github.com/parler-haut-interagir-librement/curated-lists)
sur le magasin Doctrine DBAL de la librairie, dont les quatre tables s'ajoutent au schéma que génère l'ORM. Une liste
ouverte ne prend aucune contribution hors de ses curateurs tant que l'application ne l'ouvre pas : à tout membre, ou
aux membres dont le niveau de confiance ouvre un privilège de phil/trust-levels-bundle. Avec le présentateur de
l'application, les exports Markdown et OPML sont des services, et des pages permettent à un membre de tenir ses listes,
d'y mettre un élément depuis sa page et de voir quelles listes le contiennent. Les listes et contributions du membre
répondent à l'export et à l'effacement de phil/privacy-bundle.

## État

| Partie | État |
|---|---|
| `PhilCuratedListsBundle` et sa configuration `phil_curated_lists` | Implémenté et testé |
| `CuratedLists` sur le magasin Doctrine DBAL, ses tables dans le schéma de l'ORM | Implémenté et testé |
| Règles de contribution `curators_only`, `any_member`, `trust_privilege` | Implémenté et testé |
| `MarkdownExport` et `OpmlExport` sur le présentateur de l'application | Implémenté et testé |
| Export et effacement de phil/privacy-bundle | Implémenté et testé |
| Pages : listes, entrées, collaborateurs qui acceptent une invitation, « Ajouter à une liste », « Dans ces listes », exports en pièce jointe | Implémenté et testé |
| Fonctions Twig `curated_lists_containing()` et `curated_lists_public_of()` | Implémenté et testé |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation et tables. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Les pages](doc/fr/pages.md) | Les routes, « Ajouter à une liste », le nom des éléments et des membres. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle. |
| [Mise à niveau](UPGRADE.fr.md) | Ce qui change d'une version à l'autre, et ce qu'une application en fait. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\CuratedListsBundle\PhilCuratedListsBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_curated_lists.yaml
phil_curated_lists:
    contribution:
        policy: trust_privilege
        privilege: contribute_to_lists
    item_presenter: App\Lists\ItemPresenter
```

```php
$list = $curatedLists->create($owner, new ListDefinition('Games for two', '', Access::Open, ranked: true));
$curatedLists->add($member, $list->id, new ItemRef('game', $gameId), 'Short and sharp');
```

## Prérequis

PHP 8.5 ou plus récent, Symfony 8.2 ou plus récent et Doctrine DBAL 4.6 ou plus récent.

## Contribuer

Les contributions sont les bienvenues dans le monodépôt PHIL : lisez le [guide de contribution](CONTRIBUTING.fr.md) et
le [code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans une issue publique.

## Licence

MIT, © Philippe Gamache, faisant affaire sous le nom Le Gnome Archiviste ; un projet Parler Haut Interagir Librement.
Voir [LICENSE](LICENSE).
