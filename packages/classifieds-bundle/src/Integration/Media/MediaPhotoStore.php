<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Integration\Media;

use Override;
use Phil\ClassifiedsBundle\Application\Contract\PhotoStore;
use Phil\ClassifiedsBundle\Application\PhotoImage;
use Phil\ClassifiedsBundle\Domain\Exception\AdProblem;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidAd;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Domain\Model\MediaCollection;
use Phil\MediaBundle\Domain\Repository\MediaRepository;
use Phil\MediaBundle\Infrastructure\Twig\MediaExtension;

/**
 * The photos in the library of phil/media-bundle, in a collection of their own. They are served as WebP renderings,
 * which carry neither the position, the camera nor any other metadata of the file received.
 */
final readonly class MediaPhotoStore implements PhotoStore
{
    public const string COLLECTION_NAME = 'Classified ads';

    private const string ORIGINAL = 'original';

    /**
     * @param string $format a format of phil/media-bundle, or `original` for the whole image
     */
    public function __construct(
        private MediaLibrary $library,
        private MediaRepository $media,
        private MediaExtension $urls,
        private string $collection,
        private string $format,
    ) {
    }

    #[Override]
    public function add(string $path): string
    {
        $collection = $this->media->collection($this->collection);

        if (!$collection instanceof MediaCollection) {
            $collection = MediaCollection::create($this->collection, self::COLLECTION_NAME);
            $this->media->save($collection);
        }

        // The name of the file received says something of its author, and is of no use here.
        try {
            return $this->library->upload($path, 'photo', $collection)->id;
        } catch (InvalidMedia $invalidMedia) {
            // The library has bounds of its own, such as `max_file_bytes`.
            throw InvalidAd::because(AdProblem::InvalidPhoto, 'The media library refuses the photo.', $invalidMedia);
        }
    }

    /**
     * A medium of another collection is left alone.
     */
    #[Override]
    public function remove(string ...$ids): void
    {
        foreach ($this->found(...$ids) as $media) {
            $this->library->delete($media);
        }
    }

    #[Override]
    public function images(string ...$ids): array
    {
        return array_map(function (Media $media): PhotoImage {
            $whole = self::ORIGINAL === $this->format;

            return new PhotoImage($this->urls->url($media, $this->format, 'webp'), $whole ? $media->file()->width : null, $whole ? $media->file()->height : null);
        }, $this->found(...$ids));
    }

    /**
     * @return array<string, Media>
     */
    private function found(string ...$ids): array
    {
        return [] === $ids ? [] : array_filter(
            $this->media->getMany(...$ids),
            fn (Media $media): bool => $media->collection()?->key === $this->collection,
        );
    }
}
