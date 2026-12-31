<!-- phil-dev source-sha256=8b136a8de505ad4ffb678e31c60859936832c73fd7fad8fcedf6078749b55ee5 -->
# Référence

| Type | Nature | Rôle |
|---|---|---|
| `PhilMediaBundle` | `final class`, `AbstractBundle` | Alias `phil_media` |
| `Domain\Model\Media`, `MediaVersion`, `MediaCollection` | entités | Un média ; un fichier précédent ; une collection |
| `Domain\ValueObject\FileInfo` | valeur | Le nom, le type de média, la taille et les dimensions d'un fichier |
| `Domain\ValueObject\MediaId` | valeur | L'identifiant d'un média, tel que le contient une colonne `phil_media` |
| `Domain\Media\AiDisclosure` | enum | `None`, `Assisted`, `Generated` |
| `Domain\Media\DeclaredField` | enum | Ce que des personnes ont déclaré d'un média et qu'un nouveau fichier peut rendre faux : `Title`, `Alt`, `Credit`, `License`, `AiDisclosure` |
| `Domain\Repository\MediaRepository` | interface | Enregistrer, trouver, lister |
| `Domain\Exception\MediaException`, `InvalidMedia`, `MediaStorageFailed`, `MediaInUse` | exceptions | Tout ce que lance le bundle |
| `Application\MediaLibrary` | `final readonly class` | Téléverser, remplacer, supprimer, lire (en entier, comme un flux ou copié vers un chemin), rendre ; `addressMark()`, ce avec quoi change l'adresse d'un format |
| `Application\ImageFormat`, `RenderBox` | valeurs | Un format : ses transformations, sa qualité et ses largeurs plus étroites, et l'empreinte `fingerprint()` sous laquelle ses rendus sont gardés ; la partie d'une image que garde une vignette et la taille rendue |
| `Application\Transform\Transformer` | interface | Une transformation : le `Step` qu'elle dessine sur la `Geometry` d'une image, et sa définition |
| `Application\Transform\Thumbnail`, `Crop`, `Resize`, `Widen`, `Heighten`, `Expand` | valeurs | Les transformations |
| `Application\Transform\Transformers` | `final class` | Les transformations lues depuis leur configuration ; `TYPES` |
| `Application\Transform\Geometry`, `Step` | valeurs | La taille et le point focal d'une image ; une partie de celle-ci dessinée sur un nouveau canevas |
| `Application\UrlSigner` | `final readonly class` | Signe et vérifie les URL |
| `Application\MediaReferences`, `MediaReference`, `DeleteBehaviour` | interface, valeur, enum | Les enregistrements qui montrent un média, colonne par colonne, et ce que leur fait une suppression |
| `Application\MediaSchema` | `final class` | Le média sous forme de données schema.org |
| `Application\MediaStorage`, `ImageProcessor` | interfaces | Où les fichiers sont gardés ; comment les images sont rendues |
| `Application\Contract\SvgPurifier` | interface | Comment une image SVG est purifiée avant d'être gardée |
| `Application\Contract\StreamingMediaStorage` | interface | Un stockage qui lit aussi un fichier comme un flux ; facultatif |
| `Application\Contract\NamedMediaStorage` | interface | Un stockage à qui l'on donne le nom sous lequel chaque original a été envoyé ; facultatif |
| `Application\Contract\DeclaredSourceType` | interface | Comment un média déclare comment il a été fait, comme l'adresse d'un type de source numérique de l'IPTC |
| `Application\Contract\DeclaredDataMining` | interface | Si la fouille d'un média est réservée, comme l'adresse d'un terme PLUS, avec ses autres contraintes |
| `Application\Contract\DerivedFiles` | interface | Les fichiers qu'un autre paquet tire d'un média et conserve lui-même, supprimés avec le média |
| `Application\Contract\ListingMediaStorage` | interface | Un stockage qui nomme aussi les fichiers d'un dossier ; facultatif |
| `Application\DerivedFilesOwners` | `final readonly class` | Les paquets qui tirent des fichiers des médias, sollicités ensemble |
| `Application\MediaPurge`, `PurgeReport` | `final readonly class`, valeur | La purge des fichiers dérivés orphelins et des originaux publics périmés, et ce qu'elle a fait |
| `Application\Message\PurgeMedia` | message | Ce qu'envoie l'horaire `phil_media` |
| `Domain\Model\DerivedFilesDeletion` | entité | Une suppression de fichiers dérivés encore due, ses essais et son dernier échec |
| `Domain\Repository\DerivedFilesDeletionRepository` | interface | Les suppressions de fichiers dérivés encore dues |
| `Infrastructure\Doctrine\DoctrineDerivedFilesDeletionRepository` | adaptateur | La table `phil_media_derived_deletion` |
| `Infrastructure\Messenger\PurgeMediaHandler` | gestionnaire de message | Lance la purge sur `PurgeMedia` |
| `Infrastructure\Scheduler\MediaSchedule` | fournisseur d'horaire | `phil_media` : la purge à chaque période depuis une heure UTC |
| `Infrastructure\Console\PurgeCommand` | commande de console | `phil:media:purge` : la purge, tout de suite |
| `Application\Xmp\SourceTypeXmp` | `final class` | Le paquet XMP d'un type de source numérique, d'un terme de fouille de données, ou des deux, écrit dans une image JPEG, PNG, WebP ou AVIF rendue par `write()` et `embed()` ; `XMP_PROPERTY`, `XMP_NAMESPACE`, `DATA_MINING_PROPERTY`, `PLUS_NAMESPACE`, `MAX_CONSTRAINTS` |
| `Infrastructure\CreationDisclosure\CreationDisclosureSourceType` | adaptateur | Le type déclaré avec `phil/creation-disclosure`, un type retiré comme son remplaçant |
| `Infrastructure\Storage\FilesystemStorage` | adaptateur | Un répertoire |
| `Infrastructure\Storage\FlysystemStorage` | adaptateur | Un système de fichiers Flysystem : local, S3, SFTP |
| `Infrastructure\Storage\OverlayMediaStorage` | adaptateur | Le stockage d'un site d'essai, par-dessus les originaux du site public, seulement lus |
| `Infrastructure\Image\GdImageProcessor` | adaptateur | GD, avec une limite de pixels et des encodeurs binaires facultatifs |
| `Infrastructure\Image\BinaryEncoder` | `final readonly class` | `cwebp` ou `avifenc`, trouvés dans le `PATH` ou nommés |
| `Infrastructure\Image\VipsImageProcessor` | adaptateur | libvips par `vips` et `vipsheader`, trouvés dans le `PATH` ou nommés |
| `Infrastructure\Image\ImageProcessors` | `final class` | Le traitement que choisit la configuration : GD, libvips, ou libvips quand il est trouvé |
| `Infrastructure\Svg\SanitizingSvgPurifier` | adaptateur | `phil/svg-sanitizer`, puis `SvgMinifier` |
| `Infrastructure\Svg\SvgMinifier` | `final readonly class` | Commentaires, `metadata` et blancs retirés, coordonnées arrondies |
| `Infrastructure\Doctrine\DoctrineMediaRepository` | adaptateur | Doctrine ORM |
| `Infrastructure\Doctrine\BinaryKeysListener` | écouteur | Les clés des tables en `utf8mb4_bin` sur MySQL et MariaDB, au `loadClassMetadata` de l'ORM ([installation.md](installation.md#collation-des-clés)) |
| `Infrastructure\Doctrine\MediaType` | type DBAL | Le type de colonne `phil_media` |
| `Infrastructure\Doctrine\DoctrineMediaReferences` | adaptateur | Les colonnes `phil_media` des entités mappées |
| `Infrastructure\Validator\MediaFile`, `MediaFileValidator` | contrainte | Existence, collections et types de médias |
| `Infrastructure\Twig\Component\Img`, `Picture` | composants Twig | `PhilMedia:Img`, `PhilMedia:Picture` |
| `Infrastructure\Twig\ResponsiveImages`, `ImageCandidates` | service, valeur | L'URL, le `srcset` et la taille de chaque type de fichier ; l'aperçu et sa position ; le préchargement d'une image prioritaire |
| `Infrastructure\Console\OrientationCommand` | commande de console | `phil:media:orientation` : corrige les photos gardées couchées avant 0.8.0 |
| `Domain\Media\Orientation` | `enum` | Les huit orientations d'une photo, telles que l'EXIF les numérote |
| `Infrastructure\Console\PlaceholdersCommand` | commande de console | `phil:media:placeholders` : un aperçu minuscule pour les images gardées sans aperçu |
| `Infrastructure\Admin\MediaAdminController` | contrôleur | L'explorateur de fichiers et son sélecteur, greffés sur les tableaux de bord d'EasyAdmin par `#[AdminRoute]` ; ses routes (`INDEX_ROUTE` à `DELETE_ROUTE`), `ID`, `VIEWS`, `OUTCOMES` |
| `Infrastructure\Admin\PageQuery` | objet-valeur | La page d'une liste, lue dans la chaîne de requête par `#[MapQueryString]` dans ses bornes |
| `Infrastructure\Admin\ExplorerAccess` | service | Qui peut utiliser l'explorateur, selon l'attribut configuré, et si un formulaire en provient, selon son origine et le jeton CSRF sans état `phil_media_explorer` |
| `Infrastructure\DependencyInjection\CsrfProtectionPass` | passe de compilation | Arrête le conteneur avec un message qui dit quoi changer quand `framework.csrf_protection` vaut false |
| `Infrastructure\Form\MediaPickerType` | type de formulaire | Le champ qui ouvre le sélecteur |
| `Infrastructure\EasyAdmin\MediaField`, `MediaFieldConfigurator` | champ EasyAdmin | Un média dans un contrôleur CRUD |
| `Infrastructure\EasyAdmin\MediaAdmin` | `final class` | L'explorateur de fichiers dans un back-office EasyAdmin : `menuItem()`, `dashboardRoute()`, `routes()`, `ROUTES`, `LAYOUT` |
| `Infrastructure\Profiler\MediaDataCollector`, `MediaTrace`, `MediaReport`, `TraceableMediaStorage`, `TraceableImageProcessor` | profileur | Le panneau des médias, en mode débogage |
| `Infrastructure\Http\MediaController` | contrôleur | Les URL signées ; `INLINE_TYPES`, les types qu'un navigateur peut afficher, audio et vidéo compris, sans la politique « contenu d'usager » ; `ATTACHMENT_EXTENSIONS` et `ATTACHMENT_TYPES`, les fichiers toujours téléchargés, même d'un type que la politique affiche (`.csv`, `.srt`, `.wasm`, `.mov`) ; les images SVG purifiées en `image/svg+xml` |
| `Infrastructure\Twig\MediaExtension` | fonctions Twig | `media_url()` (le fichier, un format, une largeur plus étroite), `media_schema()`, `media_source()` ; `signed()`, l'URL d'une version connue par son identifiant |
| `Infrastructure\UxImage\MediaImageProvider`, `MediaImageProviderFactory` | fournisseur de Symfony UX Image | `phil-media://default` : les formats de la médiathèque à leurs URL signées, une largeur ramenée à une largeur déclarée |
