# The feed

`/podcasts/{podcast}/feed.xml` is RSS 2.0 with the iTunes and the Podcasting 2.0 namespaces. Give its address to the
directories.

| Of the podcast | From |
|---|---|
| `title`, `description`, `language`, `copyright` | `ShowDetails` |
| `link` | `website`, else the page of the podcast |
| `atom:link`, `rel="self"` | The address of the feed |
| `lastBuildDate` | The last change of the podcast or of an episode of the feed |
| `itunes:author`, `itunes:type`, `itunes:image`, `itunes:explicit`, `itunes:category` | `ShowDetails` |
| `podcast:guid`, `podcast:locked`, `podcast:funding`, `podcast:person` | The podcast |
| `itunes:new-feed-url` | The address of the feed, for an [imported podcast](moving.md) |

| Of an episode | From |
|---|---|
| `title`, `description` | Its title and its notes, else its rich notes, else its title |
| `content:encoded` | Its [rich notes](episodes.md#the-rich-notes), when it has some |
| `guid` | Its identifier, or the `guid` it was imported with; it never changes |
| `pubDate` | Its publication date |
| `enclosure`, `itunes:duration` | Its audio |
| `itunes:episodeType`, `itunes:season`, `itunes:episode`, `itunes:image`, `itunes:explicit` | `EpisodeDetails` |
| `podcast:transcript` | One per language and format: WebVTT, SRT, JSON; with `rel="captions"` when it also writes the sounds |
| `podcast:chapters` | Its chapters, as `application/json+chapters` |
| `podcast:person` | Its people; without any, the applications take those of the podcast |

- The feed holds the episodes for everyone that are out, the newest first, `feed.items` at most. Nothing in it says that
  others exist.
- No e-mail address is published: `itunes:owner` is left out, and so is the `owner` of `podcast:locked`. A directory
  that proves the ownership of a feed by an address asks for another way.
- `itunes:summary` is not written: [the tags Apple reads](https://help.apple.com/itc/podcasts_connect/en.lproj/itcb54353390.html)
  no longer have it, on December 30, 2026; `description` takes its place.
- The feed has an `ETag`: an application that already holds it gets a `304`.
- The feed, the chapters and the transcripts of an episode for everyone may be read by a player on another site.

- The feed is written again at each request, in five queries whatever it holds; 5000 episodes make about 12 MB and take
  40 MB of memory. Lower `feed.items` for a long podcast on a small server.

## Before you give it to a directory

`phil:podcast:check` reads the public feed as it is served and names what to correct, by the standard
[PSP-1](https://github.com/Podcast-Standards-Project/PSP-1-Podcast-RSS-Specification). It ends with an error when it
finds something:

```sh
php bin/console phil:podcast:check dice-and-tales
```

| Issue | What it says |
|---|---|
| `no_episode` | No episode is out for everyone: a directory refuses an empty feed. |
| `long_description` | A description or notes past 4000 bytes, where an accented letter takes two. |
| `cover_type` | A cover whose address does not end with `.jpg`, `.jpeg` or `.png`. |
| `missing_number` | A full episode without a number in a serial podcast. |

`FeedCheck::findings()` gives the same list to a page of yours; the sentence of each is the translation of
`FeedFinding::$issue->translationKey()` in the domain `phil_podcast`. The size of the covers is not checked, nor are the
rules of one directory only.
