# Reference

Every public type of the package, with its role. The names are under `Phil\PodcastBundle`.

| Type | Role |
|---|---|
| `PhilPodcastBundle` | The bundle: its configuration `phil_podcast`, its services and its Doctrine mapping. |
| `Application\Podcasts` | Creates, finds, changes and removes podcasts. |
| `Application\Episodes` | Creates, finds, changes, publishes and removes episodes. |
| `Application\EpisodeAudio` | Keeps or links the audio of an episode. |
| `Application\EpisodeTexts` | Keeps the transcripts and the chapters of an episode. |
| `Application\EpisodeGate` | Opens an episode, and what goes with it, to who may hear it. |
| `Application\OpenEpisode` | An episode the gate opened. |
| `Application\PodcastFeed` | Writes the public feed and the private ones. |
| `Application\FeedCheck` | Names what the public feed lacks before it goes to the directories. |
| `Application\FeedFinding` | One thing to correct in a feed, and in which episode. |
| `Application\PodcastPages` | What the pages show. |
| `Application\PrivateFeeds` | Issues, revokes and opens the private feeds. |
| `Application\IssuedFeed` | The address of a private feed, shown once. |
| `Application\Downloads` | Counts the downloads, takes over those of a former host and gives the totals. |
| `Application\Contract\AudioStorage` | Port: where the audio files are kept. |
| `Application\Contract\CrawlerDetector` | Port: which user agents are robots. |
| `Application\Contract\PodcastUrls` | Port: the addresses of a podcast. |
| `Application\Contract\RemoteFiles` | Port: reads the files of a podcast that is imported. |
| `Application\Contract\SubscriberAccess` | Port: who hears the episodes for the subscribers. |
| `Application\Contract\SubscriberStanding` | Port: whether the holder of a private feed is still a subscriber. |
| `Application\Import\PodcastImport` | Imports a podcast from its feed on another host. |
| `Application\Import\FeedReader` | Reads the feed of a podcast. |
| `Application\Import\RemoteFeed` | A feed read, not yet imported. |
| `Application\Import\RemoteItem` | An episode as another feed gives it. |
| `Application\Import\RemoteText` | The address of a transcript or of chapters in another feed. |
| `Application\Import\SkippedItem` | An item that cannot be imported, and why. |
| `Application\Import\ImportedEpisode` | An episode after its import. |
| `Application\View\PodcastPage` | The page of a podcast. |
| `Application\View\EpisodePage` | The page of an episode. |
| `Application\View\ShownEpisode` | An episode on a page. |
| `Application\View\ShownChapter` | A chapter on the page of an episode. |
| `Application\View\ShownTranscript` | A transcript on the page of an episode. |
| `Application\View\TranscriptPart` | What one voice says in a row. |
| `Domain\Model\Podcast` | A podcast. |
| `Domain\Model\Episode` | An episode. |
| `Domain\Model\Transcript` | A transcript in one language, kept as WebVTT. |
| `Domain\Model\Chapters` | The chapters of an episode, kept as JSON. |
| `Domain\Model\PrivateFeed` | The private feed of a subscriber. |
| `Domain\ValueObject\ShowDetails` | What a podcast says of itself. |
| `Domain\ValueObject\EpisodeDetails` | What an episode says of itself. |
| `Domain\ValueObject\AudioFile` | The audio of an episode. |
| `Domain\ValueObject\Category` | A category of Apple Podcasts. |
| `Domain\ValueObject\Person` | Someone heard in a podcast or who works on it. |
| `Domain\ValueObject\Funding` | A page where listeners support the podcast. |
| `Domain\Enum\ShowType` | Episodic or serial. |
| `Domain\Enum\EpisodeType` | Full, trailer or bonus. |
| `Domain\Enum\Audience` | Everyone, or the subscribers. |
| `Domain\Enum\Refusal` | Why a value is refused, with its translation key. |
| `Domain\Enum\FeedIssue` | What a directory may hold against a feed, with its translation key. |
| `Domain\Contract\PodcastRepository` | Where the podcasts are kept. |
| `Domain\Contract\EpisodeRepository` | Where the episodes, their chapters and their transcripts are kept. |
| `Domain\Contract\PrivateFeedRepository` | Where the private feeds are kept. |
| `Domain\Contract\DownloadLog` | Where the downloads are counted. |
| `Domain\Event\EpisodePublished` | Event: an episode is published, now or later. |
| `Domain\Event\EpisodeUnpublished` | Event: an episode is a draft again. |
| `Domain\Event\EpisodeRemoved` | Event: an episode is removed. |
| `Domain\Event\PrivateFeedIssued` | Event: a subscriber has a private feed. |
| `Domain\Event\PrivateFeedRevoked` | Event: a private feed opens nothing any more. |
| `Domain\Exception\PodcastException` | Every exception of the bundle. |
| `Domain\Exception\InputRefused` | A value breaks a rule. |
| `Domain\Exception\NotFound` | The podcast or the episode does not exist. |
| `Infrastructure\Security\VotersAccess` | Asks the voters, on the attribute `PHIL_PODCAST_LISTEN`. |
| `Infrastructure\Console\CheckCommand` | `phil:podcast:check`: checks the public feed of a podcast. |
| `Infrastructure\Console\ImportCommand` | `phil:podcast:import`: imports a podcast, its episodes and their files. |
| `Infrastructure\Console\PurgeCommand` | `phil:podcast:purge`: deletes the digests of the past days. |
