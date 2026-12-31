# Reference

| Type | Kind | Role |
|---|---|---|
| `PhilDirectoryBundle` | `final class`, `AbstractBundle` | Alias `phil_directory`; the configuration, what is prepended |
| `Domain\Model\Listing` | Doctrine entity | The root: genre, author, editors, who finds it (`HasIndexingConsent`), whether it is closed, when it was written |
| `Domain\Model\ListingDimension` | Doctrine entity | A version, stage and locale of a listing |
| `Domain\ValueObject\ListingId` | `final readonly class` | The UUID of a listing |
| `Domain\Exception\ListingRefused` | `DomainException`, `DomainError` | An action the actor may not take |
| `Domain\Capability\*Capable`, `*Trait` | interfaces and traits | Contact, address, location, related, what the genre adds, edited-by |
| `Application\Directory` | `final readonly class` | Every action on listings |
| `Application\Actor` | `final readonly class` | Who acts: a user identifier, administrator or not |
| `Application\Genre`, `Genres` | `final readonly class` | The genres of the configuration |
| `Application\Relation`, `Relations` | `final readonly class` | The relations between genres of the configuration |
| `Application\RelatedListings` | `final readonly class` | The listings related to one by one relation and one way |
| `Application\ListingPage`, `ListingVersion` | `final readonly class` | A published page, a line of the history |
| `Application\GenreData` | `final readonly class` | Checks and reads what a genre adds: fields, categories, opening hours |
| `Application\ListingCategory` | `final readonly class` | A category of a genre, named in a language, with its depth |
| `Application\Import\ListingImporter` | `final readonly class` | Creates listings in a batch ([import.md](import.md)) |
| `Application\Import\ImportedListing`, `ImportReport` | `final readonly class` | A listing to import; what the import did with each |
| `Application\Contract\ImportedListings` | interface | The listings an import created, by key |
| `Application\Contract\GenreFields`, `GenreCategories`, `GenreHours` | interfaces | Where a genre takes its fields, its categories and its hours |
| `Application\UserErasure` | interface | Erases a user's identifier from the listings and their versions |
| `Application\RelatedLookup` | interface | The listings of a genre whose live rows name a listing under a relation |
| `Application\Capability\*Pipeline` | data mapper, merger, normalizer | The six capabilities in content-bundle |
| `Infrastructure\Doctrine\BinaryKeysListener` | listener | `genre`, `author`, `import_key` and `edited_by` in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata` after the mapping listener of content-bundle ([installation.md](installation.md#collation-of-the-keys)) |
| `Infrastructure\Doctrine\*CapabilityMapping` | capability mapping | The columns of the six capabilities |
| `Infrastructure\Doctrine\DoctrineUserErasure` | `final readonly class` | `UserErasure` on the Doctrine ORM |
| `Infrastructure\Doctrine\DoctrineRelatedLookup` | `final readonly class` | `RelatedLookup` on the Doctrine ORM |
| `Infrastructure\Doctrine\DoctrineImportedListings` | `final readonly class` | `ImportedListings` on the Doctrine ORM |
| `Infrastructure\CustomFields\CustomGenreFields` | `final readonly class` | `GenreFields` on `phil/custom-fields-bundle` |
| `Infrastructure\Taxonomy\TaxonomyGenreCategories` | `final readonly class` | `GenreCategories` on `phil/taxonomy-bundle` |
| `Infrastructure\Taxonomy\AssignPublishedCategories` | listener | Puts a listing in the categories of the version published |
| `Infrastructure\OpeningHours\LibraryGenreHours` | `final readonly class` | `GenreHours` on `phil/opening-hours` |
| `Infrastructure\Privacy\DirectoryPrivacy` | `final readonly class` | The export and the erasure of `phil/privacy-bundle`, module `directory` |
| `Infrastructure\Search\VisibleListings` | `final readonly class` | Leaves the unlisted listings out of the results of `phil/search-bundle` |
| `Infrastructure\Security\Actors` | `final readonly class` | The actor of the current request |
| `Infrastructure\Security\ListingVoter` | voter | `phil_directory.edit`, `.editors`, `.publish` |
| `Infrastructure\Form\ListingType`, `EditorsType` | form types | A listing; its editors, who finds it and whether it is closed |
| `Infrastructure\Http\DirectoryController` | controller | The seven pages |
| `Infrastructure\Http\PageQuery` | value object | The page and the category of a list, read from the query string by `#[MapQueryString]` within its bounds |
| `Infrastructure\Routing\DirectoryRoutes` | route loader | `phil_directory` |
| `Infrastructure\Sitemap\DirectoryUrlProvider` | URL provider | One sitemap section per genre |
| `Infrastructure\DependencyInjection\DirectoryServices` | `final class` | Registers the services |
