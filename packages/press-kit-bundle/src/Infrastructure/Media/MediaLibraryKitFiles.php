<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Infrastructure\Media;

use Override;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Exception\MediaStorageFailed;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Domain\Repository\MediaRepository;
use Phil\PressKitBundle\Application\Contract\KitFiles;
use Phil\PressKitBundle\Application\KitFile;
use Phil\PressKitBundle\Application\KitMedium;

/**
 * The files of the kit from phil/media-bundle: each medium's current version as the public is served it, an image
 * stripped of its metadata by `MediaLibrary::publicOriginal()`. A medium deleted, or whose file is missing, is none.
 */
final readonly class MediaLibraryKitFiles implements KitFiles
{
    public function __construct(
        private MediaRepository $media,
        private MediaLibrary $library,
    ) {
    }

    #[Override]
    public function file(string $medium): ?KitFile
    {
        $media = $this->media->get($medium);

        if (!$media instanceof Media) {
            return null;
        }

        try {
            $contents = $this->library->publicOriginal($media);
        } catch (MediaStorageFailed $mediaStorageFailed) {
            // A kit made during the failure would lack its files without a word.
            throw $mediaStorageFailed;
        } catch (InvalidMedia) {
            return null;
        }

        return new KitFile($media->file()->filename, $media->file()->mimeType, $contents);
    }

    #[Override]
    public function describe(string $medium): ?KitMedium
    {
        $media = $this->media->get($medium);

        return $media instanceof Media ? new KitMedium($media->file()->size, $media->credit(), $media->licenseId()) : null;
    }
}
