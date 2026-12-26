<!-- phil-dev source-sha256=8848d46a3ff912eea3c3f203e4ecc1402c17f29a38e13f7c28d677daac2dd1ff -->
# phil/podcast-bundle

[![OpenSSF
Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/podcast-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/podcast-bundle)

**Un balado sur votre site : épisodes, fils iTunes et Podcasting 2.0, chapitres, transcriptions, fils privés pour les
abonnés, et téléchargements comptés sans IP.**

phil/podcast-bundle est un bundle Symfony qui publie un ou plusieurs balados de votre propre site. Chacun a un fil que
lisent les répertoires, avec les balises d'iTunes et de Podcasting 2.0 : les personnes, les pages de soutien, les
chapitres et les transcriptions. Ses pages ont le lecteur du navigateur, les chapitres et le texte, et n'ont pas besoin
de JavaScript.

Un épisode est destiné à tous ou aux **abonnés**. Un épisode réservé aux abonnés est caché à toute autre personne,
jusqu'à son titre, ses chapitres et ses transcriptions ; les abonnés l'écoutent sur le site, ou dans leur application de
balados par un **fil privé** qui se révoque seul.

Les téléchargements sont comptés à la manière des lignes directrices de l'IAB, **sans garder d'adresse**.

## État

| Partie | État |
|---|---|
| Balados et épisodes, brouillons, publication à une date à venir | Fait et testé |
| Audio gardé sur le site, envoyé par parties, ou lié ailleurs | Fait et testé |
| Fil avec les balises d'iTunes et de Podcasting 2.0 | Fait et testé |
| Chapitres et transcriptions sur `phil/timed-text` | Fait et testé |
| Épisodes réservés aux abonnés, fils privés sur `phil/access-links` | Fait et testé |
| Téléchargements comptés avec `phil/ip-anonymizer` | Fait et testé |
| Pages d'un balado et d'un épisode, dessinées avec le kit PHIL UX, en anglais et en français | Fait et testé |
| Export et effacement avec `phil/privacy-bundle` | Fait et testé |
| Importer un balado d'un autre hébergeur, en déménager un ailleurs | Fait et testé |
| Vérifier un fil avant de le donner aux répertoires | Fait et testé |
| La recette Flex : le bundle, ses routes et sa configuration | Fait et testé |
| Pages d'administration | Pas ici : les services s'appellent des vôtres |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, les tables, les routes et la commande quotidienne. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Balados et épisodes](doc/fr/episodes.md) | Créer, publier, l'audio, les chapitres, les transcriptions et les pages. |
| [Le fil](doc/fr/feeds.md) | Chaque balise, et sa source. |
| [Déménager un balado](doc/fr/moving.md) | En importer un d'un autre hébergeur, et partir vers un autre. |
| [Abonnés](doc/fr/subscribers.md) | Qui entend les épisodes réservés aux abonnés, et les fils privés. |
| [Les téléchargements](doc/fr/downloads.md) | Ce qui compte, ce qui est gardé, et combien de temps. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports, les événements, les gabarits. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et les serveurs que lisent ses tests d'intégration. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\UxKitBundle\PhilUxKitBundle::class => ['all' => true],
Phil\PodcastBundle\PhilPodcastBundle::class => ['all' => true],
```

```yaml
# config/routes/phil_podcast.yaml
phil_podcast:
    resource: '@PhilPodcastBundle/config/routes.php'
    prefix: /podcasts
```

```php
use Phil\PodcastBundle\Application\EpisodeAudio;
use Phil\PodcastBundle\Application\Episodes;
use Phil\PodcastBundle\Application\Podcasts;
use Phil\PodcastBundle\Domain\ValueObject\Category;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;
use Phil\PodcastBundle\Domain\ValueObject\ShowDetails;

$podcast = $podcasts->create('dice-and-tales', new ShowDetails(
    'Dice and Tales',
    'Two friends talk about the games they play.',
    'en-CA',
    'Ana Lopes',
    'https://example.org/images/dice-and-tales.jpg',
    [new Category('Leisure', 'Games')],
));
$episode = $episodes->add($podcast->id, 'the-first-campaign', new EpisodeDetails('The first campaign'));
$audio->keep($episode->id, '/tmp/first.mp3', duration: 2_712_000);
$episodes->publish($episode->id); // in /podcasts/dice-and-tales/feed.xml
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-dom`, `ext-fileinfo`, `ext-filter`, `ext-libxml`, `ext-mbstring` et
`ext-xmlwriter`, Symfony 8.2 ou une version plus récente, et Doctrine ORM 3.8 ou une version plus récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
