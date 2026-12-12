# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\LiveStreamBundle\PhilLiveStreamBundle` | The bundle: its configuration `phil_live_stream` and its services. |
| `Phil\LiveStreamBundle\Domain\Model\LiveStream` | A stream announced, on the air, over and archived; its phase follows its channel. |
| `Phil\LiveStreamBundle\Domain\Model\QuestionBoard` | The questions of a stage, their turns and the moderator's decisions. |
| `Phil\LiveStreamBundle\Domain\ValueObject\Channel` | Where a stream is watched, and its link, its player and its status address. |
| `Phil\LiveStreamBundle\Domain\ValueObject\Recording` | The timeline of a recording: its segments, its gaps, the place of an instant. |
| `Phil\LiveStreamBundle\Domain\ValueObject\RecordedSegment` | One segment of a recording, missing or not. |
| `Phil\LiveStreamBundle\Domain\ValueObject\Gap` | An interruption of a recording. |
| `Phil\LiveStreamBundle\Domain\ValueObject\Question` | A question of the audience, as written, and when it was asked. |
| `Phil\LiveStreamBundle\Domain\ValueObject\SimilarPair` | Two similar questions, side by side, and their score. |
| `Phil\LiveStreamBundle\Domain\Platform` | Owncast, YouTube, Twitch or HLS. |
| `Phil\LiveStreamBundle\Domain\StreamPhase` | Upcoming, live, ended or replay. |
| `Phil\LiveStreamBundle\Domain\Event\StreamWentLive` | A stream went on the air, or came back. |
| `Phil\LiveStreamBundle\Domain\Event\StreamEnded` | A stream went off the air. |
| `Phil\LiveStreamBundle\Domain\Service\MediaPlaylistReader` | Reads an HLS media playlist into a `Recording`. |
| `Phil\LiveStreamBundle\Domain\Service\CaptionSegmenter` | Cuts captions into the segments of a subtitle rendition, and writes its playlist. |
| `Phil\LiveStreamBundle\Domain\Service\SimilarQuestions` | Scores two questions by their words in any order. |
| `Phil\LiveStreamBundle\Domain\Exception\LiveStreamException` | Every exception of the bundle. |
| `Phil\LiveStreamBundle\Domain\Exception\InvalidLiveStream` | A stream, a channel or a caption setting that breaks a rule. |
| `Phil\LiveStreamBundle\Domain\Exception\InvalidPlaylist` | A playlist that does not read, with its line. |
| `Phil\LiveStreamBundle\Domain\Exception\InvalidQuestion` | A question or a decision the board refuses. |
| `Phil\LiveStreamBundle\Application\Contract\LiveStatus` | Asks a platform whether a channel is on the air. |
| `Phil\LiveStreamBundle\Application\StatusRefresher` | Records the platform's answer and dispatches the event of the change. |
| `Phil\LiveStreamBundle\Infrastructure\Owncast\OwncastStatus` | The status of an Owncast server. |
| `Phil\LiveStreamBundle\Infrastructure\Html\FacadeHtml` | The block of a stream on its event page, by phase. |
| `Phil\LiveStreamBundle\Infrastructure\Html\FacadeWording` | The words of the block, in English, in French or the application's. |
| `Phil\LiveStreamBundle\Infrastructure\JsonLd\LiveStreamJsonLd` | The schema.org `VideoObject` of a stream. |

The Stimulus controller lives in `assets/src/facade_controller.js`; `assets/src/reveal.js` exports `offer()` and
`reveal()`.
