<!-- phil-dev source-sha256=84acb06c7df8a5553ab9c241e19572eeeabad39e018622c16b4cf87a730e3872 -->
# Référence

Chaque type public du paquet, avec son rôle. Les noms sont sous `Phil\PodcastBundle`.

| Type | Rôle |
|---|---|
| `PhilPodcastBundle` | Le bundle : sa configuration `phil_podcast`, ses services et son mappage Doctrine. |
| `Application\Podcasts` | Crée, trouve, change et supprime les balados. |
| `Application\Episodes` | Crée, trouve, change, publie et supprime les épisodes. |
| `Application\EpisodeAudio` | Garde ou lie l'audio d'un épisode. |
| `Application\EpisodeTexts` | Garde les transcriptions et les chapitres d'un épisode. |
| `Application\EpisodeGate` | Ouvre un épisode, et ce qui l'accompagne, à qui peut l'écouter. |
| `Application\OpenEpisode` | Un épisode que la porte a ouvert. |
| `Application\PodcastFeed` | Écrit le fil public et les fils privés. |
| `Application\FeedCheck` | Nomme ce qui manque au fil public avant de le donner aux répertoires. |
| `Application\FeedFinding` | Une chose à corriger dans un fil, et dans quel épisode. |
| `Application\PodcastPages` | Ce que montrent les pages. |
| `Application\PrivateFeeds` | Émet, révoque et ouvre les fils privés. |
| `Application\IssuedFeed` | L'adresse d'un fil privé, montrée une fois. |
| `Application\Downloads` | Compte les téléchargements, reprend ceux d'un ancien hébergeur et donne les totaux. |
| `Application\Contract\AudioStorage` | Port : où sont gardés les fichiers audio. |
| `Application\Contract\CrawlerDetector` | Port : quels agents utilisateurs sont des robots. |
| `Application\Contract\PodcastUrls` | Port : les adresses d'un balado. |
| `Application\Contract\RemoteFiles` | Port : lit les fichiers d'un balado importé. |
| `Application\Contract\SubscriberAccess` | Port : qui entend les épisodes réservés aux abonnés. |
| `Application\Contract\SubscriberStanding` | Port : si la personne qui détient un fil privé est toujours abonnée. |
| `Application\Import\PodcastImport` | Importe un balado de son fil chez un autre hébergeur. |
| `Application\Import\FeedReader` | Lit le fil d'un balado. |
| `Application\Import\RemoteFeed` | Un fil lu, pas encore importé. |
| `Application\Import\RemoteItem` | Un épisode tel qu'un autre fil le donne. |
| `Application\Import\RemoteText` | L'adresse d'une transcription ou de chapitres dans un autre fil. |
| `Application\Import\SkippedItem` | Un élément qui ne peut pas être importé, et pourquoi. |
| `Application\Import\ImportedEpisode` | Un épisode après son import. |
| `Application\View\PodcastPage` | La page d'un balado. |
| `Application\View\EpisodePage` | La page d'un épisode. |
| `Application\View\ShownEpisode` | Un épisode sur une page. |
| `Application\View\ShownChapter` | Un chapitre sur la page d'un épisode. |
| `Application\View\ShownTranscript` | Une transcription sur la page d'un épisode. |
| `Application\View\TranscriptPart` | Ce qu'une voix dit d'affilée. |
| `Domain\Model\Podcast` | Un balado. |
| `Domain\Model\Episode` | Un épisode. |
| `Domain\Model\Transcript` | Une transcription dans une langue, gardée en WebVTT. |
| `Domain\Model\Chapters` | Les chapitres d'un épisode, gardés en JSON. |
| `Domain\Model\PrivateFeed` | Le fil privé d'un abonné. |
| `Domain\ValueObject\ShowDetails` | Ce qu'un balado dit de lui-même. |
| `Domain\ValueObject\EpisodeDetails` | Ce qu'un épisode dit de lui-même. |
| `Domain\ValueObject\AudioFile` | L'audio d'un épisode. |
| `Domain\ValueObject\Category` | Une catégorie d'Apple Podcasts. |
| `Domain\ValueObject\Person` | Une personne qu'on entend dans un balado ou qui y travaille. |
| `Domain\ValueObject\Funding` | Une page où l'auditoire soutient le balado. |
| `Domain\Enum\ShowType` | Épisodique ou en série. |
| `Domain\Enum\EpisodeType` | Complet, bande-annonce ou supplément. |
| `Domain\Enum\Audience` | Tout le monde, ou les abonnés. |
| `Domain\Enum\Refusal` | Pourquoi une valeur est refusée, avec sa clé de traduction. |
| `Domain\Enum\FeedIssue` | Ce qu'un répertoire peut reprocher à un fil, avec sa clé de traduction. |
| `Domain\Contract\PodcastRepository` | Où sont gardés les balados. |
| `Domain\Contract\EpisodeRepository` | Où sont gardés les épisodes, leurs chapitres et leurs transcriptions. |
| `Domain\Contract\PrivateFeedRepository` | Où sont gardés les fils privés. |
| `Domain\Contract\DownloadLog` | Où sont comptés les téléchargements. |
| `Domain\Event\EpisodePublished` | Événement : un épisode est publié, maintenant ou plus tard. |
| `Domain\Event\EpisodeUnpublished` | Événement : un épisode redevient un brouillon. |
| `Domain\Event\EpisodeRemoved` | Événement : un épisode est supprimé. |
| `Domain\Event\PrivateFeedIssued` | Événement : un abonné a un fil privé. |
| `Domain\Event\PrivateFeedRevoked` | Événement : un fil privé n'ouvre plus rien. |
| `Domain\Exception\PodcastException` | Toutes les exceptions du bundle. |
| `Domain\Exception\InputRefused` | Une valeur enfreint une règle. |
| `Domain\Exception\NotFound` | Le balado ou l'épisode n'existe pas. |
| `Infrastructure\Security\VotersAccess` | Demande aux voteurs, sur l'attribut `PHIL_PODCAST_LISTEN`. |
| `Infrastructure\Console\CheckCommand` | `phil:podcast:check` : vérifie le fil public d'un balado. |
| `Infrastructure\Console\ImportCommand` | `phil:podcast:import` : importe un balado, ses épisodes et leurs fichiers. |
| `Infrastructure\Console\PurgeCommand` | `phil:podcast:purge` : supprime les empreintes des jours passés. |
