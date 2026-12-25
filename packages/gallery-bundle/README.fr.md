<!-- phil-dev source-sha256=1964dadda8994742613c97a0742933c7dd90e97409e6f5e0dd2fb7882336f54d -->
# phil/gallery-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/gallery-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/gallery-bundle)

**Des galeries de photos sur la médiathèque : albums, albums intelligents, albums d'événement, partage, contributions.**

phil/gallery-bundle est un bundle Symfony.

Un album tient des photos de la médiathèque de phil/media-bundle, dans l'ordre que lui donnent ses éditeurs, chacune
avec sa légende et l'instant où elle a été prise. Un album intelligent n'en tient aucune à lui : sa règle rassemble les
photos qui ont chacune de ses étiquettes, sont dans une de ses catégories ou ont été prises pendant sa période, parmi
les albums que son visiteur verrait listés. Un album peut montrer un événement de phil/calendar-bundle, et prendre les
photos de ses participants.

Chaque album dit qui le voit : tout le monde, les membres connectés, ou ses seuls éditeurs ; un lien de partage l'ouvre
à qui tient son secret, et un nouveau lien révoque l'ancien. Les membres ajoutent des photos à un album qui leur est
ouvert ; chacune attend l'approbation d'un éditeur, ou la file de modération de phil/moderation-bundle, avant d'être
montrée. Rien n'est montré sans texte de remplacement, celui de la photo ou celui de son média. La médiathèque sert déjà
chaque image dépouillée de son EXIF et de sa position.

Les photos d'une page sont les `images` de la recette `Gallery` de phil/ux-kit-bundle ; son contrôleur Stimulus passe
d'une photo agrandie à la suivante par les flèches du clavier et par un glissement, et dit quelle photo est montrée.

## État

| Partie | État |
|---|---|
| `Album` et `Photo` : visibilité, événement, contributions, règle intelligente, couverture, secret de partage ; ordre, légende, texte de remplacement, instant de la prise | Implémenté et testé |
| `Galleries` : ce que font les éditeurs, de la création d'un album à son retrait | Implémenté et testé |
| `Contributions` : les photos des membres ou des participants d'un événement, retenues pour approbation, avec une borne par membre | Implémenté et testé |
| `GalleryPages` : les albums listés, ceux d'un événement, les photos d'un album, par son lien de partage aussi, et ce qui attend les éditeurs | Implémenté et testé |
| Albums intelligents par étiquette et catégorie de phil/taxonomy-bundle, et par date de prise | Implémenté et testé |
| Les participants d'un événement, tirés des présences de phil/calendar-bundle | Implémenté et testé |
| Contributions filtrées par phil/moderation-bundle, et les photos dans sa file | Implémenté et testé |
| `CaptureDate` : l'instant où une photo a été prise, tiré de son EXIF | Implémenté et testé |
| `GalleryMaintenance` : l'export et l'effacement d'un compte, joints aux demandes de `phil/privacy-bundle` | Implémenté et testé |
| Albums et photos gardés par Doctrine, ou en mémoire | Implémenté et testé |
| `gallery_images()` et le contrôleur Stimulus de la visionneuse | Implémenté et testé |
| Les liens de partage de phil/share-links, quand ce paquet sortira de son squelette | Prévu |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, et les paquets que demande chaque intégration. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Utilisation](doc/fr/usage.md) | Albums, photos, albums intelligents, contributions, liens de partage, et la page d'un album. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les étiquettes à compléter, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, sa cible de fuzz et son seuil de mutation. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\GalleryBundle\PhilGalleryBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_gallery.yaml
phil_gallery:
    editors: [photo-team]
```

```php
use Phil\GalleryBundle\Application\Galleries;
use Phil\GalleryBundle\Domain\Visibility;

$album = $galleries->create('photo-team', 'Summer camp', null, Visibility::Public);
$galleries->add($album->id(), 'photo-team', $mediaId, 'The lake at dawn');
```

```twig
<twig:Gallery id="album" label="{{ page.album.title }}" :lightbox="true" :images="gallery_images(page)" />
```

## Prérequis

PHP 8.5 ou plus récent avec `ext-mbstring` et `ext-sodium`, Symfony 8.2 ou plus récent, Doctrine ORM 3.8 et
phil/media-bundle.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
