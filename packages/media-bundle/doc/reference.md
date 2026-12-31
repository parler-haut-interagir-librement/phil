# Reference

| Type | Kind | Role |
|---|---|---|
| `PhilMediaBundle` | `final class`, `AbstractBundle` | Alias `phil_media` |
| `Domain\Model\Media`, `MediaVersion`, `MediaCollection` | entities | A medium; a previous file; a collection |
| `Domain\ValueObject\FileInfo` | value | A file's name, media type, size and dimensions |
| `Domain\ValueObject\MediaId` | value | A medium's identifier, as a `phil_media` column holds it |
| `Domain\Media\AiDisclosure` | enum | `None`, `Assisted`, `Generated` |
| `Domain\Media\DeclaredField` | enum | What people declared of a medium and a new file may make false: `Title`, `Alt`, `Credit`, `License`, `AiDisclosure` |
| `Domain\Repository\MediaRepository` | interface | Saving, finding, listing |
| `Domain\Exception\MediaException`, `InvalidMedia`, `MediaStorageFailed`, `MediaInUse` | exceptions | Everything the bundle throws |
| `Application\MediaLibrary` | `final readonly class` | Upload, replace, delete, read — whole, as a stream or copied to a path —, render; `addressMark()`, what the address of a format changes with |
| `Application\ImageFormat`, `RenderBox` | values | A format: its transformations, quality and narrower widths, and the `fingerprint()` its renderings are kept under; the part of an image a thumbnail keeps and the size rendered |
| `Application\Transform\Transformer` | interface | One transformation: the `Step` it draws on an image's `Geometry`, and its definition |
| `Application\Transform\Thumbnail`, `Crop`, `Resize`, `Widen`, `Heighten`, `Expand` | values | The transformations |
| `Application\Transform\Transformers` | `final class` | Transformations read from their configuration; `TYPES` |
| `Application\Transform\Geometry`, `Step` | values | An image's size and focal point; a part of it drawn on a new canvas |
| `Application\UrlSigner` | `final readonly class` | Signs and verifies URLs |
| `Application\MediaReferences`, `MediaReference`, `DeleteBehaviour` | interface, value, enum | The records that show a medium, column by column, and what a deletion does to them |
| `Application\MediaSchema` | `final class` | The medium as schema.org data |
| `Application\MediaStorage`, `ImageProcessor` | interfaces | Where files are kept; how images are rendered |
| `Application\Contract\SvgPurifier` | interface | How an SVG image is purified before it is kept |
| `Application\Contract\StreamingMediaStorage` | interface | A storage that also reads a file as a stream; optional |
| `Application\Contract\NamedMediaStorage` | interface | A storage told the name each original was sent under; optional |
| `Application\Contract\DeclaredSourceType` | interface | How a medium declares it was made, as the address of an IPTC digital source type |
| `Application\Contract\DeclaredDataMining` | interface | Whether the mining of a medium is reserved, as the address of a PLUS term, with its other constraints |
| `Application\Contract\DerivedFiles` | interface | Files another package derives from a medium and keeps itself, deleted with the medium |
| `Application\Contract\ListingMediaStorage` | interface | A storage that also names the files of a folder; optional |
| `Application\DerivedFilesOwners` | `final readonly class` | The packages that derive files from media, asked together |
| `Application\MediaPurge`, `PurgeReport` | `final readonly class`, value | The purge of orphaned derived files and stale public originals, and what it did |
| `Application\Message\PurgeMedia` | message | What the schedule `phil_media` sends |
| `Domain\Model\DerivedFilesDeletion` | entity | A deletion of derived files still owed, its attempts and last failure |
| `Domain\Repository\DerivedFilesDeletionRepository` | interface | The deletions of derived files still owed |
| `Infrastructure\Doctrine\DoctrineDerivedFilesDeletionRepository` | adapter | The table `phil_media_derived_deletion` |
| `Infrastructure\Messenger\PurgeMediaHandler` | message handler | Runs the purge on `PurgeMedia` |
| `Infrastructure\Scheduler\MediaSchedule` | schedule provider | `phil_media`: the purge every period from a UTC time |
| `Infrastructure\Console\PurgeCommand` | console command | `phil:media:purge`: the purge, at once |
| `Application\Xmp\SourceTypeXmp` | `final class` | The XMP packet of a digital source type, a data mining term, or both, written into a rendered JPEG, PNG, WebP or AVIF image by `write()` and `embed()`; `XMP_PROPERTY`, `XMP_NAMESPACE`, `DATA_MINING_PROPERTY`, `PLUS_NAMESPACE`, `MAX_CONSTRAINTS` |
| `Infrastructure\CreationDisclosure\CreationDisclosureSourceType` | adapter | The type declared with `phil/creation-disclosure`, a retired one as its replacement |
| `Infrastructure\Storage\FilesystemStorage` | adapter | A directory |
| `Infrastructure\Storage\FlysystemStorage` | adapter | A Flysystem filesystem: local, S3, SFTP |
| `Infrastructure\Storage\OverlayMediaStorage` | adapter | The storage of a test site, over the originals of the public one, only read |
| `Infrastructure\Image\GdImageProcessor` | adapter | GD, with a pixel limit and optional binary encoders |
| `Infrastructure\Image\BinaryEncoder` | `final readonly class` | `cwebp` or `avifenc`, found on the `PATH` or named |
| `Infrastructure\Image\VipsImageProcessor` | adapter | libvips through `vips` and `vipsheader`, found on the `PATH` or named |
| `Infrastructure\Image\ImageProcessors` | `final class` | The processor the configuration chooses: GD, libvips, or libvips when found |
| `Infrastructure\Svg\SanitizingSvgPurifier` | adapter | `phil/svg-sanitizer`, then `SvgMinifier` |
| `Infrastructure\Svg\SvgMinifier` | `final readonly class` | Comments, `metadata` and whitespace dropped, coordinates rounded |
| `Infrastructure\Doctrine\DoctrineMediaRepository` | adapter | Doctrine ORM |
| `Infrastructure\Doctrine\BinaryKeysListener` | listener | The keys of the tables in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata` ([installation.md](installation.md#collation-of-the-keys)) |
| `Infrastructure\Doctrine\MediaType` | DBAL type | The column type `phil_media` |
| `Infrastructure\Doctrine\DoctrineMediaReferences` | adapter | The `phil_media` columns of the mapped entities |
| `Infrastructure\Validator\MediaFile`, `MediaFileValidator` | constraint | Existence, collections and media types |
| `Infrastructure\Twig\Component\Img`, `Picture` | Twig components | `PhilMedia:Img`, `PhilMedia:Picture` |
| `Infrastructure\Twig\ResponsiveImages`, `ImageCandidates` | service, value | Each file type's URL, `srcset` and size; the placeholder and its position; the preload of a priority image |
| `Infrastructure\Console\OrientationCommand` | console command | `phil:media:orientation`: corrects the photos kept on their side before 0.8.0 |
| `Domain\Media\Orientation` | `enum` | The eight orientations of a photo, as EXIF numbers them |
| `Infrastructure\Console\PlaceholdersCommand` | console command | `phil:media:placeholders`: a tiny preview for the images kept without one |
| `Infrastructure\Admin\MediaAdminController` | controller | The file explorer and its picker, grafted on EasyAdmin's dashboards by `#[AdminRoute]`; its routes (`INDEX_ROUTE` to `DELETE_ROUTE`), `ID`, `VIEWS`, `OUTCOMES` |
| `Infrastructure\Admin\PageQuery` | value object | The page of a list, read from the query string by `#[MapQueryString]` within its bounds |
| `Infrastructure\Admin\ExplorerAccess` | service | Who may use the explorer, by the configured attribute, and whether a form comes from it, by its origin and the stateless CSRF token `phil_media_explorer` |
| `Infrastructure\DependencyInjection\CsrfProtectionPass` | compiler pass | Stops the container with a message that says what to change when `framework.csrf_protection` is false |
| `Infrastructure\Form\MediaPickerType` | form type | The field that opens the picker |
| `Infrastructure\EasyAdmin\MediaField`, `MediaFieldConfigurator` | EasyAdmin field | A medium in a CRUD controller |
| `Infrastructure\EasyAdmin\MediaAdmin` | `final class` | The file explorer in an EasyAdmin back office: `menuItem()`, `dashboardRoute()`, `routes()`, `ROUTES`, `LAYOUT` |
| `Infrastructure\Profiler\MediaDataCollector`, `MediaTrace`, `MediaReport`, `TraceableMediaStorage`, `TraceableImageProcessor` | profiler | The media panel, in debug |
| `Infrastructure\Http\MediaController` | controller | The signed URLs; `INLINE_TYPES`, the types a browser is let show, audio and video included, without the policy of user content; `ATTACHMENT_EXTENSIONS` and `ATTACHMENT_TYPES`, the files always downloaded, the policy's inline types included (`.csv`, `.srt`, `.wasm`, `.mov`); purified SVG images as `image/svg+xml` |
| `Infrastructure\Twig\MediaExtension` | Twig functions | `media_url()` — the file, a format, a narrower width —, `media_schema()`, `media_source()`; `signed()`, the URL of a version known by its identifier |
| `Infrastructure\UxImage\MediaImageProvider`, `MediaImageProviderFactory` | Symfony UX Image provider | `phil-media://default`: the formats of the library at their signed URLs, a width brought to a declared one |
