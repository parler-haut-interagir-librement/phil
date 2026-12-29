# Testing

| Area | What is covered |
|---|---|
| `FileInfo`, `Media`, `MediaVersion`, `MediaCollection` | Every check and bound; versions; descriptions, licenses, focal points; the tables and columns |
| The names sent | Control and format characters refused, bidirectional marks and null bytes among them; names that start as a formula refused, those signs kept inside a name; NFC; a name recorded under older rules read back; the ASCII slug of accented, Greek and Japanese names; the original written with the name sent to a `NamedMediaStorage` |
| `ImageFormat`, `RenderBox`, `UrlSigner` | Every rule; crops and fits, rounding, never enlarging; signatures and expiry |
| The transformations, `Transformers` | Each step, the focal point carried through, rounding, `upscale`, positions and backgrounds, every definition refused |
| `MediaLibrary`, `DoctrineMediaRepository` | Uploads, replacements, deletions that leave other media alone, renderings kept, collections a page at a time |
| `FilesystemStorage`, `FlysystemStorage` | Keys that stay in the directory or the filesystem; a file replaced whole, a symbolic link deleted without what it points to, a file or a key that cannot be written or deleted; Flysystem's failures |
| `GdImageProcessor`, `BinaryEncoder` | The focal point in view, transparency, each file type, transformations in a row; the encoders' arguments, private directory and clean-up, through a stand-in binary, and `cwebp` and `avifenc` themselves when they are installed |
| `MediaController`, `MediaExtension` | URLs signed and verified, narrower widths, expiry, `404`s, cache headers, the `ETag` and its `304` without the file read |
| The trash | A medium moved to `phil/trash-bundle`'s trash by the handler of its documentation, behind Symfony's `HttpCache`: its original, formats, widths, URL that expires and earlier version, served and kept before, all `404` at once; its files left for a restore |
| Known attacks | The advisories of WordPress 7.1.5 and Statamic replayed: a signature moved to another type, width, format, version or medium, an expiry changed, dropped, added or written with a sign or a zero; paths that name a stream wrapper never opened; SVG images sent as `.SVG`, `.svg `, `.png`, or with animated links, entities, `use` of a data URL, foreign objects, handlers, imported style sheets, purified, and those not found to be SVG downloaded in a sandbox; names with a path, scripts and pages never kept under their extension nor shown; names, descriptions and the query string escaped in the explorer, the picker and the attachments; a medium of a closed collection neither shown nor taken by the picker field |
| `MediaId`, `MediaType`, `DoctrineMediaReferences` | Identifiers refused; the column read and written; every column found, embeddables and mapped superclasses included, counted, emptied; each behaviour of a deletion |
| `MediaFile` | Each violation and its code, patterns, the medium outside every collection, values refused |
| `ResponsiveImages`, `Img`, `Picture` | Sizes from the focal point, the `srcset`, fallbacks, media that cannot be rendered or no longer exist |
| `MediaAdminController`, `ExplorerAccess`, `MediaPickerType` | Grid, list, pages, picker; uploads several at once, too large, refused; collections, renaming, moving, deleting, a medium in use; forms from another site, without their CSRF token or with a wrong one; every listing and change refused without the attribute, the subject asked about; the field's data and widget, its picker on the request's dashboard; on a dashboard, the `303` to its listing |
| `MediaAdmin` | The menu link and its collection, the routes of the bundle or of the request's dashboard |
| `MediaField`, `MediaFieldConfigurator` | The field's options, the medium found from each kind of value, the collection, the template with and without a medium |
| The profiler | The trace of each operation, hits, the panel rendered over a stand-in profiler layout |
| `PhilMediaBundle` | Services, defaults, settings refused, the tag of EasyAdmin's admin routes only with EasyAdminBundle, debug, the prepended Doctrine, Twig and AssetMapper settings |
| `VipsImageProcessor`, `ImageProcessors` | The commands given to libvips for each step, alpha and JPEG, quality and metadata, what never reaches it, failures and clean-up, through stand-ins of `vips` and `vipsheader`; libvips itself when it is installed |
| Placeholders | One per version, computed once, none without a format, for a file that is not a raster image, that cannot be rendered or whose preview is too large; the preview and its position handed to the components, never a `style`; `phil:media:placeholders` over several pages and collections, its limit, dry run, failures and refusals |
| `priority` | `loading`, `decoding` and `fetchpriority`, what an explicit value keeps; the preload link of an `Img`, of a `Picture`'s first source and of a file that cannot be rendered, beside the links already there, nothing without a request or a provider that evolves |
| `SanitizingSvgPurifier`, `SvgMinifier`, SVG uploads | What is dropped, text kept, every rounding case, refusals; an SVG image served purified as `image/svg+xml`, one kept unpurified purified when first served, then read back, anew for a new version, one refused a `404`, an octet stream without a purifier; every kept image parsed again by `Dom\HTMLDocument`, PHP's HTML5 parser, inside a `div` and after a paragraph, with no script, no HTML element, no event handler and no `javascript:` address, whatever the minifier rewrote |
| The policy of user content | The headers of the original and of a format, what is shown inline under the default and a custom policy |
| `getMany()` | The order asked, duplicates and unknown identifiers, one query per 500 |
| How a medium was made | The AI disclosure from each kind of digital source type, retired types, schema.org |
| Orientation | One picture kept in the eight orientations by `jpegtran`, `avifenc` and macOS, as JPEG, AVIF and HEIC files, seen alike by ImageMagick: rendered upright, whole, scaled and cropped, each pixel of a PNG image compared; its size recorded, its public original keeping that tag alone; files cut off or malformed taken as upright; the photos kept before corrected once. The commands given to libvips are checked on a stand-in |
| `SourceTypeXmp`, `CreationDisclosureSourceType` | The packet and the addresses refused; each file type rendered by GD and by `cwebp` and `avifenc` with exactly the property and no EXIF, decoded to the same pixels; EXIF with a GPS position, XMP, IPTC, comments and text chunks dropped, the ICC profile kept; simple WebP made extended with its canvas and alpha; AVIF items and references, offsets moved; files the writer cannot read kept as they are; renderings of declared and undeclared media, keys of their own; `heif-info` and `exiftool` when they are installed |
| Stored names | `photo.php.jpg`, `x.html`, `x.phtml`, `x.svg`, `x.PHP`, `x.php.`, `.htaccess` and others uploaded through the library and the explorer, then replaced: each stored under the extension of the type found in its bytes, `.bin` for a page, a script or an unknown type, never under one of the name sent; the list of stored extensions |
| The purge | A deletion that fails noted, the medium deleted all the same and the other packages asked, one that succeeds leaving nothing, the deletion noted before the record goes; the first failure thrown without the deletions; retries after an hour, then an hour after each failure, the least recently tried first, within the limit; a medium still there keeping its files; a deletion noted again starting over; `original-public` and its variants erased from the current version of each medium across pages and collections, and nothing else; a storage that names no files; `fileNames()` of both adapters and of the profiler; `phil:media:purge`, its limit and exit code; the schedule, its default and its handler |
| `BinaryKeysListener` | The keys in `utf8mb4_bin` in the schema generated for MySQL and MariaDB, the default collation on SQLite, the options a field already has kept |

