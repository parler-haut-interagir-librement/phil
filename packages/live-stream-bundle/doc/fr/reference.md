<!-- phil-dev source-sha256=6d83635e3b20c66d3f147ce3a835c6f7d10c918c6be7e5d488379cdbf3a9bf38 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\LiveStreamBundle\PhilLiveStreamBundle` | Le bundle : sa configuration `phil_live_stream` et ses services. |
| `Phil\LiveStreamBundle\Domain\Model\LiveStream` | Une diffusion annoncée, en direct, terminée et archivée ; sa phase suit sa chaîne. |
| `Phil\LiveStreamBundle\Domain\Model\QuestionBoard` | Les questions d'une scène, leurs tours et les décisions de la modératrice. |
| `Phil\LiveStreamBundle\Domain\ValueObject\Channel` | Où une diffusion se regarde, et son lien, son lecteur et son adresse d'état. |
| `Phil\LiveStreamBundle\Domain\ValueObject\Recording` | La chronologie d'un enregistrement : ses segments, ses trous, la place d'un instant. |
| `Phil\LiveStreamBundle\Domain\ValueObject\RecordedSegment` | Un segment d'un enregistrement, manquant ou non. |
| `Phil\LiveStreamBundle\Domain\ValueObject\Gap` | Une interruption d'un enregistrement. |
| `Phil\LiveStreamBundle\Domain\ValueObject\Question` | Une question du public, telle qu'écrite, et quand elle a été posée. |
| `Phil\LiveStreamBundle\Domain\ValueObject\SimilarPair` | Deux questions semblables, côte à côte, et leur score. |
| `Phil\LiveStreamBundle\Domain\Platform` | Owncast, YouTube, Twitch ou HLS. |
| `Phil\LiveStreamBundle\Domain\StreamPhase` | Annoncée, en direct, terminée ou rediffusion. |
| `Phil\LiveStreamBundle\Domain\Event\StreamWentLive` | Une diffusion est passée en ondes, ou y est revenue. |
| `Phil\LiveStreamBundle\Domain\Event\StreamEnded` | Une diffusion a quitté les ondes. |
| `Phil\LiveStreamBundle\Domain\Service\MediaPlaylistReader` | Lit une liste de lecture HLS dans un `Recording`. |
| `Phil\LiveStreamBundle\Domain\Service\CaptionSegmenter` | Découpe des sous-titres en segments d'un rendu de sous-titres, et écrit sa liste de lecture. |
| `Phil\LiveStreamBundle\Domain\Service\SimilarQuestions` | Note deux questions d'après leurs mots dans n'importe quel ordre. |
| `Phil\LiveStreamBundle\Domain\Exception\LiveStreamException` | Chaque exception du bundle. |
| `Phil\LiveStreamBundle\Domain\Exception\InvalidLiveStream` | Une diffusion, une chaîne ou un réglage de sous-titres qui enfreint une règle. |
| `Phil\LiveStreamBundle\Domain\Exception\InvalidPlaylist` | Une liste de lecture qui ne se lit pas, avec sa ligne. |
| `Phil\LiveStreamBundle\Domain\Exception\InvalidQuestion` | Une question ou une décision que le tableau refuse. |
| `Phil\LiveStreamBundle\Application\Contract\LiveStatus` | Demande à une plateforme si une chaîne est en ondes. |
| `Phil\LiveStreamBundle\Application\StatusRefresher` | Enregistre la réponse de la plateforme et distribue l'événement du changement. |
| `Phil\LiveStreamBundle\Infrastructure\Owncast\OwncastStatus` | L'état d'un serveur Owncast. |
| `Phil\LiveStreamBundle\Infrastructure\Html\FacadeHtml` | Le bloc d'une diffusion sur la page de son événement, selon la phase. |
| `Phil\LiveStreamBundle\Infrastructure\Html\FacadeWording` | Les mots du bloc, en anglais, en français ou ceux de l'application. |
| `Phil\LiveStreamBundle\Infrastructure\JsonLd\LiveStreamJsonLd` | Le `VideoObject` schema.org d'une diffusion. |

Le contrôleur Stimulus se trouve dans `assets/src/facade_controller.js` ; `assets/src/reveal.js` exporte `offer()` et
`reveal()`.
