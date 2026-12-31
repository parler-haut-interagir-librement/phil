# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

## The ports

Write a service that implements the port, in `Phil\PodcastBundle\Application\Contract`, and name it in the option:

| Port | Option | What it says |
|---|---|---|
| `SubscriberAccess` | `subscribers` | Who hears the episodes for the subscribers on the site |
| `SubscriberStanding` | `private_feeds.standing` | Whether the holder of a private feed is still a subscriber |
| `CrawlerDetector` | `downloads.crawlers` | Which user agents are robots |

Four more are replaced by an alias of their interface to your own service, as are the repositories and the `DownloadLog`
of `Phil\PodcastBundle\Domain\Contract`:

| Port | By default |
|---|---|
| `AudioStorage` | A directory of the server. With several servers, give it a shared one, or write your own: it answers with a local path. |
| `PodcastUrls` | The routes of the bundle. |
| `RemoteFiles` | `phil/safe-http`, for the files of a podcast that is imported. One of yours refuses the private networks too. |
| `Phil\Audio\Contract\MetadataReader` | None; `phil/audio-bundle` registers one. |

## The events

Dispatched through the PSR-14 dispatcher, in `Phil\PodcastBundle\Domain\Event`:

| Event | Carries |
|---|---|
| `EpisodePublished` | `podcast`, `episode`, and `at`, which may be to come |
| `EpisodeUnpublished`, `EpisodeRemoved` | `podcast`, `episode` |
| `PrivateFeedIssued`, `PrivateFeedRevoked` | `podcast`, `subscriber`; never the token |

`Podcasts::remove()` dispatches `EpisodeRemoved` for each episode, and nothing for the private feeds it deletes.

## The templates

The pages extend the template named by `layout`, which defines the blocks `title`, `head` and `content`. That of the
bundle has no inline style, so a strict content security policy holds; yours may load the same
`bundles/philpodcast/podcast.css`, which gives the pages their width and their margins. To change a page, copy its
template to `templates/bundles/PhilPodcastBundle/`: each begins with the list of its variables. Everything written by a
person is escaped, except the rich notes, which `EpisodeDetails` made safe: never add `|raw` to anything else.

The sentences are in the domain `phil_podcast`. A role of a person that has no translation there is shown as it is.
