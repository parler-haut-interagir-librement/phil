<!-- phil-dev source-sha256=1ed0558913a822c8bd795068c5deaf6cc5eeec88e865c02f3de7426037ccc81e -->
# Référence

| Type | Sorte | Rôle |
|---|---|---|
| `PhilDirectoryBundle` | `final class`, `AbstractBundle` | Alias `phil_directory` ; la configuration, ce qui est ajouté au préalable |
| `Domain\Model\Listing` | entité Doctrine | La racine : genre, auteur, rédacteurs, qui la trouve (`HasIndexingConsent`), si elle est fermée ou cachée, quand elle a été rédigée et confirmée pour la dernière fois |
| `Domain\Model\ListingDimension` | entité Doctrine | Une version, une étape et une locale d'une fiche |
| `Domain\Model\ListingClaim` | entité Doctrine | La demande d'une personne sur une fiche : sa preuve, où elle en est, la réponse |
| `Domain\Enum\ClaimStatus`, `ClaimRole`, `FormerAuthor` | énumérations | Où en est une demande ; ce qu'une demande acceptée fait de la personne, et de l'auteur précédent |
| `Domain\Repository\ClaimRepository` | interface | Les demandes sur les fiches |
| `Domain\ValueObject\ClaimId`, `Words` | `final readonly class` | L'UUID d'une demande ; ce qu'une personne écrit à une autre, de 1 à 2000 caractères |
| `Domain\ValueObject\ListingId` | `final readonly class` | L'UUID d'une fiche |
| `Domain\Exception\ListingRefused` | `DomainException`, `DomainError` | Une action que l'acteur n'a pas le droit de faire |
| `Domain\Capability\*Capable`, `*Trait` | interfaces et traits | Contact, adresse, position, liens, ce que le genre ajoute, auteur de la version |
| `Application\Directory` | `final readonly class` | Chaque action sur les fiches |
| `Application\Actor` | `final readonly class` | Qui agit : un identifiant d'utilisateur, administrateur ou non |
| `Application\Genre`, `Genres` | `final readonly class` | Les genres de la configuration |
| `Application\Relation`, `Relations` | `final readonly class` | Les relations entre genres de la configuration |
| `Application\RelatedListings` | `final readonly class` | Les fiches liées à une fiche par une relation, dans un sens |
| `Application\ListingPage`, `ListingVersion` | `final readonly class` | Une page publiée, une ligne de l'historique |
| `Application\DraftRefusal`, `NearbyListing` | `final readonly class` | Pourquoi un brouillon a été refusé, et quand ; une fiche avec sa position et sa distance |
| `Application\Claim\Claims`, `ClaimObstacle` | `final readonly class`, énumération | Chaque action sur les demandes ; pourquoi une personne ne peut pas demander une fiche maintenant |
| `Application\Event\DraftRefused`, `ListingClaimed`, `ClaimDecided` | événements | Ce qu'une application annonce aux personnes ([claims-and-reports.md](claims-and-reports.md#les-demandes)) |
| `Application\GenreData` | `final readonly class` | Vérifie et lit ce qu'un genre ajoute : champs, catégories, heures d'ouverture, cartes de contact, prix |
| `Application\ListingCategory` | `final readonly class` | Une catégorie d'un genre, nommée dans une langue, avec sa profondeur |
| `Application\Import\ListingImporter` | `final readonly class` | Crée des fiches par lot ([import.md](import.md)) |
| `Application\Import\ImportedListing`, `ImportReport` | `final readonly class` | Une fiche à importer ; ce que l'importation a fait de chacune |
| `Application\Contract\ImportedListings` | interface | Les fiches qu'une importation a créées, par clé |
| `Application\Contract\GenreFields`, `GenreCategories`, `GenreHours`, `GenrePrices` | interfaces | D'où un genre tient ses champs, ses catégories, ses heures et ses prix |
| `Domain\ValueObject\ListingContact` | `final readonly class` | Une carte de contact d'une fiche, publique ou réservée, et le compte de sa personne |
| `Application\UserErasure` | interface | Efface l'identifiant d'un utilisateur des fiches et de leurs versions |
| `Application\RelatedLookup` | interface | Les fiches d'un genre dont les lignes actives nomment une fiche sous une relation |
| `Application\Capability\*Pipeline` | association de données, fusion, normalisation | Les six capacités dans content-bundle |
| `Infrastructure\Console\PurgeClaimsCommand` | commande | `phil:directory:purge-claims` : efface les preuves des demandes répondues depuis assez longtemps |
| `Infrastructure\Doctrine\BinaryKeysListener` | écouteur | `genre`, `author`, `import_key`, `claimant` et `edited_by` en `utf8mb4_bin` sur MySQL et MariaDB, au `loadClassMetadata` de l'ORM après l'écouteur de mappage de content-bundle ([installation.md](installation.md#collation-des-clés)) |
| `Infrastructure\Doctrine\*CapabilityMapping` | association de capacité | Les colonnes des six capacités |
| `Infrastructure\Doctrine\DoctrineUserErasure` | `final readonly class` | `UserErasure` sur l'ORM Doctrine |
| `Infrastructure\Doctrine\DoctrineRelatedLookup` | `final readonly class` | `RelatedLookup` sur l'ORM Doctrine |
| `Infrastructure\Doctrine\DoctrineImportedListings` | `final readonly class` | `ImportedListings` sur l'ORM Doctrine |
| `Infrastructure\Doctrine\DoctrineClaimRepository` | `final readonly class` | `ClaimRepository` sur l'ORM Doctrine |
| `Infrastructure\Moderation\ListingModerationTarget` | `final readonly class` | Les fiches dans la file de `phil/moderation-bundle`, type `directory.listing` |
| `Infrastructure\CustomFields\CustomGenreFields` | `final readonly class` | `GenreFields` sur `phil/custom-fields-bundle` |
| `Infrastructure\Taxonomy\TaxonomyGenreCategories` | `final readonly class` | `GenreCategories` sur `phil/taxonomy-bundle` |
| `Infrastructure\Taxonomy\AssignPublishedCategories` | écouteur | Met une fiche dans les catégories de la version publiée |
| `Infrastructure\OpeningHours\LibraryGenreHours` | `final readonly class` | `GenreHours` sur `phil/opening-hours` |
| `Infrastructure\Money\LibraryGenrePrices`, `PriceLine` | `final readonly class` | `GenrePrices` sur `phil/money` ; un prix : son libellé, son montant ou sa gratuité, sa note |
| `Infrastructure\Privacy\DirectoryPrivacy` | `final readonly class` | L'exportation et l'effacement de `phil/privacy-bundle`, module `directory` |
| `Infrastructure\Search\VisibleListings` | `final readonly class` | Retire les fiches non listées des résultats de `phil/search-bundle` |
| `Infrastructure\Security\Actors` | `final readonly class` | L'acteur de la requête courante |
| `Infrastructure\Security\ListingVoter` | *voter* | `phil_directory.edit`, `.editors`, `.publish` |
| `Infrastructure\Form\ListingType`, `EditorsType` | types de formulaire | Une fiche ; ses rédacteurs, qui la trouve et si elle est fermée |
| `Infrastructure\Form\ListingContactType`, `PriceLineType` | types de formulaire | Une carte de contact et un prix dans le formulaire d'une fiche |
| `Infrastructure\Http\DirectoryController` | contrôleur | Les pages d'un genre et d'une fiche |
| `Infrastructure\Form\WordsType`, `ClaimDecisionType`, `NearbyType` | types de formulaire | Ce qui s'écrit à une autre personne ; la réponse à une demande ; jusqu'où, et depuis quelle ville |
| `Infrastructure\Http\ClaimController`, `NearbyController` | contrôleurs | Les demandes d'un genre ; ses fiches par distance |
| `Infrastructure\Http\PageQuery` | objet-valeur | La page et la catégorie d'une liste, lues dans la chaîne de requête par `#[MapQueryString]` dans ses bornes |
| `Infrastructure\Routing\DirectoryRoutes` | chargeur de routes | `phil_directory` |
| `Infrastructure\Sitemap\DirectoryUrlProvider` | fournisseur d'URL | Une section du plan du site par genre |
| `Infrastructure\DependencyInjection\DirectoryServices` | `final class` | Enregistre les services |
