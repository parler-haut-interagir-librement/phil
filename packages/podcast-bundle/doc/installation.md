# Installation

```sh
composer require phil/podcast-bundle
```

The Flex recipe registers the bundle and writes `config/packages/phil_podcast.yaml` and
`config/routes/phil_podcast.yaml`. Without Flex, register the bundle and that of the kit, then write [the routes](#the-routes):

```php
// config/bundles.php
Phil\UxKitBundle\PhilUxKitBundle::class => ['all' => true],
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

### Upgrading from 0.1

Run the migration before the new code, which reads three new columns. `doctrine:migrations:diff` writes it, and every
row is kept:

| Table | Column |
|---|---|
| `phil_podcast_episode` | `rich_notes`, a long text, nullable |
| `phil_podcast_transcript` | `captions`, a boolean, false by default |
| `phil_podcast_downloads` | `carried_over`, an integer, 0 by default |

A copy of `episode.html.twig` in your application shows the [rich notes](episodes.md#the-rich-notes) once you take their
part from the new one.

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

The two pages need `symfony/twig-bundle`, `symfony/translation`, `symfony/ux-twig-component`, `twig/extra-bundle` and
`twig/intl-extra`, which writes the dates and the names of the languages:

```sh
composer require symfony/asset symfony/twig-bundle symfony/translation symfony/ux-twig-component twig/extra-bundle twig/intl-extra
```

They are drawn with the recipes `Badge`, `Button`, `Card`, `Collapsible`, `Pagination` and `SkipLink` of the PHIL UX kit,
which the Symfony UX Toolkit copies into the application:

```sh
for recipe in badge button card collapsible pagination skip-link; do
    php bin/console ux:install $recipe --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
done
```

They are found under the components subdirectory of the `ux_toolkit` configuration; where the Toolkit is not enabled, as
in production often, repeat it in `phil_ux_kit.components.subdirectory`. The kit logs the recipes that are missing.

The pages extend the layout of the kit, which loads its stylesheet with `symfony/asset`, then that of the bundle,
`podcast.css`, which `bin/console assets:install` publishes, unless `layout` names yours.

Without these packages, the feeds and the files work, and the two routes of the pages answer with an error. Without the
recipes, the two pages fail.

## Once a day

With the downloads counted, run the command that deletes the digests of the past days, from a cron job:

```sh
php bin/console phil:podcast:purge
```