The suite `tests/Integration` runs `BinaryKeysListener` on a real MySQL 8.4 and PostgreSQL 17: four collection keys that differ only by case or accent are four collections, each found by its own key only, and on
MySQL the keys are in `utf8mb4_bin` and the tables of the previous version reach it through the schema diff. Each
server's test reads its URL from `PHIL_TEST_MYSQL_URL` or `PHIL_TEST_POSTGRESQL_URL` and is skipped without it:

```sh
PHIL_TEST_MYSQL_URL='mysql://phil:phil@127.0.0.1:13306/phil_test?serverVersion=8.4' \
PHIL_TEST_POSTGRESQL_URL='postgresql://phil:phil@127.0.0.1:15432/phil_test?serverVersion=17' \
vendor/bin/phpunit packages/media-bundle/tests/Integration
```

A functional suite boots a kernel with FrameworkBundle, DoctrineBundle on SQLite, Twig and Twig components: an image is
uploaded, its `media_url()`s are rendered by Twig and requested through the kernel, the `Img` and `Picture`
components are rendered, and the explorer is listed, renamed through — refused without a token, accepted with a token
and its cookie, which the answer clears — and opened as a picker. In its environment `user_content`, the kernel adds
`phil/browser-security-bundle` and the placeholders: files come back under the policy of user content, an SVG
purified and served as `image/svg+xml`, the components with their preview for the `placeholder` controller and the
image's own controllers kept; the test is skipped without the bundle. The components with `priority` are rendered too.

A second kernel is an EasyAdmin back office, with SecurityBundle, the Twig extras and a dashboard under `/admin`, and
without the explorer's own routes: the explorer's routes grafted on the dashboard, the menu's links, a collection
created, a file uploaded, renamed and deleted, each link, form and `303` on the dashboard's routes, the page in
EasyAdmin's main block, the picker of a form on the dashboard opening the dashboard's explorer, and the role and the
origin still asked.

The fuzz target `tests/Fuzz/svg-purifier.php` feeds the SVG purifier with what nobody wrote: it returns an SVG element
that comes back the same when purified again, or throws `InvalidMedia`, and nothing else.

`tests/js` runs the controllers' pure modules under Node's test runner: file sizes, the double-submitted CSRF token,
the preview and position the `placeholder` controller accepts, and what the picker shows when its listing cannot be
read. The explorer's three controllers are checked by
hand in a browser: switching the view keeps it after a reload; dropping three files shows three progress bars, then
the listing with them; a file over `max_upload_bytes` is refused before it is sent; the picker opens in a dialog,
follows a collection link inside it, and fills the field. How the `placeholder` controller paints and clears the
preview in a browser has no automated test.

```sh
vendor/bin/phpunit packages/media-bundle/tests
node --import ./tests/js/register.mjs --test 'tests/js/*.test.mjs'     # from packages/media-bundle
```

## Benchmarks

The benchmarks in `tests/Benchmark` measure the hot paths at several sizes. From the root of the monorepo:

```sh
composer bench -- packages/media-bundle/tests/Benchmark
```

`BatchReadBench` compares one `get()` per medium with one `getMany()` for 12, 48 and 200 media; `VipsRenderBench`
compares GD and libvips on a thumbnail of a 1920 × 1080 and a 6000 × 4000 photo, and measures nothing for libvips when
it is not installed; `OriginalStreamBench` compares the peak memory of `original()`, `copyOriginalTo()` and
`readOriginal()` on a file of 16 and 128 MiB.
