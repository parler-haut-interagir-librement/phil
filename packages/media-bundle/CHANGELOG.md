# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/media-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.9.0-alpha.

### Added

- `phil_media.read_only` names the storage of another site whose originals are read and never written nor deleted, for a
  test site that runs on a copy of the public database: with a shared storage, deleting a medium there deleted the
  public original.
- `MediaLibrary::replace()` returns what was declared of the previous file and still stands — title, alternative text,
  credit, license, AI disclosure —, to be read again: it kept them without a word. `Media::declared()` gives the same
  `list<DeclaredField>` at any time.

### Changed

- `DerivedFilesDeletionRepository` gains `left()`, which an implementation of your own adds.
- The key of a rendering carries the fingerprint of its format: code that reads `formats/` itself has to follow.
- The development requirements take `phil/browser-security-bundle` 0.3.5, which plays M4A, FLAC and AAC files.

### Fixed

- Changing the size, the transformations or the quality of a format renders its images again: the ones already rendered
  stayed for good. Their address changes too, with a mark at its end, as it does when the focal point moves; the
  addresses already handed out still work. Every image is rendered once more after the update, on its first request.
- `phil:media:purge` counts every deletion still to do, with the date of the oldest, and answers `1` while there is one:
  with `--limit`, or within the hour after a failure, it announced none and succeeded. It no longer says `[OK]` after a
  failure.
- Audio and video files play in the page: without phil/browser-security-bundle they were all sent as attachments, and
  with it WAV, M4A and FLAC files still were, under the names PHP gives their types. A browser that already kept such a
  response may keep it for a year; `MediaLibrary::replace()` with the same file gives new URLs.
- A file that is not an image is served as a stream, and a part of it at a time when the browser asks (`Range`, `206`):
  the whole file was held in memory for each request, and moving inside a track or a video failed in Safari. Symfony's
  `HttpCache` no longer keeps these files; a CDN does. A listener that reads `getContent()` of these responses gets
  `false`.
- A storage that fails answers `503` with `Retry-After`, kept by no cache, instead of the `404` of a missing file. The
  storages throw `MediaStorageFailed`, an `InvalidMedia`, and a file present but unreadable is a failure too.
- A file with a long name in Chinese or Japanese characters is kept: each may become several letters in ASCII, so
  that the name on the disk exceeded what a disk and the column accept. It is cut to 200 characters; the name shown and
  downloaded stays whole.
- A page number of the query string too large for an integer, `?page=99999999999999999999`, reads as the furthest page
  again: the Serializer of Symfony 8.2.3 refuses it, and the first page was shown.

## 0.8.1-alpha - 2026-12-29

### Fixed

- The answers of the explorer that are JSON or a page, or JSON or a redirect, according to `Accept` carry
  `Vary: Accept`, so that a cache keeps the two forms apart.
- The picker shows a message when its listing cannot be read. It showed the error page, or the sign-in page of a session
  that had ended, as if it were the listing, and nothing at all when the network failed.

## 0.8.0-alpha - 2026-12-26

Run `bin/console phil:media:orientation` once after the update: it corrects the photos kept before it.

### Added

- `phil:media:orientation` (`OrientationCommand`), `MediaLibrary::orientation()` and `MediaLibrary::straighten()`: the
  photos kept on their side get their width, height, tiny preview and focal point corrected, and their renderings
  deleted, to be rendered upright. The command names the media whose focal point is to be looked at; `--dry-run` only
  counts the photos. `Domain\Media\Orientation`, `Media::turn()` and `Media::forgetPreview()` come with it.

### Changed

- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- A photo is rendered upright: the orientation a phone writes in the EXIF of a JPEG, PNG or WebP image, and in the
  `irot` and `imir` properties of an AVIF image, was ignored by GD, and by libvips but for AVIF, so that a photo taken
  with the phone upright was rendered on its side, and its crops and focal point with it.
- The width and height recorded at upload are those of the picture upright, for HEIC and TIFF images too: they were
  exchanged for a photo turned by a quarter.
- The original served to the public keeps its orientation, the only EXIF tag written back: without it, a browser showed
  the stripped photo on its side.
- The `ETag` of the files served changes once, so that a shared cache lets go of the renderings on their side.

### Security

- **Break.** `MediaLibrary` takes in no file larger than `max_file_bytes`, by default `admin.max_upload_bytes`, 32 MiB: only
  the explorer had a bound, and a file from any other source, such as a book, an imported image or a recording, was read
  whole in memory whatever its size. Raise `max_file_bytes` for longer recordings. A file that grows while it is read is
  refused too. Without the bundle, the last argument of `MediaLibrary`, `maxBytes`, is null: no bound.
