<?php

declare(strict_types=1);

namespace Phil\SitemapBundle\Tests\Unit;

use Phil\Sitemap\Image;
use Phil\Sitemap\Url;
use Phil\SitemapBundle\Contract\ImageVisibility;
use Phil\SitemapBundle\Infrastructure\PopulateSitemap;
use Phil\SitemapBundle\Infrastructure\PublicImages;
use Phil\SitemapBundle\Infrastructure\Sitemaps;
use Phil\SitemapBundle\Tests\Unit\Fixture\Folders;
use Phil\SitemapBundle\Tests\Unit\Fixture\GalleryPages;
use Phil\SitemapBundle\Tests\Unit\Fixture\Kept;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[CoversClass(PublicImages::class)]
#[CoversClass(Sitemaps::class)]
final class PublicImagesTest extends TestCase
{
    /**
     * A gallery made private takes its images out of the sitemap, though each image keeps its own published status,
     * from the providers and the listeners alike; the page itself stays, with the images still public.
     */
    public function testTheImagesOfAPrivateFolderLeaveTheSitemap(): void
    {
        $folders = new Folders(['/galleries' => true, '/galleries/summer' => true, '/galleries/winter' => true]);
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(PopulateSitemap::class, static function (PopulateSitemap $event): void {
            $event->urls->add(new Url('https://example.com/winter', images: [new Image('https://example.com/galleries/winter/snow.jpg')]), 'galleries');
        });
        $sitemaps = new Sitemaps([new GalleryPages()], $dispatcher, [$folders]);

        self::assertSame([
            'https://example.com/summer' => ['https://example.com/galleries/summer/beach.jpg', 'https://example.com/galleries/summer/sun.jpg', 'https://example.com/logo.png'],
            'https://example.com/winter' => ['https://example.com/galleries/winter/snow.jpg'],
        ], $this->images($sitemaps));

        $folders->make('/galleries/summer', false);
        self::assertSame([
            'https://example.com/summer' => ['https://example.com/logo.png'],
            'https://example.com/winter' => ['https://example.com/galleries/winter/snow.jpg'],
        ], $this->images($sitemaps));

        $folders->make('/galleries', false);
        self::assertSame(['https://example.com/summer' => ['https://example.com/logo.png'], 'https://example.com/winter' => []], $this->images($sitemaps));
    }

    /**
     * An image stays only when every visibility holds it public; a page whose images all stay is the page given.
     */
    public function testEveryVisibilityIsAsked(): void
    {
        $page = new Url('https://example.com/a', images: [new Image('https://example.com/a.png'), new Image('https://example.com/b.png')]);
        $refusesB = new class implements ImageVisibility {
            public function isPublic(string $location): bool
            {
                return !str_ends_with($location, 'b.png');
            }
        };
        $allows = new class implements ImageVisibility {
            public function isPublic(string $location): bool
            {
                return true;
            }
        };
        $kept = new Kept();

        new PublicImages($kept, [$allows, $refusesB])->add($page, 'one');
        new PublicImages($kept, [$refusesB, $allows])->add($page, 'two');
        new PublicImages($kept, [$allows])->add($page, 'three');
        new PublicImages($kept, [])->add($page, 'four');

        self::assertSame(['one', 'two', 'three', 'four'], array_column($kept->added, 1));
        self::assertSame([['https://example.com/a.png'], ['https://example.com/a.png']], [array_map(static fn (Image $image): string => $image->loc, $kept->added[0][0]->images), array_map(static fn (Image $image): string => $image->loc, $kept->added[1][0]->images)]);
        self::assertSame([$page, $page], [$kept->added[2][0], $kept->added[3][0]]);
    }

    /**
     * @return array<string, list<string>>
     */
    private function images(Sitemaps $sitemaps): array
    {
        $images = [];

        foreach ($sitemaps->build()->sections()['galleries'] as $url) {
            $images[$url->loc] = array_map(static fn (Image $image): string => $image->loc, $url->images);
        }

        return $images;
    }
}
