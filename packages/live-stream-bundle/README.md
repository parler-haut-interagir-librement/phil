# phil/live-stream-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/live-stream-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/live-stream-bundle)

**Live streams in Symfony: announced, embedded behind a facade that loads nothing before the viewer asks, archived with
their gaps and captions, and the similar questions of their stage set side by side.**

phil/live-stream-bundle is a Symfony bundle.

A stream is announced on its event page for a time, goes on the air, ends, and becomes a replay. The page follows by
itself: a scheduled task asks the platform whether the channel is on the air, records the answer, and dispatches
`StreamWentLive` or `StreamEnded`, for the application to announce the stream to its followers. A stream that starts
late stays announced until it is really on the air. Owncast, self-hosted, is the first platform asked; YouTube, Twitch
and an HLS playlist the site serves are embedded or linked.

On the air, a third-party player is a facade: the poster the site serves, a link to the platform and a button. Nothing
of the platform loads before the button is pressed; YouTube then plays from its domain that writes no cookies. Without
JavaScript, the link leads to the platform. The page also carries the schema.org `VideoObject` of a live broadcast.

The recording is read from its HLS media playlist: the parts declared missing (`EXT-X-GAP`) are shown as interruptions,
two missing segments in a row as one, with the place to resume from; and since a missing part keeps its length, a
question asked 13 minutes into the stream links to 13 minutes into the replay. Captions are cut into the WebVTT
segments of an HLS subtitle rendition, a line that runs across a boundary repeated in each segment it shows in, so that
a viewer who joins mid-stream reads the line being spoken.

The questions of the stage are set side by side when they use nearly the same words, as they were written, for the
moderator to answer them together or to keep them apart: the same words in another order can ask something else.

## Status

| Part | State |
|---|---|
| `LiveStream`: announced, on the air, over, replay; `StreamWentLive` and `StreamEnded` | Implemented and tested |
| `Channel`: Owncast, YouTube, Twitch and HLS, their links and players, HTTPS only | Implemented and tested |
| `StatusRefresher` and `OwncastStatus`: the phase followed from the platform's answer | Implemented and tested |
| `FacadeHtml`, `FacadeWording` and the Stimulus controller `facade`: the block of each phase, the player on demand | Implemented and tested, the controller under Node |
| `LiveStreamJsonLd`: the schema.org `VideoObject` and its `BroadcastEvent` | Implemented and tested |
| `MediaPlaylistReader` and `Recording`: the timeline of a recording, its gaps, the place of an instant | Implemented, tested and fuzzed |
| `CaptionSegmenter`: the WebVTT segments and the media playlist of a subtitle rendition | Implemented and tested |
| `QuestionBoard` and `SimilarQuestions`: similar questions proposed in pairs, answered together or kept apart | Implemented and tested |
| The status of YouTube and Twitch | Not done here: their APIs need the application's keys, an adapter of `LiveStatus` |
| Serving the video | Not done here: a platform, or `phil/video-bundle` for an HLS stream the site serves |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, enabling the bundle, the services it needs, the Stimulus controller. |
| [Configuration](doc/configuration.md) | Every key of `phil_live_stream`. |
| [Streams and their page](doc/streams.md) | Channels, phases, the status check and its events, the facade, the JSON-LD. |
| [Replays and captions](doc/replays.md) | The timeline of a recording, its gaps, links to a moment, the subtitle rendition. |
| [The questions of the stage](doc/questions.md) | The board, similar questions, the moderator's decisions. |
| [Extension points](doc/extension-points.md) | The port, the events, the words and the controller. |
| [Testing](doc/testing.md) | The tests, the fuzz target, the controller under Node. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```php
use Phil\LiveStreamBundle\Domain\Model\LiveStream;
use Phil\LiveStreamBundle\Domain\ValueObject\Channel;
use Phil\Url\Url;

$stream = new LiveStream('session-12', 'The ruins of Arrakeen', Channel::owncast(Url::fromString('https://live.example.com')),
    new DateTimeImmutable('2026-12-12T19:00:00-05:00'), poster: Url::fromString('https://example.com/session-12.jpg'));

$phase = $statusRefresher->refresh($stream);          // every minute around the start, from a scheduled task
$html = $facadeHtml->render($stream, 'example.com');  // the block of the event page
```

## Requirements

PHP 8.5 or later with intl and mbstring; Symfony 8.2 or later. The status check uses the HTTP client and the clock of
FrameworkBundle.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