- `DoctrineMediaReferences::detach()` refuses a reference that is not a column of a medium, before any query: its names go
  into the query as they are. The library only gives it those `of()` found.

## 0.7.1-alpha - 2026-12-22

### Changed

- The development requirements take `phil/svg-sanitizer` 0.2, the minor version published on 2026-12-18, and no earlier
  one.
- A test holds the explorer to its number of queries, so that no query is added for each row. The development
  requirements take `phil/dev-tools`, whose `QueryBudget` counts them.

### Fixed

- The grace before the derived files of a deleted media are tried again lasts the time set around a change of time, when
  the clock runs in a timezone that has one: it was an hour off.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.7.0-alpha - 2026-12-18

Its migration creates the table `phil_media_derived_deletion`.

### Added

- `Application\MediaPurge` and the command `phil:media:purge`: the derived files of deleted media left behind are
  deleted again, and the copies of the original kept for the public before 0.7, `original-public` and
  `original-public-<hash>`, are erased from the current version of each medium; nothing else is erased. With Symfony
  Scheduler and Messenger installed, the schedule `phil_media` sends `PurgeMedia` once a day at 03:30 UTC
  (`purge.schedule`: `enabled`, `every`, `time`). `symfony/messenger` and `symfony/scheduler` are suggested.
- `Domain\Model\DerivedFilesDeletion`, the port `Domain\Repository\DerivedFilesDeletionRepository` and its adapter
  `DoctrineDerivedFilesDeletionRepository`, over the table `phil_media_derived_deletion`: the deletions of derived
  files still owed. `MediaLibrary` takes the port as its last argument, `derivedDeletions`.
- `Application\Contract\ListingMediaStorage`, implemented by `FilesystemStorage`, `FlysystemStorage` and
  `TraceableMediaStorage`: the names of the files of a folder. A storage of the application's own may implement it;
  the purge erases no stale public original without it.

- `MediaLibrary::renderingFormat()`: the format a rendering follows, its width, file type and medium checked
  before anything is read, as `rendered()` checks them.
- `Application\Contract\DerivedFiles`: the files another package derives from a medium and keeps itself.
  `MediaLibrary::delete()` deletes them through each service tagged `phil_media.derived_files`, autoconfigured from the
  interface, after the record of the medium; `MediaLibrary` takes them as its argument `derivedFiles`.
- `Application\Contract\DeclaredDataMining` (question 39): whether the text and data mining of a medium is reserved,
  as the address of a PLUS term and its other constraints. With a service behind it, aliased by the application, the
  XMP packet of each rendering and of the public original carries `plus:DataMining`, and `plus:OtherConstraints` when
  given, beside `Iptc4xmpExt:DigitalSourceType`; a medium that reserves its mining alone carries the reservation
  alone. `MediaLibrary` takes it as its last argument, `dataMining`.
- `SourceTypeXmp::packet()` takes a data mining term and its constraints after the source type, which may be `null`;
  `SourceTypeXmp::embed()` writes a packet into an image.
- `ImageFormat::steps()`: the steps that redraw an image of a size, each with the image it starts from, refused with
  `InvalidMedia` when one would draw more pixels than a limit.

### Changed

- The development requirements take `phil/resource` 0.1, for the tests of the handlers that move media to the trash.

### Security

- A medium deleted, replaced or moved to `phil/trash-bundle`'s trash is cut at once from every URL it had, behind a
  shared cache too: each response carries `s-maxage=0` and an `ETag` of its path, focal point and declared source type,
  so that a CDN or Symfony's
  `HttpCache` asks again each time, and gets a `304` without the file being read, or a `404` once the medium is gone.
  Before, the `public, max-age=31536000, immutable` of a response let a shared cache serve the original, every format
  and width, the URLs that expire and the earlier versions for a year after the medium left the library. A browser
  keeps its copy a year, as before.
- The expiry of a signed URL is read only as the signer writes it, digits without a sign or a leading zero: `+17` and
  `017` answered as `17` did, other URLs, and other keys of a cache, of the same signature (Statamic
  `GHSA-mxf6-2mcv-p5f2`, a Glide signature that did not cover what it served). An expiry that is no number answers
  `404` instead of `400`.
- `MediaLibrary::upload()` and `replace()` refuse a path that names a stream wrapper (`http://`, `ftp://`, `phar://`,
  `data:`, any registered wrapper) before the wrapper is asked anything: a path given by a caller from a request made
  the library stat and read a URL of the server's network (Statamic `GHSA-cwpp-325q-2cvp`, `GHSA-v5c4-wcpj-x73m`,
  `GHSA-pf9c-ch8r-2958`, `GHSA-j2q4-vcj5-v3h3`, the SSRF of Glide).
