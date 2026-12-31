<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Application;

use DateTimeImmutable;
use Phil\MediaBundle\Application\Contract\DeclaredDataMining;
use Phil\MediaBundle\Application\Contract\DeclaredSourceType;
use Phil\MediaBundle\Application\Contract\DerivedFiles;
use Phil\MediaBundle\Application\Contract\NamedMediaStorage;
use Phil\MediaBundle\Application\Contract\SvgPurifier;
use Phil\MediaBundle\Application\Pdf\PdfAttachments;
use Phil\MediaBundle\Application\Xmp\ImageOrientation;
use Phil\MediaBundle\Application\Xmp\PublicOriginal;
use Phil\MediaBundle\Application\Xmp\SourceTypeXmp;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Exception\MediaInUse;
use Phil\MediaBundle\Domain\Media\DeclaredField;
use Phil\MediaBundle\Domain\Media\Orientation;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Domain\Model\MediaCollection;
use Phil\MediaBundle\Domain\Repository\DerivedFilesDeletionRepository;
use Phil\MediaBundle\Domain\Repository\MediaRepository;
use Phil\MediaBundle\Domain\ValueObject\FileInfo;
use Phil\MediaBundle\Domain\ValueObject\MediaId;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Mime\FileinfoMimeTypeGuesser;
use Throwable;

/**
 * The media library: files uploaded and replaced, their versions kept, deleted with everything rendered from them;
 * their images rendered to the configured formats, and their narrower widths, on first request, then kept. The
 * format `original` is the file itself, converted whole to another type.
 *
 * With a placeholder format, each version of a raster image gets its tiny preview, a WebP `data:` URL kept on the
 * medium, computed once when the file arrives. With an SVG purifier, an SVG image is purified and optimised before it
 * is kept, and purified again the first time it is served, so that one kept before the purifier was turned on is
 * served as safely as the others.
 *
 * With the declared source types, each image rendered from a medium that declares how it was made carries that
 * digital source type in its XMP, `Iptc4xmpExt:DigitalSourceType`, and no other metadata: the marking of generated or
 * edited media survives the stripping of EXIF, GPS and the original's XMP. With the declared data mining, the
 * reservation of a medium, `plus:DataMining`, joins it in the same packet. A rendering of a medium that declares
 * nothing carries no metadata at all. The original the public is served, `publicOriginal()`, is stripped the same way.
 */
