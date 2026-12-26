# Installation

```sh
composer require phil/podcast-bundle
```

The Flex recipe registers the bundle and writes `config/packages/phil_podcast.yaml` and
`config/routes/phil_podcast.yaml`. Without Flex, register the bundle, then write [the routes](#the-routes):

```php
// config/bundles.php
Phil\PodcastBundle\PhilPodcastBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with `ext-dom`, `ext-fileinfo`, `ext-filter`, `ext-libxml`, `ext-mbstring` and
`ext-xmlwriter`, Symfony 8.2 or later and Doctrine ORM 3.8 or later.

## The tables

The entities are mapped when DoctrineBundle is registered. Write the migration, read it, then run it:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

It creates seven tables: `phil_podcast_show`, `phil_podcast_episode`, `phil_podcast_transcript`,
`phil_podcast_chapters`, `phil_podcast_private_feed`, `phil_podcast_downloads` and `phil_podcast_listener`.

## The routes

```yaml
# config/routes/phil_podcast.yaml
phil_podcast:
    resource: '@PhilPodcastBundle/config/routes.php'
    prefix: /podcasts
```

| Route | Address |
|---|---|
| `phil_podcast_show` | `/podcasts/{podcast}`, the page of a podcast |
| `phil_podcast_feed` | `/podcasts/{podcast}/feed.xml` |
| `phil_podcast_episode` | `/podcasts/{podcast}/episodes/{episode}`, the page of an episode |
| `phil_podcast_audio` | `/podcasts/{podcast}/episodes/{episode}/audio.mp3`, or `.m4a` |
| `phil_podcast_chapters` | `/podcasts/{podcast}/episodes/{episode}/chapters.json` |
| `phil_podcast_transcript` | `/podcasts/{podcast}/episodes/{episode}/transcript.{language}.vtt`, or `.srt`, or `.json` |

The feed, the audio, the chapters and the transcripts have a second route, `phil_podcast_private_…`, under
`/podcasts/{podcast}/private/{token}`, for the [private feeds](subscribers.md).

Choose the prefix once: the directories and the podcast applications keep the address of the feed.

The addresses of a feed are absolute, on the host of the request: set `framework.trusted_hosts`, so that a forged
`Host` header does not write itself into a cached feed, and `framework.router.default_uri` for the commands.

## The pages

The two pages need `symfony/twig-bundle`, `symfony/translation`, `twig/extra-bundle` and `twig/intl-extra`, which
writes the dates and the names of the languages:

```sh
composer require symfony/twig-bundle symfony/translation twig/extra-bundle twig/intl-extra
```

Without them, the feeds and the files work, and the two routes of the pages answer with an error.

## Once a day

With the downloads counted, run the command that deletes the digests of the past days, from a cron job:

```sh
php bin/console phil:podcast:purge
```