- `MediaPickerType` asks the explorer's access on the medium chosen: an identifier written by hand into the hidden input
  saved a medium of a collection closed to the user, and the widget showed its name and a signed thumbnail URL
  (Statamic `GHSA-2497-6pwj-pwg7` and `GHSA-gwmx-9gcj-332h`). Such an identifier is now a transformation failure,
  `This is not a medium.`, and such a medium is not shown; the medium the record already held is kept and shown. The
  bundle wires `ExplorerAccess` into the type; without Symfony's security the field takes only the medium it held.
- The attacks of the advisories of WordPress 7.1.5 (2026-11-11) and of Statamic against a media library are replayed
  by the tests: names and descriptions of media and the query string of the explorer written as markup, SVG images
  under `.SVG`, `.svg `, another extension or with constructs that survived other purifiers, names with a path,
  scripts and pages uploaded, an upload under the name of another medium.
- A format whose steps would draw a canvas larger than `max_pixels` is refused before the image is decoded, by
  `GdImageProcessor` as by `VipsImageProcessor`: before, only the image itself was bounded, and a sliver of an image
  widened with `upscale` (1 × 5000 pixels widened to 8000, 8000 × 40 000 000 pixels) or set on a large `expand` canvas
  made the processor allocate gigabytes. Its URL answers `404`, as for an image too large.
- The original the public is served drops the metadata segments of a JPEG image wherever they are, between its scans
  too: before, the stripper copied everything after the first scan as it was, and an `APP1` (EXIF, XMP), `APP13`
  (IPTC) or a comment placed after it reached whoever held a signed URL. The entropy-coded bytes are followed to the
  next marker, stuffed bytes and restart markers kept. What an earlier version kept for the public, under the key
  `original-public`, is deleted the first time the original is asked for, never served; the stripped file is kept
  under `original-stripped`.
- The file explorer names only the collections open to the user, in its menu and in the destinations of a move, and
  the media outside every collection only when the root is: before, a user allowed into one collection saw the name and
  the key of every other one, those a voter refused included.
