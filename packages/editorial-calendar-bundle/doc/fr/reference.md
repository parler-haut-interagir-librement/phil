<!-- phil-dev source-sha256=25f8e8de34d72227b2f8edcdb4928158d17bff4c4839a04498a2a8049471dac0 -->
# Référence

Chaque type public du paquet, avec son rôle. Les noms sont sous `Phil\EditorialCalendarBundle`.

| Type | Rôle |
|---|---|
| `PhilEditorialCalendarBundle` | Le bundle : sa configuration `phil_editorial_calendar`, ses services et son mappage Doctrine. |
| `Application\EditorialPlanner` | Prévoit les éléments, leurs états, leurs moments et leurs lots. |
| `Application\ItemInput` | Ce qu'une personne dit d'un élément. |
| `Application\Publications` | Publie à la main, ou ce qui est dû. |
| `Application\RunReport` | Ce qu'un passage a publié. |
| `Application\DispatchedEvents` | Remet les événements au répartiteur, et écrit au journal les écouteurs qui échouent. Interne. |
| `Application\EditorialRights` | Ce que les réponses de `CalendarAccess` permettent. |
| `Application\EditorialFeeds` | Les adresses secrètes et leur flux. |
| `Application\CalendarPages` | Ce que les pages montrent. |
| `Application\CalendarQuery` | La période et le filtre demandés. |
| `Application\LocalTime` | Les moments dans le fuseau horaire du calendrier. |
| `Application\View\CalendarPage` | Une période du calendrier. |
| `Application\Contract\ContentPublisher` | Port : publie un contenu. |
| `Application\Contract\ContentLibrary` | Port : les titres et les adresses des contenus. |
| `Application\Contract\AuthorDirectory` | Port : les noms des auteurs et autrices. |
| `Application\Contract\CalendarAccess` | Port : les droits. |
| `Domain\Contract\CalendarRepository` | Port : où les éléments et les lots sont gardés. |
| `Domain\Contract\FeedTokenRepository` | Port : où les empreintes des adresses sont gardées. |
| `Domain\Model\EditorialItem` | Un élément, dans `phil_editorial_item`. |
| `Domain\Model\EditorialBatch` | Un lot, dans `phil_editorial_batch`. |
| `Domain\Model\FeedToken` | Une adresse secrète, dans `phil_editorial_feed_token`. |
| `Domain\IdeaContent` | Ce qui tient lieu d'un contenu qui n'existe pas encore. |
| `Domain\CalendarWindow` | Le calendrier entre deux moments. |
| `Domain\DueEntry` | Un élément ou un lot dont le moment est venu. |
| `Domain\Enum\Refusal` | Pourquoi une demande est refusée, et sa clé de traduction. |
| `Domain\Exception\EditorialCalendarBundleException` | Toutes les exceptions du bundle. |
| `Domain\Exception\InputRefused` | Un refus, avec son `Refusal`. |
| `Domain\Exception\NotFound` | L'élément ou le lot n'existe pas. |
| `Infrastructure\Doctrine\BinaryKeysListener` | Les identifiants en `utf8mb4_bin` sur MySQL et MariaDB, à l'événement `loadClassMetadata` de l'ORM. |
| `Infrastructure\Doctrine\DoctrineCalendarRepository` | Les éléments et les lots dans leurs tables. |
| `Infrastructure\Doctrine\DoctrineFeedTokenRepository` | Les adresses dans leur table. |
| `Infrastructure\ScheduledTransitions\ScheduledTransitions` | Montre les transitions de `phil/scheduled-transitions-bundle`. |
| `Infrastructure\ScheduledTransitions\TransitionHandlerPublisher` | Publie par les gestionnaires de ce bundle. |
| `Infrastructure\Security\VotersAccess` | Demande aux voters. |
| `Infrastructure\Security\NoAccess` | Personne ne voit le calendrier, sans `symfony/security-core`. |
| `Infrastructure\Console\PublishCommand` | La commande `phil:editorial-calendar:publish`. |
| `Infrastructure\Http\CalendarController` | Le calendrier, les éléments sans date, le déplacement d'un élément. |
| `Infrastructure\Http\ItemController` | Les pages d'un élément. |
| `Infrastructure\Http\BatchController` | Les pages des lots. |
| `Infrastructure\Http\FeedController` | La page de l'adresse secrète. |
| `Infrastructure\Http\FeedFileController` | Le flux iCalendar. |
| `Infrastructure\Privacy\EditorialCalendarPrivacy` | Export et effacement pour `phil/privacy-bundle`, module `editorial_calendar`. |

Les événements de `Domain\Event` sont dans [Points d'extension](extension-points.md).

## Services

`EditorialPlanner`, `EditorialRights`, `Publications`, `CalendarPages`, `EditorialFeeds` et `LocalTime` sont publics, sous
`Phil\EditorialCalendarBundle\Application`, et s'injectent par leur classe. De même pour les ports `CalendarAccess`,
`CalendarRepository` et `FeedTokenRepository`.
