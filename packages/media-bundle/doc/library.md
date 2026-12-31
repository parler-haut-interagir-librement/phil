# The library

`MediaLibrary` is the service an application calls; `MediaRepository` saves what it changes.

## Uploading

```php
$media = $library->upload($path, 'Été 2026.png', $collection);   // collection optional
```

The media type is read from the file's contents, not from its name; an image's dimensions are read too. The file is
written under `originals/{id}/{version}/{stored name}`, its extension given by that type ([storage](storage.md)), and
the medium saved. A file that cannot be read is refused with `InvalidMedia`, and so is a path that names a stream
wrapper — `http://`, `ftp://`, `phar://`, `data:` —, before the wrapper is asked anything: the library reads files of
the server, never one fetched from its network.

The name sent is kept as the medium's name, in its composed Unicode form (NFC), so that `é` is one character however
it was typed. It is refused with `InvalidMedia` when it holds a control or format character — a null byte, a line
break, a tab, a zero width space, a bidirectional mark such as U+202E, which shows `invoice`, U+202E, `fdp.exe` as
`invoiceexe.pdf` — or when it starts with `=`, `+`, `-` or `@`, which a spreadsheet runs as a formula once the name
is listed in an export (OWASP, CSV injection). A name renamed later follows the same rules; a name recorded before
them is read back as it is.

An SVG image is purified first, when `phil/svg-sanitizer` is installed and `svg.purify` is on, as it is by default:
`SanitizingSvgPurifier` removes what could run, load or embed anything — scripts, event handlers, `foreignObject`,
external references, CSS its policy refuses —, then `SvgMinifier` drops comments, processing instructions, `metadata`
and the whitespace between elements, and rounds the coordinates of `d`, `points` and `transform` to `svg.precision`
decimals, 3 by default. What is kept is the purified image, and its size the purified size; an image the sanitizer
refuses whole — malformed, not SVG, declaring entities, too large — is refused with `InvalidMedia`. The text of
`text`, `tspan`, `textPath`, `title`, `desc` and `style`, and anything under `xml:space="preserve"`, keeps its
whitespace.