- The response to a signed URL that expires carries `must-revalidate` beside its `max-age`: before, a cache could serve
  it stale after the expiry, on an error of the origin for instance (the `stale-if-error` of Symfony's `HttpCache`),
  to whoever still held the expired URL.
- Deleting a medium deletes what other packages derived from it through `DerivedFiles`: the renditions and the waveform
  that `phil/audio-bundle` keeps under `audio/` were left in the storage after their medium was deleted. The deletion is
  noted before the record goes and dropped once done; a package that fails is reported in the log, the others are
  asked all the same, and the purge retries an hour later, so that a failure, or a process stopped between the record
  and the derived files, leaves no orphan for good. A `MediaLibrary` without `derivedDeletions` throws the first
  failure once every package was asked.
- The copies of the original an earlier version kept for the public, `original-public`, are erased by the purge from
  every medium, under any source type they were kept for: before, only the one of the current source type was deleted,
  and only when the original was next asked for.
- Refuses `symfony/form` and `symfony/validator` before 8.2.2 when installed: the package runs them when the application
  has them, and the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no
  longer accepted. The advisories fixed: `symfony/form` `CVE-2026-151734` and `CVE-2026-149616`; `symfony/validator`
  `CVE-2026-151738` (high).
- A CSV table, SubRip subtitles, a WebAssembly module and a QuickTime video are always downloaded, as
  `application/octet-stream` with `Content-Disposition: attachment`, whether their name ends in `.csv`, `.srt`, `.wasm`
  or `.mov` or their bytes are of type `text/csv`, `application/x-subrip`, `text/x-subrip`, `application/wasm` or
  `video/quicktime`: before, a CSV file or subtitles read as `text/plain` were shown in the browser under the policy of
  `phil/browser-security-bundle`, as was an image renamed with one of these extensions.
- The type of a file uploaded is found by `FileinfoMimeTypeGuesser` of `symfony/mime`, now required, instead of a
  direct call to `ext-fileinfo`; a path that is a directory or a file that cannot be read is refused with
  `InvalidMedia`, as a missing one was.

## 0.6.1-alpha - 2026-12-16

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing`, `symfony/security-core` and
  `symfony/serializer` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high),
  `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`; `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`,
  `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`;
  `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`; `symfony/security-core`
  `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`; `symfony/serializer` `CVE-2026-149609` (high),
  `CVE-2026-149611` (high), `CVE-2026-149613` (high), `CVE-2026-149614` (high), `CVE-2026-151725` (high),
  `CVE-2026-149615` and `CVE-2026-149636`.

## 0.6.0-alpha - 2026-12-15

### Security

- Refuses `easycorp/easyadmin-bundle` before 5.11.2 when it is installed: the security release of 2026-12-15 fixes the
  advisories on the versions up to 5.11.1, among them custom actions and nested forms that bypass
  `setEntityPermission()` or the `EA_ACCESS_ENTITY` voters, search, filters and sorting that read restricted fields, and
  uploaded files saved under an executable or HTML extension. The 22 advisories of 2026-12-15, all fixed in 5.11.2:
  `GHSA-6f79-wg5c-74vr` and `GHSA-cvr9-v475-4f6g` (high); `GHSA-3cr4-466w-9j8g`, `GHSA-3mpj-pg6f-9x92`,
  `GHSA-56hr-3hgv-4vhj`, `GHSA-5gf3-4xf8-c4gv`, `GHSA-7cqh-6xmc-mc82`, `GHSA-7jxc-c45j-363w`, `GHSA-8g6j-953x-4wh6`,
  `GHSA-8p36-cxcp-xg24`, `GHSA-f535-mffv-3hgr`, `GHSA-gv25-jrv5-cqj3`, `GHSA-hrrm-67rx-mcwv`, `GHSA-hv2m-4qpv-pj6g`,
  `GHSA-qgg8-6wx2-m7vw`, `GHSA-rh3m-7xvp-gfxc`, `GHSA-w7f5-c3qg-37r8`, `GHSA-wp2c-2c4w-fhmv` and `GHSA-xhhj-2rrf-xx5c`
  (moderate); `GHSA-2jh6-r7qp-8fg4`, `GHSA-3rf5-v82h-xgqv` and `GHSA-84qg-g3px-fp77` (low).
- An original is stored under the extension of the type found in its bytes, never under the one of the name it was
  sent with: `photo.php.jpg` is stored as `photo.jpg` when it is a JPEG and as `photo.bin` when it is a script, and
  `x.html`, `x.phtml`, `x.svg`, `x.PHP` or `x.php.` never keep their extension. The name before its first dot is kept,
  without the others. A type outside `FileInfo::STORED_EXTENSIONS` — a page, a script, an SVG or XML document,
  anything unknown — is stored as `.bin`. A storage served by a web server, a public bucket or a misconfigured
  directory, no longer holds a file it would run or a browser would open as a page. The name shown in the explorer and
  given to the browser stays the one sent; files stored before keep their key.
- A file name is refused with `InvalidMedia` when it holds a control or format character — a null byte that cuts it,
  a line break that forges a log line, a zero width space, a bidirectional mark such as U+202E that shows
  `invoice`, U+202E, `fdp.exe` as `invoiceexe.pdf` — or when it starts with `=`, `+`, `-` or `@`, which a spreadsheet
  runs as a formula once the name is listed in an export (OWASP, CSV injection). It is kept in its composed Unicode
  form (NFC). The rules apply to an upload, a replacement and a renaming; a name recorded before them is read back as
  it is, through `FileInfo::recorded()`.
- The file is served under the name it was sent under, in `filename*`, with its ASCII slug in `filename`, as
  `HeaderUtils::makeDisposition()` writes them, instead of a name built by hand and quoted with `addcslashes()`.

### Added

- `NamedMediaStorage`, optional, extends `MediaStorage`: a storage told the name each original was sent under, which
  its key no longer carries; `MediaLibrary::upload()` and `replace()` write an original through `writeOriginal()` when
  the storage implements it.
- `FileInfo::recorded()`, a file read back as it was recorded, under the rules of its name at the time.
- The file explorer grafted on every dashboard of an EasyAdmin back office when EasyAdminBundle is registered:
  `MediaAdminController` carries `#[AdminRoute]`, and the bundle tags it `ea.admin_route_controller` only then. The
  listing, the attachments of a PDF and every form answer under routes named after the dashboard's (`admin_media_index`
  under the dashboard `admin`), in `@PhilMedia/easyadmin/layout.html.twig`, EasyAdmin's content page with the page as
  its main block; their links, forms and redirections stay on the same dashboard. The access attribute, the origin
  check and the stateless CSRF token are asked as on the explorer's own routes, which stay as they are, without
  EasyAdmin.
- `MediaAdmin::dashboardRoute()`, `MediaAdmin::routes()`, `MediaAdmin::ROUTES` and `MediaAdmin::LAYOUT`; the constants
  of every route of the explorer on `MediaAdminController`, and `MediaAdminController::ID`, the requirement of a
  medium's identifier, shared with `config/admin_routes.php`.

