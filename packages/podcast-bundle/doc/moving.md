# Moving a podcast

A podcast changes hosts without losing a listener when each episode keeps its `guid`: the applications know an episode
by it, and take one whose `guid` changed for a new one. The two moves below follow
[what Apple Podcasts asks for](https://podcasters.apple.com/support/3965-how-to-change-hosting-providers), read on
December 24, 2026.

## From another host to your site

Import only a podcast you may publish: the bundle cannot tell whose it is.

```sh
php bin/console phil:podcast:import https://old.example.com/feed.xml dice-and-tales --dry-run
php bin/console phil:podcast:import https://old.example.com/feed.xml dice-and-tales
```

The second argument is the slug of the podcast here. The command reads the feed, creates the podcast, adds its episodes,
then copies their audio, their transcripts and their chapters. Run it again after an interruption, or to take the
episodes published there since: what is already here is left as it is, and an episode you removed here comes back
while the feed there still has it. With `--link-only`, the files stay on the other host, and the episodes stop playing
when it closes.

| Kept from the feed | How |
|---|---|
| `guid` | To the letter; the address of the audio when an item has none, as the applications do |
| `podcast:guid` | As it is; without one, derived from the address of the old feed |
| `pubDate`, `itunes:season`, `itunes:episode`, `itunes:episodeType` | As they are |
| `description` | As plain text, the address of a link after its words, cut at the bounds of the bundle |
| `content:encoded` | As the [rich notes](episodes.md#the-rich-notes), made safe; past 100,000 characters, only the plain text is kept |
| `podcast:transcript` | One per language, in the format that keeps the most, with its `rel="captions"` |

Then:

1. Look at the podcast here. The covers are still addresses on the old host, and the `link` of the podcast may be its
   old page: change them with `Podcasts::update()` and `Episodes::update()`.
2. Ask the old host for a permanent redirection, a `301`, from its feed to the one here.
3. Keep the old host open [for four weeks at least](https://podcasters.apple.com/support/837-change-the-rss-feed-url).

The feed here carries `itunes:new-feed-url` with its own address, which tells Apple Podcasts of the move.

What is not imported:

- A feed with `podcast:locked` set to `yes`: its host asks the others to refuse it. Unlock it there first.
- An episode without a duration in the feed, or whose audio is neither MP3 nor AAC in MPEG-4. The command names each one
  with its reason, and ends with an error.
- An audio file larger than `audio.max_bytes`, or than 8 MiB on a host that does not send a file by parts. The episode
  is imported, its audio still there: give it the file with `EpisodeAudio::keep()`.
- A transcript whose language is not a language code, such as `fr_CA`. Without a language, it is in that of the podcast.

The feed does not say how many times an episode was downloaded: `Downloads::carryOver()` takes over
[what the old host counted](downloads.md#what-another-host-counted).

Every episode comes for everyone, and no `EpisodePublished` is dispatched. The addresses are read by `phil/safe-http`,
which refuses those of a private network.

### From your own code

`PodcastImport` does the same step by step, for a page of the application or for one message per episode:

```php
use Phil\PodcastBundle\Application\Import\PodcastImport;

$feed = $import->read('https://old.example.com/feed.xml');
$podcast = $import->create('dice-and-tales', $feed);

foreach ($feed->items as $item) {
    $imported = $import->add($podcast->id, $item);
    $import->copy($imported->episode->id, $item);
}
```

`create()` takes a `ShowDetails` as its third argument, for a feed that lacks a cover or a category: `$feed->details` is
then null. Each step throws `InputRefused` when it cannot be done.

## From your site to another host

1. Unlock the feed: `locked: false` in the `ShowDetails` given to `Podcasts::update()`.
2. Import the podcast on the new host, and check that each episode has the same `guid` there.
3. Send the listeners to it:

```php
$podcasts->moveTo($podcast->id, 'https://new.example.com/dice-and-tales.xml');
```

The public feed then answers with a `301` to that address, and the pages give it. The pages, the audio and the private
feeds stay open here: remove the podcast once its listeners have followed, after four weeks at least. The new host puts
`itunes:new-feed-url` in its own feed.

`moveBack()` serves the feed here again; the applications that followed the redirection may keep the other address.