With a placeholder format, each version of a raster image also gets its tiny preview: see
[Responsive images](images.md#placeholders).

## Replacing

```php
$library->replace($media, $path, 'Été 2026, recadrée.png');
```

The medium keeps its identifier, so every page that shows it shows the new file. Its version goes up by one and the
previous file is kept, recorded as a `MediaVersion`; `MediaRepository::versions($media)` lists them, newest first.
URLs carry the version, so the old file's URLs stop answering and browsers fetch the new one; the formats rendered
from the old file are deleted.

The title, the alternative text, the credit, the license and the AI disclosure stay as they were declared of the
previous file, and may be false of the new one. `replace()` returns those that hold something, as
`list<DeclaredField>`: show them to the person who replaces the file, to be read again.

```php
if ([] !== $kept = $library->replace($media, $path, 'Été 2026, recadrée.png')) {
    $this->addFlash('warning', 'Read again: '.implode(', ', array_column($kept, 'value')));
}
```

`Media::declared()` gives the same list at any time.

## Describing and licensing

```php
$media->describe('La fête', alt: 'Des gens qui dansent sous des lanternes', credit: 'Ada');
$media->license('CC-BY-4.0', AiDisclosure::Assisted);
$repository->save($media);
```

| Field | Rule |
|---|---|
| Title, credit | Up to 255 characters; blank is none |
| Alternative text | Up to 500 characters; blank is none |
| License | An SPDX identifier — `CC-BY-4.0`, `CC0-1.0` — or `all-rights-reserved`, the default |
| AI disclosure | `None`, made by people; `Assisted`, made with a generative tool's help; `Generated` |

The AI disclosure is what the people who see the medium are told; showing it is the application's choice.

With `phil/creation-disclosure` installed, a medium declares how it was made as an IPTC digital source type, more
precisely than the three values of `AiDisclosure`:

```php
use Phil\CreationDisclosure\DigitalSourceType;

$media->disclose(DigitalSourceType::CompositeWithTrainedAlgorithmicMedia);
$media->digitalSourceType();   // 'compositeWithTrainedAlgorithmicMedia'
$media->aiDisclosure();        // AiDisclosure::Assisted
```

The AI disclosure follows the type: `Generated` for media created with generative AI, `Assisted` for media edited with
it or that may hold generated elements, `None` otherwise. A retired type is declared as its replacement. The code is
kept in the `digital_source_type` column, given to schema.org as `digitalSourceType` and written into the XMP of every
image rendered from the medium ([metadata of the renderings](formats.md#metadata-of-the-renderings)); `license()` with
an AI disclosure forgets it.

## Collections

```php
$events = MediaCollection::create('events', 'Événements');
$repository->save($events);
$media->moveTo($events);
$repository->inCollection($events, limit: 50, offset: 0);   // newest first; null, the media in none
```

Deleting a collection leaves its media in none.

## Reading several media

```php
$found = $repository->getMany(...$ids);   // array<string, Media>, by identifier, in the order asked
```

`MediaRepository::getMany()` reads several media in one query: a
gallery, the image emojis of a page. An identifier asked twice is read once, one that names nothing is left out. The
query reads at most `DoctrineMediaRepository::BATCH` identifiers, 500, and one more query reads each 500 beyond, so the
number of bound parameters stays under the limits of every database.

## Reading the original

```php
$bytes = $library->original($media);                    // the whole file, in memory

$stream = $library->readOriginal($media);               // a readable stream at its start
$response = new StreamedResponse(static function () use ($stream): void {
    fpassthru($stream);
    fclose($stream);                                    // the caller closes it
});

$library->copyOriginalTo($media, $directory.'/input.mp4'); // to a local path, for a tool that reads files
```

`MediaLibrary::original()` reads the current version's file whole into memory: fine for an image, too much for a
video. `MediaLibrary::readOriginal()` returns the file as a readable PHP stream positioned at its start, which the
caller closes; `MediaLibrary::copyOriginalTo()` copies it to a local path, for a tool such as `ffmpeg` that reads files,
in chunks of bounded size, and closes every stream it opened, the copy failed or not. A path that names a stream
wrapper (`scheme://`) is refused, the file at the path is replaced, and a copy that fails is removed; one that cannot
be removed either is a warning, with the medium and the path, to the PSR-3 logger given to `MediaLibrary` — the
bundle's `logger` service —, and the copy's failure is still what is thrown. A missing file
is an `InvalidMedia`, as with `original()`.

`FilesystemStorage` and `FlysystemStorage` stream the file from where it is kept, through `StreamingMediaStorage`; a
storage of the application's own that implements only `MediaStorage` still works, read whole first then handed over as
a stream, which goes to a temporary file above 2 MiB. See [Storage](storage.md#streaming).

## The original the public is served

```php
$bytes = $library->publicOriginal($media);              // what /{id}/{version}/original serves
```

`/{id}/{version}/original` does not serve the file as it was uploaded: a photo carries in its EXIF where it was taken,
when, with which device, and a thumbnail of its own that may show the picture before it was cropped. The controller
serves `MediaLibrary::publicOriginal()` instead, an image stripped of its metadata without being decoded again, so that
not one pixel changes:

| Type | Dropped | Kept |
|---|---|---|
| JPEG | `APP1` (EXIF with its GPS position and its IFD1 thumbnail, XMP), `APP13` (IPTC), the FlashPix and multi-picture `APP2`, every other application segment, comments, the thumbnail of the `JFIF` header, before the first scan and between the scans alike, anything after the end of the image (the secondary images of a multi-picture file) | `JFIF` without its thumbnail, the ICC profile, the `Adobe` segment, the image |
| PNG | `eXIf`, `tEXt`, `zTXt`, `iTXt`, `tIME`, every private or unknown ancillary chunk, anything after `IEND` | the critical chunks, transparency, colour space and profile, gamma, background, pixel size, the frames of an animation |
| WebP | `EXIF`, `XMP `, every unknown chunk; the flags of `VP8X` follow | the image, its alpha, its animation, the ICC profile |
| AVIF | the bytes of the `Exif` and `mime` items, XMP among them, overwritten with zeros in place | every box and every offset, the picture |
| GIF | comments, every application extension but the loop of an animation (`NETSCAPE2.0`, `ANIMEXTS1.0`), anything after the trailer | the frames, the loop, plain text |

A JPEG, PNG or WebP photo that is not kept upright is given back one EXIF tag, its orientation, without which a browser
would show it on its side.

A medium that declares how it was made keeps that one property, its digital source type, written back as in its
renderings (see [Images](images.md)). The stripped file is kept beside the formats of its version and read back; it is
deleted with them. What a version before 0.7 kept, under the key `original-public`, is deleted unread: it could hold the
metadata segments of a JPEG image after its first scan. The purge erases those copies from every medium, under any
source type they were kept for ([The purge](#the-purge)). An image the stripper cannot follow is converted whole by the
format `original` to its own type, which keeps nothing either; a GIF image it cannot follow is refused, and its URL
answers `404`. Any other file, a PDF among them, is served as it is: see its attachments in the [file
explorer](admin.md#the-attachments-of-a-pdf). `MediaLibrary::original()`, `readOriginal()` and `copyOriginalTo()` still
give the file as it was uploaded, for the application's own use.

## Photos kept on their side

Before 0.8.0, the orientation of a photo was not read: its width and height were those of the file, and it was rendered
on its side. After the update, run this command once:

```bash
bin/console phil:media:orientation --dry-run  # how many photos are to be turned
bin/console phil:media:orientation            # corrects them
```

It reads the original of every image, and for each one that is not kept upright:

- corrects the width and height recorded, and renders its tiny preview again;
- moves the focal point to the same place on the picture upright, when the photo was turned by a quarter;
- deletes the renderings and the public original of its current version, rendered again on their next request.

The originals are not changed. A half-turn, a mirror or a square photo keeps its width and height, and nothing recorded
tells whether its focal point was chosen before the correction: the command leaves it and names the medium, for you to
look at. Run again, the command turns nothing twice, and renders the same photos anew.

The URLs do not change. A shared cache asks the application again and gets the photo upright, but a browser that already
holds a rendering keeps it for up to a year: `MediaLibrary::replace()` with the same file gives a medium new URLs, when
that matters.

## Deleting

```php
$library->delete($media);
```

The medium, its versions, its original files and its rendered formats are gone, then its record, then what other
packages derived from it and keep themselves — the renditions and the waveform of `phil/audio-bundle`, say —, through
the services that implement `DerivedFiles` ([Extension points](extension-points.md#derivedfiles)). Moving it to `phil/trash-bundle`'s
trash instead is the application's choice: its handler removes the record and leaves the files for a restore, and
every URL of the medium — the original, each format and width, the URLs that expire, the earlier versions — answers
`404` as soon as the record is gone, a shared cache in front of the application included (see
[Formats](formats.md)). A record that still shows the medium, in a column of type `phil_media`,
decides first: [Records that show media](doctrine.md) describes `restrict`, `set_null` and `keep`, and
`MediaLibrary::usages($media)` lists where a medium is shown, column by column.

The deletion of the derived files is noted in the table `phil_media_derived_deletion` before the record goes, and
dropped once every package has deleted them. A package that fails is reported in the log as a warning, the medium stays
deleted, the other packages are asked all the same, and the purge tries again: a failure, or a process stopped between
the record and the derived files, leaves no orphan for good. A `MediaLibrary` built without `derivedDeletions` notes
nothing and throws the first failure, once every package was asked.

## The purge

```sh
bin/console phil:media:purge              # what the schedule runs, at once
bin/console phil:media:purge --limit=50   # at most 50 deleted media retried in this run
```

`MediaPurge::purge()` does two things, and nothing else:

- **Orphaned derived files**: each deletion noted and not finished is retried once it is an hour old, so that a
  deletion under way is left alone, then an hour after each failed attempt, the least recently tried first, 500 at
  most per run. A medium still there, whose deletion stopped before its record went, drops its deletion and keeps its
  files.
- **Stale public originals**: the copies of the original kept for the public before 0.7, `original-public` and
  `original-public-<hash>`, are erased from the current version of each medium, whatever source type they were kept
  for. The other files of the folder, `original-stripped` among them, stay. It needs a storage that names its files
  (`ListingMediaStorage`), as both adapters of the bundle do; another storage erases none, and says so in the log.

Run again, it finds nothing left. The command answers `1` while a deletion is left, tried in this run or not, and tells
how many and when the oldest was asked. One asked less than an hour ago and never tried is under way, and is not
counted. With Symfony Scheduler and Messenger installed, the bundle adds the schedule `phil_media`, which sends
`PurgeMedia` once a day at 03:30 UTC; a worker consumes it:

```sh
bin/console messenger:consume scheduler_phil_media
```

```yaml
phil_media:
    purge:
        schedule: { enabled: true, every: '1 day', time: '03:30' }   # false: the command alone, from a cron job
```

## Renaming and moving

```php
$media->rename('Été 2026, recadrée.png');   // the name shown and saved; the file and its key stay
$media->moveTo($collection);               // or null, outside every collection
$repository->save($media);
```

`MediaRepository::collections()` lists every collection by name. The [file explorer](admin.md) does the same from a
page.