### Changed

- The safe name of a file is the ASCII slug of each part between its dots, through Symfony's `AsciiSlugger`: `été.jpg`
  gives `ete.jpg` and `Été 2026 (final).PNG` gives `Ete-2026-final.PNG`, where a letter outside ASCII used to become a
  dash (`-t-2026-final-.PNG`). The key of a new original keeps the letters of its name; files stored before keep
  theirs.
- `FileInfo::STORED_EXTENSIONS` holds more common types that run nothing: PowerPoint 97, OpenDocument drawings, RTF,
  EPUB, iCalendar, more audio (WAV, FLAC, AAC, M4A, WebM, AIFF, MIDI) and video (M4V, AVI, Matroska, MPEG, Ogg, 3GP)
  types, and the archives gzip, tar, bzip2, xz, Zstandard, 7-Zip and RAR. A Java archive, a document with macros, a
  page, a script, an SVG or XML document stay `.bin`.
- Requires `symfony/string` and `symfony/translation-contracts`, which its `AsciiSlugger` needs.
- `MediaAdmin::menuItem()` links to the explorer of the dashboard that renders the menu, by `MenuItem::linkTo()` on
  the `index` action, the collection as a query parameter; it returns a `ControllerMenuItem` instead of a
  `RouteMenuItem`. A menu that still links to `phil_media_admin` by `MenuItem::linkToRoute()` keeps opening its
  collection.
- The templates of the explorer link to its pages through the `routes` variable, the routes of the request's
  dashboard or the bundle's; an application's override of them uses it too.
- `phil_media.admin.layout` is the layout outside a dashboard only.
- On a page of an EasyAdmin dashboard, the picker of `MediaPickerType`, and so of `MediaField`, opens the explorer
  grafted on that dashboard instead of `phil_media_admin`: a CRUD with a `MediaField` no longer needs the explorer's
  own routes. `MediaPickerType` takes the request stack as its third argument, optional.
- The alias of the `main` branch is `0.6.x-dev`, the minor version these changes open.

## 0.5.0-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-image`, `symfony/ux-twig-component`), for its hardening of the requests the
  components answer; earlier versions are no longer accepted.
- Refuses `easycorp/easyadmin-bundle` before 5.11 when it is installed, 5.11 escaping the formatted value of
  `ColorField` in its `title` attribute and bounding the page number of an index; the advisories fixed in 5.10.1 and
  5.10.2 (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) stay
  excluded.

### Added

- A PSR-3 logger, the last argument of `MediaLibrary`, the `logger` service in the bundle: a failed copy of
  `copyOriginalTo()` that cannot be removed either is a warning with the medium and the path, and the copy's failure
  is still what is thrown. `psr/log` moves from the development requirements to the requirements.

### Changed

- The alias of the `main` branch is `0.5.x-dev`, the minor version these changes open, so that the packages that require
  0.5 install beside the main branch.

## 0.4.0-alpha - 2026-12-08

### Added

- The `phil-media://default` provider of `symfony/ux-image` 3.8, experimental, wired when the package is installed:
  `ux_picture()`, `ux_image()`, `ux_image_url()` and the `<twig:ux:image>` and `<twig:ux:picture>` components render
  the formats of the library at their signed URLs, which expire with `url_ttl`. A width asked for is brought to the
  narrowest declared width at or above it, or to the format itself, never to a size the page chooses; the format alone
  decides the height, the crop and the quality; each of WebP, AVIF, JPEG and PNG has its own URL. A source that is not
  one of `media_source()`, or a format that is not declared, throws the `InvalidArgumentException` of Symfony UX Image.
- `media_source(media, format)` in Twig: `{id}/{version}/{format}`, the source of a raster image for Symfony UX Image.
- `MediaExtension::signed()`: the signed URL of a version of a medium known by its identifier, as `media_url()` gives
  it.
