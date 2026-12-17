<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Infrastructure\Twig;

use Phil\GalleryBundle\Application\AlbumPage;
use Phil\MediaBundle\Infrastructure\Twig\MediaExtension;
use Twig\Attribute\AsTwigFunction;

/**
 * `gallery_images(page)`, `gallery_images(page, 'thumbnail', 640)`: the photos of an album page as the `images` of the
 * `Gallery` recipe of phil/ux-kit-bundle, each thumbnail in a format of phil/media-bundle and its signed URL, the original as
 * the image its lightbox shows.
 *
 * ```twig
 * <twig:Gallery id="album" label="{{ page.album.title }}" :lightbox="true" :images="gallery_images(page)" />
 * ```
 */
final readonly class GalleryExtension
{
    public function __construct(
        private MediaExtension $media,
    ) {
    }

    /**
     * @return list<array{src: string, alt: string, width: ?int, height: ?int, caption: ?string, credit: ?string, license: string, full: array{src: string, width: ?int, height: ?int}}>
     */
    #[AsTwigFunction(name: 'gallery_images')]
    public function images(AlbumPage $page, string $thumbnail = 'thumbnail', ?int $width = null): array
    {
        $images = [];

        foreach ($page->photos as $view) {
            $file = $view->media->file();
            $images[] = [
                'src' => $this->media->url($view->media, $thumbnail, null, $width),
                'alt' => (string) $view->alt,
                'width' => $file->width,
                'height' => $file->height,
                'caption' => $view->photo->caption(),
                'credit' => $view->media->credit(),
                'license' => $view->media->licenseId(),
                'full' => ['src' => $this->media->url($view->media), 'width' => $file->width, 'height' => $file->height],
            ];
        }

        return $images;
    }
}
