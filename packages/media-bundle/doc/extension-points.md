# Extension points

What an application implements, replaces, configures or overrides. Each port is an alias that a service of the
application's own, aliased to the interface, replaces.

## Ports

### `MediaStorage`

`Phil\MediaBundle\Application\MediaStorage` — where files are kept, by key: `originals/{id}/{version}/{name}`,
`formats/{id}/…`. `FilesystemStorage` over `storage_dir`, or `FlysystemStorage` over the `filesystem` service. See
[Storage](storage.md).

| Method | Contract |
|---|---|
| `write(string $key, string $contents): void` | Keeps the file under the key, replacing any |
| `read(string $key): ?string` | Its contents, or `null` when there is none |
| `deletePrefix(string $prefix): void` | Deletes every file whose key starts so |

### `StreamingMediaStorage`

`Phil\MediaBundle\Application\Contract\StreamingMediaStorage` — optional, extends `MediaStorage`: a storage that reads a
file as a stream. Both adapters implement it; a storage that does not is read whole by
`MediaLibrary::readOriginal()` and `MediaLibrary::copyOriginalTo()`. See [Storage](storage.md#streaming).

| Method | Contract |
|---|---|
| `readStream(string $key): resource\|null` | The file as a readable stream at its start, or `null` when there is none; the caller closes it. A refused key is an `InvalidMedia`, a failure of the storage a `MediaStorageFailed` |

### `NamedMediaStorage`

`Phil\MediaBundle\Application\Contract\NamedMediaStorage` — optional, extends `MediaStorage`: a storage told the name
each original was sent under, which its key no longer carries since the key takes the extension of the detected type.
`MediaLibrary::upload()` and `replace()` write an original through it; a storage that does not implement it gets
`write()`. `ScanningMediaStorage` of `phil/upload-scan-bundle` implements it. See [Storage](storage.md).

| Method | Contract |
|---|---|
| `writeOriginal(string $key, string $contents, string $filename): void` | Keeps the original under the key; `$filename` is the name it was sent under, as the medium keeps it. A refused file is an `InvalidMedia`, a failure of the storage a `MediaStorageFailed` |

### `ImageProcessor`

`Phil\MediaBundle\Application\ImageProcessor` — draws a format. `GdImageProcessor` draws with GD and hands WebP and AVIF
to `cwebp` and `avifenc` when they are installed. See [Formats and URLs](formats.md#rendering).

| Method | Contract |
|---|---|
| `render(string $image, ImageFormat $format, array $focalPoint, string $type): string` | The image's bytes drawn to the format around the focal point — from 0 to 1 across and down —, in `webp`, `avif`, `jpeg` or `png` |

A processor of the application's own bounds what it decodes, as `GdImageProcessor` refuses an image larger than
`max_pixels` before decoding it: the files come from uploads. `VipsImageProcessor` is the other adapter, chosen by
`processor`.

### `DeclaredSourceType`

`Phil\MediaBundle\Application\Contract\DeclaredSourceType` — how a medium declares it was made, written into the XMP
of its renderings. `CreationDisclosureSourceType`, wired when `phil/creation-disclosure` is installed, reads the type
`Media::disclose()` kept. Without a service behind the port, renderings carry no metadata. See
[Metadata of the renderings](formats.md#metadata-of-the-renderings).

| Method | Contract |
|---|---|
| `uriOf(Media $media): ?string` | The address of an IPTC digital source type, `http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia`, or `null` when the medium declares none. An address outside the vocabulary is an `InvalidMedia` on rendering |

A service of the application's own declares types from elsewhere — a table of its own, the generative system that
made the image —; its result names the rendering's key, so it answers the same for the same medium.

### `DeclaredDataMining`

`Phil\MediaBundle\Application\Contract\DeclaredDataMining` — whether the text and data mining of a medium is reserved,
written into the XMP of its renderings beside its source type. The bundle wires no adapter: the application aliases the
interface to a service of its own, which the bundle then passes to `MediaLibrary` as its argument `dataMining`. Without
one, renderings carry no reservation. See [Data mining](formats.md#data-mining).

| Method | Contract |
|---|---|
| `uriOf(Media $media): ?string` | The address of a term of the PLUS vocabulary, `http://ns.useplus.org/ldf/vocab/DMI-PROHIBITED-AIMLTRAINING`, or `null` when the medium declares none. An address outside the vocabulary is an `InvalidMedia` on rendering |
| `constraintsOf(Media $media): ?string` | The other constraints, in words, or `null`; read only with a term. More than 4,000 characters, or text that is not UTF-8, is an `InvalidMedia` on rendering |

`DataMiningReservations::of()` of `phil/licensing-bundle` gives the reservation of a work, else the site's; its
`DataMining::uri()` and `constraints` answer the two methods. As for source types, the result names the rendering's key.

### `DerivedFiles`

`Phil\MediaBundle\Application\Contract\DerivedFiles` — files another package derives from a medium and keeps itself.
`MediaLibrary::delete()` calls each service tagged `phil_media.derived_files` — autoconfigured from the interface —
after it has removed the medium's record. `MediaRenditions` of `phil/audio-bundle` deletes the renditions and the
waveform of an audio file. See [Deleting](library.md#deleting).

| Method | Contract |
|---|---|
| `deleteFor(string $mediaId): void` | Deletes what is kept for the medium; nothing kept is no error |

A job that saves such a file while the medium is deleted asks whether the medium is still there once it has saved,
and deletes what it saved when it is not: the record goes first, so the files never outlive the medium. A
`deleteFor()` that throws is retried by the purge, an hour later at least: it must stay harmless when called again.

### `DerivedFilesDeletionRepository`

`Phil\MediaBundle\Domain\Repository\DerivedFilesDeletionRepository` — the deletions of derived files still owed, by
medium. `DoctrineDerivedFilesDeletionRepository` keeps them in the table `phil_media_derived_deletion`. See
[The purge](library.md#the-purge).

| Method | Contract |
|---|---|
| `request(string $mediaId, DateTimeImmutable $at): void` | Owed from `$at`; noted again, it starts over |
| `failed(string $mediaId, DateTimeImmutable $at, string $failure): void` | A failed attempt, its cause cut to 255 characters; one not noted does nothing |
| `done(string $mediaId): void` | Dropped; one not noted does nothing |
| `due(DateTimeImmutable $before, int $limit): list<DerivedFilesDeletion>` | At most `$limit` last tried before `$before`, the least recently tried first |
| `left(DateTimeImmutable $before): array{int, ?DateTimeImmutable}` | How many are still to do, those that failed at least once or were last tried before `$before`, and when the oldest was asked, or `null` |

### `ListingMediaStorage`

`Phil\MediaBundle\Application\Contract\ListingMediaStorage` — optional, extends `MediaStorage`: a storage that names
the files of a folder. Both adapters implement it; `MediaPurge` erases no stale public original without it.

| Method | Contract |
|---|---|
| `fileNames(string $folder): list<string>` | The names of the files directly in the folder, in no order; none for a folder that does not exist. A symbolic link of `FilesystemStorage` is not followed. A refused key is an `InvalidMedia`, a failure of the storage a `MediaStorageFailed` |

### `SvgPurifier`

`Phil\MediaBundle\Application\Contract\SvgPurifier` — purifies an SVG image before it is kept.
`SanitizingSvgPurifier`, wired when `phil/svg-sanitizer` is installed, sanitizes then minifies.

| Method | Contract |
|---|---|
| `purify(string $svg): string` | The image to keep; `InvalidMedia` when it is refused whole |

### `MediaReferences`

`Phil\MediaBundle\Application\MediaReferences` — which records show a medium, asked before a deletion.
`DoctrineMediaReferences` reads every `phil_media` column of the mapped entities; `NoMediaReferences` stands without
Doctrine. See [Records that show media](doctrine.md#what-a-deletion-does).

| Method | Contract |
|---|---|
| `of(MediaId $id): list<MediaReference>` | The columns that hold the medium, each with its number of records and its behaviour |
| `detach(MediaId $id, MediaReference $reference): void` | Empties that column in every record that holds the medium |

### `MediaRepository`

`Phil\MediaBundle\Domain\Repository\MediaRepository` — media, versions and collections, a public alias of
`DoctrineMediaRepository`. An application's own repository implements every method, `getMany()` included.

| Method | Contract |
|---|---|
| `getMany(string ...$ids): array<string, Media>` | The media found, by identifier, in the order asked; each read once, the unknown left out |

### `Transformer`

`Phil\MediaBundle\Application\Transform\Transformer` — one transformation of a format, as a `Step`: a part of the
image copied, scaled, into a part of a new canvas. The configuration names the shipped types — `thumbnail`, `crop`,
`resize`, `widen`, `heighten`, `expand`; in PHP, `ImageFormat::transforming()` takes any `Transformer`.

| Method | Contract |
|---|---|
| `step(Geometry $image): Step` | The step that draws the image as the previous transformation left it |
| `definition(): array` | What it is, as configured: `['type' => 'crop', 'width' => 300, …]` |

## Configuration

| Option | What it extends |
|---|---|
| `formats`, `original` | The variations of images, their transformations, quality and widths |
| `storage_dir`, `filesystem` | Where files are kept |
| `secret`, `url_ttl` | Signed URLs |
| `max_file_bytes` | The largest file taken in, `admin.max_upload_bytes` by default |
| `max_pixels` | The largest image decoded |
| `encoders` | The WebP and AVIF encoders |
| `processor`, `vips_binary` | GD or libvips |
| `placeholder` | The tiny previews: on or off, their box and quality |
| `svg` | SVG purification, on or off, and the precision of coordinates |
| `delete_behaviour` | What a deletion does to the records that show a medium, per column |
| `purge` | The schedule of the purge: on or off, its period and its UTC time |
| `admin` | The file explorer's layout, page size, largest upload and access attribute |

See [Installation](installation.md).

## Templates, forms and components

| Point | How |
|---|---|
| Responsive images | The `Img` and `Picture` components, their `priority`, their placeholder and its `placeholder` Stimulus controller — see [Responsive images](images.md) |
| User content | The policy of `phil/browser-security-bundle`, configured there — see [Formats and URLs](formats.md#under-the-policy-of-user-content) |
| The file explorer | Its `layout` outside a dashboard, a template of the application's with a `content` block; the bundle's templates overridden in `templates/bundles/PhilMediaBundle/` — see [The file explorer](admin.md) |
| The picker field | `MediaPickerType` and its `collection`; its theme `@PhilMedia/form/media_picker.html.twig`; what may be chosen limited by `MediaFile` |
| EasyAdmin | The media field and its configurator, the explorer grafted on the dashboards and its menu link `MediaAdmin::menuItem()` — see [EasyAdmin](easyadmin.md) |
