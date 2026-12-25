<!-- phil-dev source-sha256=d05579dc948acb119c97863e52cce11b69f1d8903bbfe40fef61f80a105bd4d7 -->
# Référence

Chaque type public du paquet, avec son rôle. Les noms sont relatifs à `Phil\ClassifiedsBundle`.

## Services

| Service | Rôle |
|---|---|
| `Application\Ads` | Écrire, soumettre, modifier, prolonger, fermer, signaler et modérer. Public. |
| `Application\AdPhotos` | Les photos d'une annonce. Public. |
| `Application\AdBoard` | Lire une annonce, son lieu, les listes et la recherche. Public. |
| `Application\AdResponses` | Répondre, accepter, refuser et retirer. Public. |
| `Application\AdUpkeep` | Le balayage, la purge et la suppression d'annonces. Public. |
| `Application\AdSchema` | Le `Product` et l'`Offer` schema.org d'une annonce. Public. |
| `Domain\Category\Categories` | Les catégories de la configuration. Public. |
| `Domain\Place\MeetingPlaces` | Les lieux publics de la configuration. Public. |
| `Infrastructure\Console\SweepCommand` | `phil:classifieds:sweep`. |
| `Infrastructure\Console\PurgeCommand` | `phil:classifieds:purge`. |
| `Infrastructure\Twig\ClassifiedsExtension` | Les fonctions et les filtres des gabarits. |

## Application

| Type | Rôle |
|---|---|
| `AdContent` | Ce qu'un auteur écrit dans une annonce. |
| `AdPage` | Une page de recherche, avec `more` et `partial`. |
| `PhotoImage` | L'adresse et la taille d'une photo montrée. |
| `SweepResult` | Combien d'annonces un balayage a expirées, et combien d'auteurs il a prévenus. |
| `Contract\PhotoStore`, `Contract\HandoverEvents`, `Contract\SuspendedMembers` | Les ports : voir les [points d'extension](extension-points.md). |
| `AdRules`, `AdChanges` | Ce que les services partagent ; pas pour l'application. |

## Contexte des annonces (`Domain`)

| Type | Rôle |
|---|---|
| `Model\Ad`, `Model\AdResponse` | Les deux entités. |
| `AdDetails` | Ce qu'une petite annonce ajoute : catégorie, description, prix, champs, événement, lieux publics. |
| `Description` | De 10 à 5 000 caractères de texte. |
| `Price`, `PriceKind` | Un montant de `phil/money`, à donner, à échanger ou à convenir. |
| `Photo` | Une photo et le texte qui dit ce qu'elle montre. |
| `HandoverEvent`, `EventHandover`, `Hours` | Un événement du site, celui que nomme une annonce, et quand son auteur y est. |
| `Outcome` | Vendue, donnée, échangée ou retirée. |
| `DeclineReason` | Refusée par l'auteur, ou parce que l'annonce a fermé. |
| `AdQuery` | Une recherche. |
| `Category\Category`, `Category\Field`, `Category\RiskNotice` | Une catégorie, un de ses champs, et son avertissement. |
| `Category\CategoriesFactory` | Les catégories, lues de la configuration. |
| `Place\MeetingPlace` | Un lieu public proposé pour la remise. |
| `Contract\AdRepository`, `Contract\AdResponseRepository` | Les stockages. |
| `Event\*` | Voir les [événements](extension-points.md#événements). |

## Exceptions

Toutes les exceptions du bundle implémentent `Domain\Exception\ClassifiedsException` ; celles de `phil/listings` — un
`InvalidListing`, un `ForbiddenTransition`, un `ResponseRefused` — passent telles quelles.

| Exception | Quand |
|---|---|
| `InvalidAd` | Le site refuse ce que l'auteur a écrit : son `problem` est un `AdProblem`, son `field` le champ en cause. |
| `InvalidQuery` | Une recherche ou une page est hors des bornes. |
| `InvalidCategory` | La configuration des catégories est fautive. |
| `InvalidMeetingPlace` | La configuration des lieux de rencontre est fautive. |
| `UnknownAd`, `UnknownResponse` | Il n'y en a pas, ou le membre ne peut pas la voir. |
| `ConcurrentChange` | L'annonce a changé depuis sa lecture, ou l'identifiant est pris. |

## Adaptateurs

| Type | Rôle |
|---|---|
| `Infrastructure\Doctrine\DoctrineAdRepository`, `Infrastructure\Doctrine\DoctrineAdResponseRepository` | Les stockages, dans `phil_classifieds_ad` et `phil_classifieds_response`. |
| `Infrastructure\Doctrine\BinaryKeysListener` | Les identifiants se comparent octet par octet sur MySQL et MariaDB. |
| `Integration\Media\MediaPhotoStore` | Les photos dans `phil/media-bundle`. |
| `Integration\Calendar\CalendarHandoverEvents` | Les événements de `phil/calendar-bundle`. |
| `Integration\Privacy\AdsPrivacy` | Les demandes de `phil/privacy-bundle`. |
