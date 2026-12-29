<!-- phil-dev source-sha256=f4c2548b2de8ad0c90e2b8eb3ba06168e81b5c38de1461c1193d6964991ffa23 -->
# Référence

| Type | Sorte | Rôle |
|---|---|---|
| `PhilDirectoryBundle` | `final class`, `AbstractBundle` | Alias `phil_directory` ; la configuration, ce qui est ajouté au préalable |
| `Domain\Model\Listing` | entité Doctrine | La racine : genre, auteur, rédacteurs, qui la trouve (`HasIndexingConsent`) |
| `Domain\Model\ListingDimension` | entité Doctrine | Une version, une étape et une locale d'une fiche |
| `Domain\ValueObject\ListingId` | `final readonly class` | L'UUID d'une fiche |
| `Domain\Exception\ListingRefused` | `DomainException`, `DomainError` | Une action que l'acteur n'a pas le droit de faire |
| `Domain\Capability\*Capable`, `*Trait` | interfaces et traits | Contact, adresse, position, liens, auteur de la version |
| `Application\Directory` | `final readonly class` | Chaque action sur les fiches |
| `Application\Actor` | `final readonly class` | Qui agit : un identifiant d'utilisateur, administrateur ou non |
| `Application\Genre`, `Genres` | `final readonly class` | Les genres de la configuration |
| `Application\Relation`, `Relations` | `final readonly class` | Les relations entre genres de la configuration |
| `Application\RelatedListings` | `final readonly class` | Les fiches liées à une fiche par une relation, dans un sens |
| `Application\ListingPage`, `ListingVersion` | `final readonly class` | Une page publiée, une ligne de l'historique |
| `Application\UserErasure` | interface | Efface l'identifiant d'un utilisateur des fiches et de leurs versions |
| `Application\RelatedLookup` | interface | Les fiches d'un genre dont les lignes actives nomment une fiche sous une relation |
| `Application\Capability\*Pipeline` | association de données, fusion, normalisation | Les cinq capacités dans content-bundle |
| `Infrastructure\Doctrine\BinaryKeysListener` | écouteur | `genre`, `author` et `edited_by` en `utf8mb4_bin` sur MySQL et MariaDB, au `loadClassMetadata` de l'ORM après l'écouteur de mappage de content-bundle ([installation.md](installation.md#collation-des-clés)) |
| `Infrastructure\Doctrine\*CapabilityMapping` | association de capacité | Les colonnes des cinq capacités |
| `Infrastructure\Doctrine\DoctrineUserErasure` | `final readonly class` | `UserErasure` sur l'ORM Doctrine |
| `Infrastructure\Doctrine\DoctrineRelatedLookup` | `final readonly class` | `RelatedLookup` sur l'ORM Doctrine |
| `Infrastructure\Privacy\DirectoryPrivacy` | `final readonly class` | L'exportation et l'effacement de `phil/privacy-bundle`, module `directory` |
| `Infrastructure\Security\Actors` | `final readonly class` | L'acteur de la requête courante |
| `Infrastructure\Security\ListingVoter` | *voter* | `phil_directory.edit`, `.editors`, `.publish` |
| `Infrastructure\Form\ListingType`, `EditorsType` | types de formulaire | Une fiche ; ses rédacteurs et qui la trouve |
| `Infrastructure\Http\DirectoryController` | contrôleur | Les sept pages |
| `Infrastructure\Http\PageQuery` | objet-valeur | La page d'une liste, lue dans la chaîne de requête par `#[MapQueryString]` dans ses bornes |
| `Infrastructure\Routing\DirectoryRoutes` | chargeur de routes | `phil_directory` |
| `Infrastructure\Sitemap\DirectoryUrlProvider` | fournisseur d'URL | Une section du plan du site par genre |
| `Infrastructure\DependencyInjection\DirectoryServices` | `final class` | Enregistre les services |
