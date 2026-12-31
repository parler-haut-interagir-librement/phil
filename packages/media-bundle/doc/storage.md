# Storage

Files are kept by key: an original under `originals/{id}/{version}/{stored name}`, a rendering under
`formats/{id}/{version}/…`. The port is `MediaStorage` — `write()`, `read()`, `deletePrefix()` —, with two adapters.

The stored name is the safe name of the file up to its first dot, then the extension of the type found in its bytes,
from `FileInfo::STORED_EXTENSIONS`: `photo.php.jpg` is stored as `photo.jpg` when it is a JPEG. The safe name is the
ASCII slug of each part of the name between its dots, `été.jpg` giving `ete.jpg` and `日本.png` giving `ri-ben.png`.
The list holds images, office documents, audio, video and archives that hold no program; a type left out of it — a
page, a script, an SVG or XML document, a Java archive, a document with macros, anything unknown — is stored as
`.bin`. No extension of the name sent
reaches the storage, so a directory or a bucket that a web server serves by mistake still holds no script it would run
and no page a browser would open.

## A directory

By default, `FilesystemStorage` keeps files in `storage_dir`, `%kernel.project_dir%/var/media`. A key with `..`, or one
that starts with a slash, is refused before it reaches the disk. A file is written to a temporary file then renamed, so
a reader sees the old file or the new one, never half of it. A deleted key that is a symbolic link is removed alone,
without the files it points to. A file that cannot be written, or a key that cannot be deleted, is an
`MediaStorageFailed` that carries the `IOException` of `symfony/filesystem` as its previous one, and so is a file
present but unreadable.

## Flysystem

With `filesystem`, files are kept on a Flysystem filesystem instead, through `FlysystemStorage`: the service named
must be a `League\Flysystem\FilesystemOperator`. The same keys are refused, and a failure of the filesystem is an
`MediaStorageFailed` that carries Flysystem's exception as its previous one.

```yaml
# config/packages/phil_media.yaml
phil_media:
    filesystem: media.storage
```

A local directory, with `league/flysystem-local`:

```yaml
# config/services.yaml
services:
    media.storage.adapter:
        class: League\Flysystem\Local\LocalFilesystemAdapter
        arguments: ['%kernel.project_dir%/var/media']
    media.storage:
        class: League\Flysystem\Filesystem
        arguments: ['@media.storage.adapter']
```

An S3 bucket, with `league/flysystem-aws-s3-v3`:

```yaml
services:
    media.s3:
        class: Aws\S3\S3Client
        arguments:
            - version: latest
              region: '%env(AWS_REGION)%'
    media.storage.adapter:
        class: League\Flysystem\AwsS3V3\AwsS3V3Adapter
        arguments: ['@media.s3', '%env(MEDIA_BUCKET)%', 'media']
    media.storage:
        class: League\Flysystem\Filesystem
        arguments: ['@media.storage.adapter']
```

The files are still served by `MediaController`, at signed URLs: the bucket stays private, and a CDN in front of the
application keeps the responses, since their URLs carry the version, asking the application again each time whether
the medium is still there (see [Formats](formats.md)). A filesystem defined by
`league/flysystem-bundle` works the same way: name its service.

## A test site on a copy of the public database

Never give two sites the same storage: deleting or replacing a medium on a test site deletes the files of the public
site, whose identifiers its copy of the database shares. A test site keeps its own `storage_dir` and reads the public
originals through `read_only`, a directory or the service of a Flysystem filesystem:

```yaml
phil_media:
    storage_dir: '%kernel.project_dir%/var/media'
    read_only:
        storage_dir: /srv/public/var/media   # or filesystem: public.storage
```

`OverlayMediaStorage` looks for an original in the storage of the site, then in the other one, and never writes nor
deletes anything there; a rendering is never read from the other site, but made anew. Give the test site read-only
access to that storage as well. Empty its own storage each time you copy the public database again: a file kept there
wins over the public one. The files of other packages, such as the renditions of `phil/audio-bundle`, are not read from
the public site: the test site makes them again.

## Failures

`MediaStorageFailed` is a failure of the storage, to be tried again later: `MediaController` answers `503` with
`Retry-After: 60`, which no cache keeps. A storage of your own throws it for a failure, and returns `null` only for a
file that is not there. A network mount that has gone looks like a missing file, and still answers `404`.

## Streaming

Both adapters also implement `StreamingMediaStorage`, which adds `readStream()`: the file as a readable stream, or
`null` when there is none. `FilesystemStorage` opens the file on the disk, `FlysystemStorage` asks the filesystem for
its `readStream()`, so a file in an S3 bucket is read as it arrives. `MediaLibrary::readOriginal()` and
`MediaLibrary::copyOriginalTo()` read through it, and the memory a worker uses stays flat whatever the size of the
file: see [The library](library.md#reading-the-original).

`MediaController` streams audio, video, PDF and other files the same way. A storage that cannot seek, such as S3, reads
up to the start of the range first. A storage without `StreamingMediaStorage` is still read whole.

## Listing

Both adapters also implement `ListingMediaStorage`, which adds `fileNames()`: the names of the files directly in a
folder of keys. `FilesystemStorage` reads the directory without following a symbolic link, `FlysystemStorage` asks the
filesystem for a shallow listing. The purge reads through it the folder of each medium's version, to find the copies
of the original an earlier version kept: see [The purge](library.md#the-purge).

## A storage of the application's own

A `MediaStorage` service of the application's own, aliased to the interface, replaces both adapters. Implementing
`StreamingMediaStorage` as well is optional: without it, the library reads a file whole, then hands it over as a
stream. So is `NamedMediaStorage`: a storage that implements it writes each original through `writeOriginal()`, which
is also given the name the file was sent under, which its key no longer carries; `phil/upload-scan-bundle` gives that
name to the antivirus and to its quarantine. So is `ListingMediaStorage`: without it, the purge erases no stale public
original.