final readonly class MediaLibrary
{
    public const array TYPES = ['webp' => 'image/webp', 'avif' => 'image/avif', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];

    /** The media types of the images the processors read: the only ones rendered to formats and previews. */
    public const array RASTER_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif'];

    public const string SVG = 'image/svg+xml';

    /** The longest placeholder kept: a preview that comes out larger is not worth inlining in every page. */
    public const int PLACEHOLDER_MAX = 4096;

    /**
     * @param array<string, ImageFormat>          $formats          by name
     * @param ImageFormat|null                    $original         how the file itself is converted; quality 80, no narrower width by default
     * @param MediaReferences                     $references       the records that show media, which a deletion respects; none by default
     * @param ImageFormat|null                    $placeholder      the format of the tiny previews, rendered to WebP; none by default
     * @param SvgPurifier|null                    $svg              what purifies SVG images before they are kept; kept as uploaded by default
     * @param DeclaredSourceType|null             $sourceTypes      how media declare they were made, written into their renderings; nothing written by default
     * @param LoggerInterface|null                $logger           where a failed copy that cannot be removed, or derived files left for the purge, are reported; nowhere by default
     * @param iterable<DerivedFiles>              $derivedFiles     what other packages derive from a medium, deleted with it; nothing by default
     * @param DeclaredDataMining|null             $dataMining       whether the mining of media is reserved, written into their renderings; nothing written by default
     * @param DerivedFilesDeletionRepository|null $derivedDeletions where the deletions of derived files are noted until done, for the purge to retry; a failure is thrown by default
     * @param int<0, max>|null                    $maxBytes         the most bytes a file brought in holds, for it is read whole in memory; no bound by default
     */
    public function __construct(
        private MediaRepository $media,
        private MediaStorage $storage,
        private ImageProcessor $images,
        private ClockInterface $clock,
        private array $formats = [],
        private ?ImageFormat $original = null,
        private MediaReferences $references = new NoMediaReferences(),
        private ?ImageFormat $placeholder = null,
        private ?SvgPurifier $svg = null,
        private ?DeclaredSourceType $sourceTypes = null,
        private ?LoggerInterface $logger = null,
        private iterable $derivedFiles = [],
        private ?DeclaredDataMining $dataMining = null,
        private ?DerivedFilesDeletionRepository $derivedDeletions = null,
        private ?int $maxBytes = null,
    ) {
    }

    public function upload(string $path, string $filename, ?MediaCollection $collection = null): Media
    {
        [$file, $contents] = $this->read($path, $filename);
        $media = Media::upload($file, $collection, $this->now());
        $this->writeOriginal($media, $contents);
        $this->media->save($media);
        $this->placeholder($media);

        return $media;
    }

    /**
     * Gives the medium a new file. The renderings of the previous version are deleted: its URLs answer `404`.
     *
     * @return list<DeclaredField> what was declared of the previous file and still stands: to be shown to the person who
     *                             replaces it, and read again
     *
     * @phpstan-impure
     */
    public function replace(Media $media, string $path, string $filename): array
    {
        $previous = $media->version();
        [$file, $contents] = $this->read($path, $filename);
        $version = $media->replace($file, $this->now());
        $this->writeOriginal($media, $contents);
        $this->media->save($media, $version);
        $this->storage->deletePrefix(\sprintf('formats/%s/%d/', $media->id, $previous));
        $this->placeholder($media);

        return $media->declared();
    }

    /**
     * The tiny preview of the medium's current version, as a `data:` URL: the one kept, or, with a placeholder format,
     * rendered once and kept with the medium. `null` without a placeholder format, for a file that is not a raster
     * image of known size, or when the image cannot be rendered.
     */
    public function placeholder(Media $media): ?string
    {
        $file = $media->file();

        if (null !== $media->placeholder() || !$this->placeholder instanceof ImageFormat || null === $file->width || !\in_array($file->mimeType, self::RASTER_TYPES, true)) {
            return $media->placeholder();
        }

        try {
            $placeholder = 'data:image/webp;base64,'.sodium_bin2base64($this->images->render($this->original($media), $this->placeholder, $media->focalPoint(), 'webp'), \SODIUM_BASE64_VARIANT_ORIGINAL);
        } catch (InvalidMedia) {
            return null;
        }

        if (\strlen($placeholder) > self::PLACEHOLDER_MAX) {
            return null;
        }

        $media->preview($placeholder);
        $this->media->save($media);

        return $placeholder;
    }

    /**
     * Whether the library computes tiny previews: a placeholder format is configured.
     */
    public function hasPlaceholders(): bool
    {
        return $this->placeholder instanceof ImageFormat;
    }

    /**
     * The medium's SVG image purified, to be served as `image/svg+xml`: purified the first time it is asked for, then
     * kept beside the formats of its version and read back. `null` without an SVG purifier or for a file that is not an
     * SVG image, which is then served as it was kept.
     */
    public function purifiedSvg(Media $media): ?string
    {
        if (!$this->svg instanceof SvgPurifier || self::SVG !== $media->file()->mimeType) {
            return null;
        }

        $key = \sprintf('formats/%s/%d/purified.svg', $media->id, $media->version());
        $purified = $this->storage->read($key);

        if (null === $purified) {
            $purified = $this->svg->purify($this->original($media));
            $this->storage->write($key, $purified);
        }

        return $purified;
    }

    /**
     * Moves the medium's focal point and saves it. When it moves, the renderings around the previous one are deleted;
     * the formats are rendered anew on their next request.
     */
    public function focus(Media $media, float $x, float $y): void
    {
        $before = $media->focalPoint();
        $media->focus($x, $y);
        $this->media->save($media);

        if ($this->renderedKey($before) !== $this->renderedKey($media->focalPoint())) {
            $this->storage->deletePrefix(\sprintf('formats/%s/%d/', $media->id, $media->version()));
        }
    }

    /**
     * The orientation the medium's file declares; upright for a file that is not an image of known size.
     *
     * @throws InvalidMedia when the file is missing
     */
    public function orientation(Media $media): Orientation
    {
        return null === $media->file()->width ? Orientation::Upright : ImageOrientation::read($this->original($media));
    }

    /**
     * Corrects a medium kept before its orientation was read: its width and height, its tiny preview and, for a photo
     * on its side, its focal point, chosen on that picture; everything rendered from its current version is deleted, to
     * be rendered upright. Nothing is changed for an upright file.
     *
     * @return bool whether its focal point is to be looked at: it was moved, and nothing recorded tells whether that
     *              was before the correction — a half-turn or a mirror keeps the width and the height, as a square does
     *
     * @throws InvalidMedia when the file is missing
     */
    public function straighten(Media $media): bool
    {
        $orientation = $this->orientation($media);

        if (Orientation::Upright === $orientation) {
            return false;
        }

        $file = $media->file();
        $stored = @getimagesizefromstring($this->original($media));
        $turned = false !== $stored && [$file->width, $file->height] === [$stored[0], $stored[1]] && $orientation->size($stored[0], $stored[1]) !== [$stored[0], $stored[1]];

        if ($turned) {
            $media->turn($orientation);
        }

        $media->forgetPreview();
        $this->media->save($media);
        $this->storage->deletePrefix(\sprintf('formats/%s/%d/', $media->id, $media->version()));
        $this->placeholder($media);

        return [0.5, 0.5] !== $media->focalPoint() && (!$orientation->swapsSides() || $file->width === $file->height);
    }

    /**
     * Deletes the medium, its versions, everything rendered from it, its record, then the files other packages derive
     * from it (`DerivedFiles`). A record that still shows it decides first: a column that restricts refuses the deletion
     * with `MediaInUse`, one set to `set_null` is emptied, one that keeps is left alone.
     *
     * With `DerivedFilesDeletionRepository`, the deletion of the derived files is noted before the record goes, and
     * dropped once done: a package that fails to delete its files is reported in the log, the medium stays deleted, and
     * `MediaPurge` tries again. Without it, the first failure is thrown once every package was asked.
     */
    public function delete(Media $media): void
    {
        $id = MediaId::fromString($media->id);
        $references = $this->references->of($id);
        $places = [];

        foreach ($references as $reference) {
            if (DeleteBehaviour::Restrict === $reference->behaviour) {
                $places[] = $reference->place();
            }
        }

        if ([] !== $places) {
            throw MediaInUse::by($media->id, $places);
        }

        foreach ($references as $reference) {
            if (DeleteBehaviour::SetNull === $reference->behaviour) {
                $this->references->detach($id, $reference);
            }
        }

        $owners = new DerivedFilesOwners($this->derivedFiles);
        $derived = $owners->any();

        if ($derived) {
            $this->derivedDeletions?->request($media->id, $this->now());
        }

        $this->storage->deletePrefix('originals/'.$media->id);
        $this->storage->deletePrefix('formats/'.$media->id);

        $this->media->remove($media);

        if (!$derived) {
            return;
        }

        // After the record: a job that saves a derived file asks whether the medium is still there once it has saved,
        // and deletes what it saved when it is not.
        $failure = $owners->deleteFor($media->id);

        if (!$failure instanceof Throwable) {
            $this->derivedDeletions?->done($media->id);

            return;
        }

        if (!$this->derivedDeletions instanceof DerivedFilesDeletionRepository) {
            throw $failure;
        }

        $this->derivedDeletions->failed($media->id, $this->now(), $failure->getMessage());
        $this->logger?->warning('The files derived from the medium {media} were not all deleted; the purge tries again.', ['media' => $media->id, 'exception' => $failure]);
    }

    /**
     * The records that show the medium, column by column.
     *
     * @return list<MediaReference>
     */
    public function usages(Media $media): array
    {
        return $this->references->of(MediaId::fromString($media->id));
    }

    /**
     * The current version's file, read whole into memory; `readOriginal()` and `copyOriginalTo()` read it as a stream.
     */
    public function original(Media $media): string
    {
        return $this->storage->read($media->storageKey()) ?? throw $this->missing($media);
    }

    /**
     * The current version's file as the public is served it: an image stripped of its metadata — EXIF with its GPS
     * position and its thumbnail, XMP, IPTC, comments — without being decoded again, and marked with its declared
     * digital source type and its data mining reservation when it declares them. With its orientation, without which a
     * browser would show a photo on its side, they are the only metadata it keeps. Stripped the first time it is asked for, then
     * kept beside the formats of its version. An image the stripper cannot read is converted whole by the format
     * `original` instead, which keeps nothing either; a GIF image it cannot read is refused. Any other file is the file.
     *
     * @throws InvalidMedia when the file is missing, or an image can be neither stripped nor converted
     */
    public function publicOriginal(Media $media): string
    {
        $mimeType = $media->file()->mimeType;

        if (!\in_array($mimeType, PublicOriginal::TYPES, true)) {
            return $this->original($media);
        }

        [$packet, $variant] = $this->marking($media);
        $key = \sprintf('formats/%s/%d/original-stripped%s', $media->id, $media->version(), $variant);
        $served = $this->storage->read($key);

        if (null === $served) {
            // Before 0.7, a JPEG image kept the metadata segments that followed its first scan: what was cached under
            // the earlier key is deleted, never served.
            $this->storage->deletePrefix(\sprintf('formats/%s/%d/original-public%s', $media->id, $media->version(), $variant));
            $original = $this->original($media);
            $type = array_search($mimeType, self::TYPES, true);
            $stripped = PublicOriginal::strip($original, $mimeType);
            $served = $stripped ?? $this->converted($media, $original, $type);
            $served = null === $packet || false === $type ? $served : SourceTypeXmp::embed($served, $type, $packet);
            // Written last, for the packet replaces any EXIF; a converted image is upright already.
            $served = null === $stripped ? $served : ImageOrientation::write($served, $mimeType, ImageOrientation::read($original));
            $this->storage->write($key, $served);
        }

        return $served;
    }

    /**
     * The files the medium's PDF document carries inside it, to be seen before it is published; `null` for a medium that
     * is not a PDF document.
     *
     * @throws InvalidMedia when the file is missing
     */
    public function pdfAttachments(Media $media): ?PdfAttachments
    {
        return 'application/pdf' === $media->file()->mimeType ? PdfAttachments::of($this->original($media)) : null;
    }

    /**
     * The current version's file as a readable stream positioned at its start, which the caller closes. A storage that
     * implements `StreamingMediaStorage` streams it from where it is kept; another one reads it whole first.
     *
     * @return resource
     *
     * @throws InvalidMedia when the file is missing or the storage fails
     */
    public function readOriginal(Media $media): mixed
    {
        return MediaStreams::open($this->storage, $media->storageKey()) ?? throw $this->missing($media);
    }

    /**
     * Copies the current version's file to a local path, for a tool that reads files, in chunks of bounded size: the
     * file is never held whole in memory. A path with a stream wrapper (`scheme://`) is refused; the file at the path
     * is replaced, and removed when the copy fails or throws; a removal that fails too is a warning in the log.
     *
     * @throws InvalidMedia when the path is refused, the file is missing, or the copy fails
     */
    public function copyOriginalTo(Media $media, string $path): void
    {
        if ('' === $path || str_contains($path, '://')) {
            throw InvalidMedia::because(\sprintf('"%s" is not a local path.', $path));
        }

        $source = $this->readOriginal($media);

        try {
            $target = @fopen($path, 'w');

            if (false === $target) {
                throw $this->notCopied($media, $path);
            }

            $copied = false;

            try {
                $copied = stream_copy_to_stream($source, $target);
            } finally {
                fclose($target);

                if (false === $copied) {
                    try {
                        new Filesystem()->remove($path);
                    } catch (IOException $ioException) {
                        // The copy's failure is what the caller is told; the partial file left behind is logged.
                        $this->logger?->warning('The failed copy of {media} could not be removed from {path}.', ['media' => $media->id, 'path' => $path, 'exception' => $ioException]);
                    }
                }
            }

            if (false === $copied) {
                throw $this->notCopied($media, $path);
            }
        } finally {
            fclose($source);
        }
    }

    /**
     * The XMP packet of the medium's renderings, `null` when it declares nothing, and the suffix of their keys: a
     * rendering marked is a file of its own, so that declaring, or changing, a source type or a reservation renders
     * anew. A source type alone keeps the suffix it had before the reservations, its address hashed.
     *
     * @return array{?string, string}
     */
    private function marking(Media $media): array
    {
        $sourceType = $this->sourceTypes?->uriOf($media);
        $dataMining = $this->dataMining?->uriOf($media);

        if (null === $dataMining) {
            return null === $sourceType ? [null, ''] : [SourceTypeXmp::packet($sourceType), '-'.hash('xxh3', $sourceType)];
        }

        $packet = SourceTypeXmp::packet($sourceType, $dataMining, $this->dataMining->constraintsOf($media));

        return [$packet, '-'.hash('xxh3', $packet)];
    }

    /**
     * The medium's image in a format and a file type, at one of the format's narrower widths or not, rendered the
     * first time, then read back.
     */
    public function rendered(Media $media, string $format, string $type, ?int $width = null): string
    {
        $imageFormat = $this->renderingFormat($media, $format, $type, $width);
        [$x, $y] = $media->focalPoint();
        [$packet, $variant] = $this->marking($media);
        $folder = \sprintf('formats/%s/%d/%s-%s', $media->id, $media->version(), $format, $this->renderedKey([$x, $y]));
        $end = \sprintf('%s%s.%s', null === $width ? '' : '@'.$width, $variant, $type);
        $key = $folder.'-'.$imageFormat->fingerprint().$end;
        $rendered = $this->storage->read($key);

        if (null === $rendered) {
            // Before 0.9, the key did not tell a format from what it was before it was configured otherwise.
            $this->storage->deletePrefix($folder.$end);
            $rendered = $this->images->render($this->original($media), $imageFormat, [$x, $y], $type);
            $rendered = null === $packet ? $rendered : SourceTypeXmp::embed($rendered, $type, $packet);
            $this->storage->write($key, $rendered);
        }

        return $rendered;
    }

    /**
     * What the address of a rendering changes with, beside the version: its format as it is configured and, when the
     * medium is given, its focal point. `null` for a format or a width that is not declared, whose address answers `404`.
     */
    public function addressMark(string $format, ?int $width = null, ?Media $media = null): ?string
    {
        try {
            $imageFormat = $this->format($format);
            $imageFormat = null === $width ? $imageFormat : $imageFormat->atWidth($width);
        } catch (InvalidMedia) {
            return null;
        }

        return substr(hash('xxh3', $imageFormat->fingerprint().($media instanceof Media ? '-'.$this->renderedKey($media->focalPoint()) : '')), 0, 8);
    }

    /**
     * The format a rendering of the medium follows, at its narrower width or not, checked before anything is read.
     *
     * @throws InvalidMedia for a format, a width or a file type that is not declared, or a medium that is no image
     */
    public function renderingFormat(Media $media, string $format, string $type, ?int $width = null): ImageFormat
    {
        $imageFormat = $this->format($format);
        $imageFormat = null === $width ? $imageFormat : $imageFormat->atWidth($width);

        if (!isset(self::TYPES[$type])) {
            throw InvalidMedia::because(\sprintf('An image is rendered as %s; not as "%s".', implode(', ', array_keys(self::TYPES)), $type));
        }

        if (!$media->file()->isImage()) {
            throw InvalidMedia::because(\sprintf('%s is not an image.', $media->id));
        }

        return $imageFormat;
    }

    /**
     * @return list<string>
     */
    public function formats(): array
    {
        return array_keys($this->formats);
    }

    /**
     * A declared format, or `original`.
     */
    public function format(string $name): ImageFormat
    {
        if ('original' === $name) {
            return $this->original ?? ImageFormat::original();
        }

        return $this->formats[$name] ?? throw InvalidMedia::because(\sprintf('There is no format "%s".', $name));
    }

    /**
     * The focal point in hundredths, as rendered files are named: `50-50`.
     *
     * @param array{float, float} $focalPoint
     */
    private function renderedKey(array $focalPoint): string
    {
        return \sprintf('%d-%d', (int) round($focalPoint[0] * 100), (int) round($focalPoint[1] * 100));
    }

    private function writeOriginal(Media $media, string $contents): void
    {
        if ($this->storage instanceof NamedMediaStorage) {
            $this->storage->writeOriginal($media->storageKey(), $contents, $media->file()->filename);

            return;
        }

        $this->storage->write($media->storageKey(), $contents);
    }

    /**
     * What is known of the file and its contents, an SVG image purified first. The path names a file of this server: one
     * that starts with a stream wrapper — `http://`, `ftp://`, `phar://`, `data:` — is refused before it is touched,
     * for the library would fetch it from the network or open the archive (the SSRF of Statamic's Glide).
     *
     * @return array{FileInfo, string}
     */
    private function read(string $path, string $filename): array
    {
        $size = 1 === preg_match('{^([A-Za-z][A-Za-z0-9+.-]*):}', $path, $scheme) && \in_array(strtolower($scheme[1]), stream_get_wrappers(), true) ? false : @filesize($path);

        if (false === $size || !is_file($path) || !is_readable($path)) {
            throw InvalidMedia::because(\sprintf('The file "%s" cannot be read.', $filename));
        }

        if (null !== $this->maxBytes && $size > $this->maxBytes) {
            throw $this->tooLarge($filename, $this->maxBytes);
        }

        // Found in the bytes by finfo alone: the name the file was sent under is never trusted, and the other guesser of
        // symfony/mime runs the `file` command.
        $mimeType = new FileinfoMimeTypeGuesser()->guessMimeType($path) ?? 'application/octet-stream';

        // One byte past the bound tells a file that grew since its size was read.
        $contents = (string) file_get_contents($path, length: null === $this->maxBytes ? null : $this->maxBytes + 1);

        if (null !== $this->maxBytes && \strlen($contents) > $this->maxBytes) {
            throw $this->tooLarge($filename, $this->maxBytes);
        }

        if ($this->svg instanceof SvgPurifier && self::SVG === $mimeType) {
            $contents = $this->svg->purify($contents);

            return [FileInfo::of($filename, $mimeType, \strlen($contents)), $contents];
        }

        $dimensions = @getimagesize($path);
        [$width, $height] = false === $dimensions ? [null, null] : ImageOrientation::read($contents)->size($dimensions[0], $dimensions[1]);

        return [FileInfo::of($filename, $mimeType, $size, $width, $height), $contents];
    }

    private function tooLarge(string $filename, int $maxBytes): InvalidMedia
    {
        return InvalidMedia::because(\sprintf('The file "%s" is larger than %d bytes, the most a medium holds.', $filename, $maxBytes));
    }

    /**
     * An image the stripper cannot read, converted whole to its own type by the format `original`.
     *
     * @param string|false $type the file type of the image, `false` for one the processors do not write
     */
    private function converted(Media $media, string $original, string|false $type): string
    {
        if (false === $type) {
            throw InvalidMedia::because(\sprintf('The file of %s cannot be served without its metadata.', $media->id));
        }

        return $this->images->render($original, $this->format('original'), $media->focalPoint(), $type);
    }

    private function missing(Media $media): InvalidMedia
    {
        return InvalidMedia::because(\sprintf('The file of %s is missing.', $media->id));
    }

    private function notCopied(Media $media, string $path): InvalidMedia
    {
        return InvalidMedia::because(\sprintf('The file of %s cannot be copied to "%s".', $media->id, $path));
    }

    private function now(): DateTimeImmutable
    {
        return $this->clock->now();
    }
}
