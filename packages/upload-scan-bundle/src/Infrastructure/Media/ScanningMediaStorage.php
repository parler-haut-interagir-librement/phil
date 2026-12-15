<?php

declare(strict_types=1);

namespace Phil\UploadScanBundle\Infrastructure\Media;

use Override;
use Phil\MediaBundle\Application\Contract\NamedMediaStorage;
use Phil\MediaBundle\Application\MediaStorage;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\UploadScanBundle\Application\UploadScanner;

/**
 * The storage of `phil/media-bundle` behind the antivirus: every original written — an upload, a replacement, an image
 * of an imported document — is inspected first, under the context `media`, and refused with `InvalidMedia` unless the
 * policy keeps it. What the library renders from an original is not scanned again.
 *
 * The antivirus, its events and the record of the quarantine get the name the original was sent under,
 * `photo.php.jpg`, rather than the last segment of its key, `photo.bin`, which only says what its bytes are.
 */
final readonly class ScanningMediaStorage implements NamedMediaStorage
{
    public function __construct(
        private MediaStorage $inner,
        private UploadScanner $scanner,
    ) {
    }

    #[Override]
    public function writeOriginal(string $key, string $contents, string $filename): void
    {
        $this->scan($contents, $filename);
        $this->inner->write($key, $contents);
    }

    #[Override]
    public function write(string $key, string $contents): void
    {
        if (str_starts_with($key, 'originals/')) {
            $this->scan($contents, basename($key));
        }

        $this->inner->write($key, $contents);
    }

    #[Override]
    public function read(string $key): ?string
    {
        return $this->inner->read($key);
    }

    #[Override]
    public function deletePrefix(string $prefix): void
    {
        $this->inner->deletePrefix($prefix);
    }

    /**
     * @throws InvalidMedia
     */
    private function scan(string $contents, string $filename): void
    {
        $inspection = $this->scanner->inspectContents($contents, $filename, 'media');

        if ($inspection->infected()) {
            throw InvalidMedia::because('The file contains a threat and was refused.');
        }

        if (!$inspection->accepted()) {
            throw InvalidMedia::because('The file could not be checked for threats. Please try again later.');
        }
    }
}
