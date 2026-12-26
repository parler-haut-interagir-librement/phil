# phil/podcast-bundle

[![OpenSSF
Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/podcast-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/podcast-bundle)

**A podcast on your site: episodes, iTunes and Podcasting 2.0 feeds, chapters, transcripts, private feeds for
subscribers, and downloads counted without an IP.**

phil/podcast-bundle is a Symfony bundle that publishes one or several podcasts from your own site. Each has a feed the
directories read, with the iTunes and the Podcasting 2.0 tags: the people, the support pages, the chapters and the
transcripts. Its pages have the player of the browser, the chapters and the text, and need no JavaScript.

An episode is for everyone or for the **subscribers**. One for the subscribers is hidden from everyone else, down to its
title, its chapters and its transcripts; the subscribers hear it on the site, or in their podcast application through a
**private feed** that is revoked alone.

The downloads are counted in the manner of the guidelines of the IAB, **without keeping an address**.

## Status

| Part | State |
|---|---|
| Podcasts and episodes, drafts, publication at a date to come | Implemented and tested |
| Audio kept on the site, sent by parts, or linked elsewhere | Implemented and tested |
| Feed with the iTunes and the Podcasting 2.0 tags | Implemented and tested |
| Chapters and transcripts on `phil/timed-text` | Implemented and tested |
| Episodes for the subscribers, private feeds on `phil/access-links` | Implemented and tested |
| Downloads counted with `phil/ip-anonymizer` | Implemented and tested |
| Pages of a podcast and of an episode, drawn with the PHIL UX kit, in English and French | Implemented and tested |
| Export and erasure with `phil/privacy-bundle` | Implemented and tested |
| Importing a podcast from another host, moving one elsewhere | Implemented and tested |
| Checking a feed before it goes to the directories | Implemented and tested |
| The Flex recipe: the bundle, its routes and its configuration | Implemented and tested |
| Administration pages | Not here: the services are called from yours |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the tables, the routes and the daily command. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Podcasts and episodes](doc/episodes.md) | Creating, publishing, the audio, the chapters, the transcripts and the pages. |
| [The feed](doc/feeds.md) | Every tag, and where it comes from. |
| [Moving a podcast](doc/moving.md) | Importing one from another host, and leaving for another. |
| [Subscribers](doc/subscribers.md) | Who hears the episodes for the subscribers, and the private feeds. |
| [The downloads](doc/downloads.md) | What counts, what is kept, and for how long. |
| [Extension points](doc/extension-points.md) | The ports, the events, the templates. |
| [Testing](doc/testing.md) | The bundle's tests, and the servers its integration tests read. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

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

## Requirements

PHP 8.5 or later with `ext-dom`, `ext-fileinfo`, `ext-filter`, `ext-libxml`, `ext-mbstring` and `ext-xmlwriter`,
Symfony 8.2 or later, and Doctrine ORM 3.8 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE).
