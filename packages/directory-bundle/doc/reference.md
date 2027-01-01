# Reference

| Type | Kind | Role |
|---|---|---|
| `PhilDirectoryBundle` | `final class`, `AbstractBundle` | Alias `phil_directory`; the configuration, what is prepended |
| `Domain\Model\Listing` | Doctrine entity | The root: genre, author, editors, who finds it (`HasIndexingConsent`), whether it is closed or hidden, when it was written and last confirmed |
| `Domain\Model\ListingDimension` | Doctrine entity | A version, stage and locale of a listing |
| `Domain\Model\ListingClaim` | Doctrine entity | A person's claim on a listing: its proof, where it stands, the answer |
| `Domain\Enum\ClaimStatus`, `ClaimRole`, `FormerAuthor` | enums | Where a claim stands; what an accepted one makes of the person, and of the author before them |
| `Domain\Repository\ClaimRepository` | interface | The claims on the listings |
| `Domain\ValueObject\ClaimId`, `Words` | `final readonly class` | The UUID of a claim; what a person writes to another, 1 to 2000 characters |
| `Domain\ValueObject\ListingId` | `final readonly class` | The UUID of a listing |
| `Domain\Exception\ListingRefused` | `DomainException`, `DomainError` | An action the actor may not take |
| `Domain\Capability\*Capable`, `*Trait` | interfaces and traits | Contact, address, location, related, what the genre adds, edited-by |
| `Application\Directory` | `final readonly class` | Every action on listings |
| `Application\Actor` | `final readonly class` | Who acts: a user identifier, administrator or not |
| `Application\Genre`, `Genres` | `final readonly class` | The genres of the configuration |
| `Application\Relation`, `Relations` | `final readonly class` | The relations between genres of the configuration |
| `Application\RelatedListings` | `final readonly class` | The listings related to one by one relation and one way |
| `Application\ListingPage`, `ListingVersion` | `final readonly class` | A published page, a line of the history |
| `Application\DraftRefusal`, `NearbyListing` | `final readonly class` | Why a draft was refused, and when; a listing with its position and its distance |
| `Application\Claim\Claims`, `ClaimObstacle` | `final readonly class`, enum | Every action on claims; why a person may not claim a listing now |
| `Application\Event\DraftRefused`, `ListingClaimed`, `ClaimDecided` | events | What an application tells people of ([claims-and-reports.md](claims-and-reports.md#claims)) |
| `Application\GenreData` | `final readonly class` | Checks and reads what a genre adds: fields, categories, opening hours, contact cards, prices |
| `Application\ListingCategory` | `final readonly class` | A category of a genre, named in a language, with its depth |
| `Application\Import\ListingImporter` | `final readonly class` | Creates listings in a batch ([import.md](import.md)) |
| `Application\Import\ImportedListing`, `ImportReport` | `final readonly class` | A listing to import; what the import did with each |
| `Application\Contract\ImportedListings` | interface | The listings an import created, by key |
| `Application\Contract\GenreFields`, `GenreCategories`, `GenreHours`, `GenrePrices` | interfaces | Where a genre takes its fields, its categories, its hours and its prices |
| `Domain\ValueObject\ListingContact` | `final readonly class` | A contact card of a listing, public or reserved, and the account of its person |
| `Application\UserErasure` | interface | Erases a user's identifier from the listings and their versions |
| `Application\RelatedLookup` | interface | The listings of a genre whose live rows name a listing under a relation |
| `Application\Capability\*Pipeline` | data mapper, merger, normalizer | The six capabilities in content-bundle |
| `Infrastructure\Console\PurgeClaimsCommand` | console command | `phil:directory:purge-claims`: deletes the proofs of the claims answered long enough ago |
| `Infrastructure\Doctrine\BinaryKeysListener` | listener | `genre`, `author`, `import_key`, `claimant` and `edited_by` in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata` after the mapping listener of content-bundle ([installation.md](installation.md#collation-of-the-keys)) |
| `Infrastructure\Doctrine\*CapabilityMapping` | capability mapping | The columns of the six capabilities |
| `Infrastructure\Doctrine\DoctrineUserErasure` | `final readonly class` | `UserErasure` on the Doctrine ORM |
| `Infrastructure\Doctrine\DoctrineRelatedLookup` | `final readonly class` | `RelatedLookup` on the Doctrine ORM |
| `Infrastructure\Doctrine\DoctrineImportedListings` | `final readonly class` | `ImportedListings` on the Doctrine ORM |
| `Infrastructure\Doctrine\DoctrineClaimRepository` | `final readonly class` | `ClaimRepository` on the Doctrine ORM |
| `Infrastructure\Moderation\ListingModerationTarget` | `final readonly class` | The listings in the queue of `phil/moderation-bundle`, type `directory.listing` |
| `Infrastructure\CustomFields\CustomGenreFields` | `final readonly class` | `GenreFields` on `phil/custom-fields-bundle` |
| `Infrastructure\Taxonomy\TaxonomyGenreCategories` | `final readonly class` | `GenreCategories` on `phil/taxonomy-bundle` |
| `Infrastructure\Taxonomy\AssignPublishedCategories` | listener | Puts a listing in the categories of the version published |
| `Infrastructure\OpeningHours\LibraryGenreHours` | `final readonly class` | `GenreHours` on `phil/opening-hours` |
| `Infrastructure\Money\LibraryGenrePrices`, `PriceLine` | `final readonly class` | `GenrePrices` on `phil/money`; a price: its label, its amount or free, its note |
| `Infrastructure\Privacy\DirectoryPrivacy` | `final readonly class` | The export and the erasure of `phil/privacy-bundle`, module `directory` |
| `Infrastructure\Search\VisibleListings` | `final readonly class` | Leaves the unlisted listings out of the results of `phil/search-bundle` |
| `Infrastructure\Security\Actors` | `final readonly class` | The actor of the current request |
| `Infrastructure\Security\ListingVoter` | voter | `phil_directory.edit`, `.editors`, `.publish` |
| `Infrastructure\Form\ListingType`, `EditorsType` | form types | A listing; its editors, who finds it and whether it is closed |
| `Infrastructure\Form\ListingContactType`, `PriceLineType` | form types | A contact card and a price in the form of a listing |
| `Infrastructure\Http\DirectoryController` | controller | The pages of a genre and of a listing |
| `Infrastructure\Form\WordsType`, `ClaimDecisionType`, `NearbyType` | form types | What is written to another person; the answer to a claim; how far, and from which city |
| `Infrastructure\Http\ClaimController`, `NearbyController` | controllers | The claims of a genre; its listings by distance |
| `Infrastructure\Http\PageQuery` | value object | The page and the category of a list, read from the query string by `#[MapQueryString]` within its bounds |
| `Infrastructure\Routing\DirectoryRoutes` | route loader | `phil_directory` |
| `Infrastructure\Sitemap\DirectoryUrlProvider` | URL provider | One sitemap section per genre |
| `Infrastructure\DependencyInjection\DirectoryServices` | `final class` | Registers the services |