- `MediaLibrary::publicOriginal()`: the current version's file as the public is served it, an image stripped of its
  metadata, kept beside the formats of its version. See [The original the public is served](doc/library.md#the-original-the-public-is-served).
- `MediaLibrary::pdfAttachments()` and `PdfAttachments`: the files a PDF document carries inside it, duplicates of a
  name marked, and whether the list is complete; the route `phil_media_admin_attachments`, `GET /{id}/attachments`,
  lists them in the file explorer, linked from each PDF, as a page or as JSON. See
  [The attachments of a PDF](doc/admin.md#the-attachments-of-a-pdf).

### Changed

- The development requirements include `symfony/ux-image` 3.8 and `twig/html-extra` 3.31.1; `symfony/ux-image` is
  suggested.
- `FilesystemStorage` writes and deletes through `symfony/filesystem`, now required: a file is written to a temporary
  file then renamed, so a reader sees the old file or the new one and never half of it, and a file that cannot be
  written, or a prefix that cannot be deleted, is an `InvalidMedia` carrying Symfony's `IOException`. The working
  directories of `BinaryEncoder` and `VipsImageProcessor` are removed the same way, and so is the file of a failed
  `MediaLibrary::copyOriginalTo()`.

### Security

- `/{id}/{version}/original` served the file as it was uploaded, EXIF with its GPS position and its IFD1 thumbnail, XMP
  and IPTC included. It serves an image stripped of them without decoding it again — JPEG, PNG, WebP, AVIF and GIF —,
  its declared digital source type the only metadata it keeps; an image the stripper cannot follow is converted whole
  by the format `original`, and a GIF image it cannot follow answers `404`.
- A PDF document could be published without anyone seeing the files it carries: the file explorer lists them, a name
  borne twice included, and says when an encrypted or undecodable document cannot be read whole.
- `FilesystemStorage::deletePrefix()` on a symbolic link to a directory deleted the files of the directory it points
  to, then failed on the link: it removes the link alone.

## 0.3.0-alpha - 2026-12-01

### Added

- A property typed `MediaId` maps to `phil_media`, so that its `#[ORM\Column]` names no type: the bundle adds its class
  to the shared typed field mapper `phil.doctrine.typed_field_mapper`, chained after the application's, once the type is
  registered. A column that names its `type` keeps it.

### Changed

- Requires `symfony/serializer`, `symfony/property-access` and `symfony/property-info` 8.2: the pages read their query
  string with `#[MapQueryString]`, and need the Serializer of FrameworkBundle, on whenever `symfony/serializer` is
  installed.

### Fixed

- The explorer and the picker of the media read `?page=` into `PageQuery` with `#[MapQueryString]` and
  `skip_invalid_attributes`: a value that is not a whole number (`?page=abc`, `?page[]=2`) shows the first page instead
  of answering 400, a page below 1 the first, and a page above 100 000 the 100 000th, so that the offset of the query
  stays bounded.

## 0.2.2-alpha - 2026-11-25

### Added

- An HTML5 differential test of the SVG purifier: every image kept, sanitized then made smaller, is parsed again by
  `Dom\HTMLDocument` inside a `div` and after a paragraph, and holds no script, no HTML element, no event handler and no
  `javascript:` address.

### Changed

- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.
- The development requirements include `ergebnis/phpunit-slow-test-detector`, whose `MaximumDuration` attribute a test
  of the AVIF writer carries, so that the dependency check passes once the package is installed on its own.
- The development requirements take `easycorp/easyadmin-bundle` 5.10.4 or later, the release that fixes
  GHSA-f7rw-7wx5-3c54: a link to a route, like the menu link of the explorer, passed its `routeParams` to the controller
  of that route as arguments.

### Fixed

- `MediaAdmin::menuItem()` named with a collection opens the explorer on that collection: the listing reads the
  `collection` of the `routeParams` EasyAdmin forwards when the query string names none, as EasyAdmin hands it neither
  as a query parameter nor, since 5.10.4, as an argument.

### Security

- Conflicts with `easycorp/easyadmin-bundle` below 5.10.4, the release that fixes GHSA-f7rw-7wx5-3c54: an application
  cannot install this bundle next to a vulnerable EasyAdmin, which stays optional.

## 0.2.1-alpha - 2026-11-24

### Added

- The renderings of a medium that declares how it was made carry that digital source type in their XMP,
  `Iptc4xmpExt:DigitalSourceType`, and no other metadata, so that the marking of generated and edited media survives
  the stripping of EXIF, GPS and the original's XMP: an `APP1` segment in JPEG, an `iTXt` chunk in PNG, an `XMP` chunk
  in WebP and a metadata item in AVIF, written by `Application\Xmp\SourceTypeXmp` after encoding, whatever the
  processor. A medium that declares nothing keeps renderings without metadata.
- `Application\Contract\DeclaredSourceType`, the port of the declared types, and its adapter
  `Infrastructure\CreationDisclosure\CreationDisclosureSourceType`, wired when `phil/creation-disclosure` is installed;
  the optional `$sourceTypes` argument of `MediaLibrary`. A marked rendering is kept under a key of its own, so
  declaring a type renders the formats anew.

### Changed

- The development requirements accept `phil/browser-security-bundle` 0.2, the minor version of its main branch and no
  earlier one, so that the package installs on its own beside that bundle.
- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `league/flysystem` 3.36,
  `symfony/service-contracts` 3.8), and of each development requirement (`doctrine/doctrine-bundle` 3.4, `twig/twig`
  3.31, `symfony/ux-twig-component` 3.8, `easycorp/easyadmin-bundle` 5.10, …).

### Security

- The signatures of the media addresses were the HMAC under the secret itself, `%kernel.secret%` by default, which
  other bundles keyed their own hashes with. `UrlSigner` derives its key by HKDF-SHA256 under
  `phil_media.url_signature` (`UrlSigner::USAGE`). An address signed before the update stops working: sign it again.

## 0.2.0-alpha - 2026-11-18

The keys of the media, versions and collections compare byte by byte on MySQL and
MariaDB. See [Upgrading from 0.1](doc/installation.md#upgrading-from-01).

### Added

- `Infrastructure\Doctrine\BinaryKeysListener`, on the ORM's `loadClassMetadata` event, and its `FIELDS`: the fields of
  the bundle's entities that compare byte by byte on MySQL and MariaDB.

### Changed

- On MySQL and MariaDB, `id`, `collection` and `storage_key` of `phil_media`, `id`, `media` and `storage_key` of
  `phil_media_version`, and `id` and `collection_key` of `phil_media_collection` take the `utf8mb4` character set and
  the `utf8mb4_bin` collation in the schema the ORM generates, through `Infrastructure\Doctrine\BinaryKeysListener`.
  PostgreSQL and SQLite keep their default, which compares bytes already.

### Security

- Under the default case-insensitive collation of MySQL and MariaDB, the collection `Press` was found for `press`.

## 0.1.1-alpha - 2026-11-15

### Added

- `MediaLibrary::readOriginal()`, the current version's file as a readable stream that the caller closes, and
  `MediaLibrary::copyOriginalTo()`, which copies it to a local path in chunks of bounded size, refuses a path with a
  stream wrapper and removes a copy that fails: a large file, a video, is never held whole in memory.
- `StreamingMediaStorage`, an optional interface beside `MediaStorage` whose `readStream()` reads a file as a stream,
  implemented by `FilesystemStorage`, `FlysystemStorage` and `TraceableMediaStorage`; a storage that implements only
  `MediaStorage` is read whole, then handed over as a stream. The profiler panel lists each stream with the size it
  reports.

## 0.1.0-alpha - 2026-11-12

### Added

- `Media`, `MediaVersion`, `MediaCollection`, `FileInfo`, `MediaId`, `AiDisclosure`, `MediaException`, `InvalidMedia`,
  which carries the failure below it, and `MediaInUse`; `Media::rename()` names the current file anew.
- `Media::disclose()` and `Media::digitalSourceType()`: how a medium was made, as an IPTC digital source type of
  `phil/creation-disclosure`, from which its AI disclosure follows; `Media::preview()` and `Media::placeholder()`, the
  tiny preview of the current version, emptied by a new version; the columns `digital_source_type` and `placeholder`.
- `MediaLibrary`, `ImageFormat`, `RenderBox`, `UrlSigner`, `MediaStorage`, `ImageProcessor` and `MediaRepository`, with
  `collections()` and `getMany()`, several media in one query, 500 identifiers at most per query; `MediaLibrary` takes a
  required `ClockInterface`, `MediaLibrary::replace()` deletes the previous version's renderings,
  `MediaLibrary::focus()` saves a new focal point and deletes the renderings around the previous one, and
  `MediaLibrary::rendered()` renders a format, one of its narrower widths, or the file itself converted, on first
  request; `MediaLibrary::placeholder()` computes the tiny WebP preview of each version of a raster image once, at
  upload and replacement, when a placeholder format is given, and `MediaLibrary::hasPlaceholders()` says whether it is;
  an SVG image is purified through `SvgPurifier` before it is kept, when one is given, and
  `MediaLibrary::purifiedSvg()` purifies it again the first time it is served, and keeps the result beside the
  formats of its version.
- The transformations `Thumbnail`, `Crop`, `Resize`, `Widen`, `Heighten` and `Expand` behind `Transformer`, read from
  their configuration by `Transformers`, each carrying the focal point through `Geometry` and `Step`;
  `ImageFormat::transforming()`, `ImageFormat::original()`, `atWidth()` and `apply()`.
- `MediaReferences`, `MediaReference` and `DeleteBehaviour`: `MediaLibrary::delete()` refuses with `MediaInUse`,
  empties, or leaves the records that show the medium, and `MediaLibrary::usages()` lists them.
- `MediaSchema`: the medium as a schema.org `ImageObject` or `MediaObject`, its declared digital source type, or its
  AI disclosure as the nearest one.
- `FilesystemStorage`; `FlysystemStorage`, on any Flysystem filesystem; `GdImageProcessor`, which refuses an image
  larger than `max_pixels` before decoding it and draws every rendering from the original; `BinaryEncoder`, which
  hands WebP and AVIF to `cwebp` and `avifenc`; `VipsImageProcessor`, which renders with libvips through `vips` and
  `vipsheader`, along the same steps, with only raster images within the pixel limit handed to it, and
  `ImageProcessors`, which chooses GD or libvips; `SanitizingSvgPurifier`, over `phil/svg-sanitizer`, and
  `SvgMinifier`, which drops comments, `metadata` and whitespace and rounds coordinates; `DoctrineMediaRepository`.
- `MediaType`, the Doctrine column type `phil_media`, and `DoctrineMediaReferences`, which finds the `phil_media`
  columns of the mapped entities and applies each one's deletion behaviour.
- `PhilMediaBundle`, extension alias `phil_media`, keys `storage_dir`, `filesystem`, `secret`, `url_ttl`, `max_pixels`,
  `formats` (a box, or `transformers`, with `quality` and `widths`), `original`, `encoders`, `processor`, `vips_binary`,
  `placeholder`, `svg`, `delete_behaviour` and `admin` (with `attribute`, the role or voter attribute that opens the
  explorer); it wires the container's `clock` service, declares the format `admin_thumbnail`, and prepends the column
  type, the form theme, the explorer's CSRF token among the stateless ones of FrameworkBundle and the AssetMapper path
  when their components are installed; `CsrfProtectionPass`, which stops the container with a message when
  `framework.csrf_protection` is false.
- `MediaFile` and `MediaFileValidator`: a medium that exists, in the allowed collections, of the allowed media types.
- `MediaController` and its routes, with a required `ClockInterface`, which show in the browser only the types listed
  in `MediaController::INLINE_TYPES`, send any other file as an `application/octet-stream` attachment, forbid type
  sniffing, sandbox every response but a PDF, keep a URL that expires no longer than it lasts, and serve a format's
  narrower widths at `{format}@{width}.{type}`; an SVG image purified again the first time it is served, as an `image/svg+xml`
  attachment, when the library has an SVG purifier; with `phil/browser-security-bundle`, every response under its
  policy of user content, which decides what is shown inline.
- `MediaExtension`, with a required `ClockInterface`, `media_url()`, whose expiry is rounded up to a step so that
  pages share one URL, and `media_schema()`.
- `ResponsiveImages`, `ImageCandidates` and the Twig components `PhilMedia:Img` and `PhilMedia:Picture`: width and
  height, `loading="lazy"`, `decoding="async"`, a `srcset` over the format's narrower widths, AVIF and WebP sources and
  a PNG or JPEG fallback; `priority`, which loads eagerly with `fetchpriority="high"`, leaves the decoding to the
  browser and, with `symfony/web-link`, preloads the image or the first source; and the medium's tiny preview with its
  focal point in `data-` values for the `placeholder` Stimulus controller, which paints it through the CSSOM, without a
  `style` attribute, unless `placeholder` is false.
- `PlaceholdersCommand`, `phil:media:placeholders`: a tiny preview for every raster image kept without one, collection
  by collection, a page at a time, with `--limit` and `--dry-run`.
- `MediaAdminController` and `config/admin_routes.php`: the file explorer, as a grid or a list, a page at a time, with
  uploads of several files, collections, renaming, moving and deleting; the same listing as a picker.
  `ExplorerAccess`: every listing and change granted by the application's security on the collection or the medium,
  and a move on its destination too,
  every form checked for this site's origin and Symfony's stateless CSRF token `phil_media_explorer`.
  `MediaPickerType` and its form theme. The Stimulus controllers `explorer`, `upload`, `picker` and `placeholder` in
  `assets/`, mapped for AssetMapper, the first two sending a new CSRF token with each form; the modules of the
  double-submitted token and of the preview, and their tests under Node's test runner.
- `MediaField` and `MediaFieldConfigurator`: a medium in an EasyAdmin CRUD controller, the picker in its form; wired
  only with EasyAdmin. `MediaAdmin::menuItem()`, the link of an EasyAdmin menu to the file explorer, and
  `MediaAdminController::INDEX_ROUTE`.
- `MediaDataCollector`, `MediaTrace`, `MediaReport`, `TraceableMediaStorage` and `TraceableImageProcessor`: the media
  panel of the profiler, in debug.
- The fuzz target of the SVG purifier; the benchmarks `BatchReadBench` and `VipsRenderBench`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
