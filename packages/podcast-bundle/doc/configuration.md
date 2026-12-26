# Configuration

The bundle's configuration lives under `phil_podcast`; every option has a default:

```yaml
# config/packages/phil_podcast.yaml
phil_podcast:
    layout: 'podcast/base.html.twig'
    feed:
        items: 1000
    audio:
        max_bytes: 209715200
    private_feeds:
        keys: ['%env(PODCAST_FEED_KEY)%']
        standing: App\Podcast\ActiveSubscriptions
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `entity_manager` | `default` | The Doctrine entity manager of the tables. |
| `layout` | `@PhilPodcast/layout.html.twig` | The template the pages extend, with the blocks `title`, `head` and `content`. |
| `per_page` | `20` | How many episodes a page of a podcast lists, 100 at most. |
| `feed.items` | `500` | The most episodes a feed holds, the newest ones, 5000 at most. |
| `feed.max_age` | `300` | How long the caches keep a public feed, its chapters and its transcripts, in seconds. |
| `audio.directory` | `%kernel.project_dir%/var/podcast/audio` | Where the audio files are kept, outside the public directory. |
| `audio.max_bytes` | `524288000` | The largest audio file. `upload_max_filesize` and `post_max_size` of PHP apply too. |
| `subscribers` | `null` | A `SubscriberAccess`: who hears the episodes for the subscribers. The voters on `PHIL_PODCAST_LISTEN` when null. |
| `private_feeds.keys` | `[]` | The keys that hash the tokens, 32 bytes or more: the first hashes, every key finds, up to eight. Without one, there is no private feed. |
| `private_feeds.standing` | `null` | A `SubscriberStanding`: whether the holder of a feed is still a subscriber. A feed opens until it is revoked when null. |
| `downloads.enabled` | `true` | Counts the downloads. |
| `downloads.cache` | `cache.app` | The cache pool that holds the salt of the day, shared by the servers and never backed up. |
| `downloads.crawlers` | `null` | A `CrawlerDetector`: which user agents are robots. A short list when null. |

Draw each key at random and keep it with the secrets of the application, for instance with `openssl rand -base64 32`. To
change it, put the new one first and keep the old one: the feeds issued under a key stop opening once it is dropped.
