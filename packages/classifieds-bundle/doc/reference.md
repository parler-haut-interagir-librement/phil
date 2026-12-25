# Reference

Every public type of the package, with its role. Names are relative to `Phil\ClassifiedsBundle`.

## Services

| Service | Role |
|---|---|
| `Application\Ads` | Writing, submitting, editing, extending, closing, reporting and moderating. Public. |
| `Application\AdPhotos` | The photos of an ad. Public. |
| `Application\AdBoard` | Reading an ad, its place, the lists and the search. Public. |
| `Application\AdResponses` | Responding, accepting, declining and withdrawing. Public. |
| `Application\AdUpkeep` | The sweep, the purge and the deletion of ads. Public. |
| `Application\AdSchema` | The schema.org `Product` and `Offer` of an ad. Public. |
| `Domain\Category\Categories` | The categories of the configuration. Public. |
| `Domain\Place\MeetingPlaces` | The public places of the configuration. Public. |
| `Infrastructure\Console\SweepCommand` | `phil:classifieds:sweep`. |
| `Infrastructure\Console\PurgeCommand` | `phil:classifieds:purge`. |
| `Infrastructure\Twig\ClassifiedsExtension` | The functions and filters of the templates. |

## Application

| Type | Role |
|---|---|
| `AdContent` | What an author writes in an ad. |
| `AdPage` | One page of a search, with `more` and `partial`. |
| `PhotoImage` | The address and the size of a photo shown. |
| `SweepResult` | How many ads a sweep expired, and how many authors it reminded. |
| `Contract\PhotoStore`, `Contract\HandoverEvents`, `Contract\SuspendedMembers` | The ports: see the [extension points](extension-points.md). |
| `AdRules`, `AdChanges` | What the services share; not for the application. |

## Domain

| Type | Role |
|---|---|
| `Model\Ad`, `Model\AdResponse` | The two entities. |
| `AdDetails` | What an ad adds to its listing: category, description, price, fields, event, public places. |
| `Description` | 10 to 5,000 characters of text. |
| `Price`, `PriceKind` | An amount of `phil/money`, free, to swap, or not stated. |
| `Photo` | A photo and the text that says what it shows. |
| `HandoverEvent`, `EventHandover`, `Hours` | An event of the site, the one an ad names, and when its author is there. |
| `Outcome` | Sold, given, swapped or withdrawn. |
| `DeclineReason` | Declined by the author, or because the ad closed. |
| `AdQuery` | A search. |
| `Category\Category`, `Category\Field`, `Category\RiskNotice` | A category, one of its fields, and its warning. |
| `Category\CategoriesFactory` | The categories, read from the configuration. |
| `Place\MeetingPlace` | A public place proposed for the handover. |
| `Contract\AdRepository`, `Contract\AdResponseRepository` | The stores. |
| `Event\*` | See the [events](extension-points.md#events). |

## Exceptions

Every exception of the bundle implements `Domain\Exception\ClassifiedsException`; those of `phil/listings` — an
`InvalidListing`, a `ForbiddenTransition`, a `ResponseRefused` — pass through as they are.

| Exception | When |
|---|---|
| `InvalidAd` | The site refuses what the author wrote: its `problem` is an `AdProblem`, its `field` the field at fault. |
| `InvalidQuery` | A search or a page is out of bounds. |
| `InvalidCategory` | The configuration of the categories is wrong. |
| `InvalidMeetingPlace` | The configuration of the meeting places is wrong. |
| `UnknownAd`, `UnknownResponse` | There is none, or the member may not see it. |
| `ConcurrentChange` | The ad changed since it was read, or the identifier is taken. |

## Adapters

| Type | Role |
|---|---|
| `Infrastructure\Doctrine\DoctrineAdRepository`, `Infrastructure\Doctrine\DoctrineAdResponseRepository` | The stores, in `phil_classifieds_ad` and `phil_classifieds_response`. |
| `Infrastructure\Doctrine\BinaryKeysListener` | Identifiers compare byte for byte on MySQL and MariaDB. |
| `Integration\Media\MediaPhotoStore` | The photos in `phil/media-bundle`. |
| `Integration\Calendar\CalendarHandoverEvents` | The events of `phil/calendar-bundle`. |
| `Integration\Privacy\AdsPrivacy` | The requests of `phil/privacy-bundle`. |
