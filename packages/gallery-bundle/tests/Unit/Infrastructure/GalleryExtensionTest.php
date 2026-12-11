<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit\Infrastructure;

use Phil\GalleryBundle\Application\AlbumPage;
use Phil\GalleryBundle\Application\Contributions;
use Phil\GalleryBundle\Application\Galleries;
use Phil\GalleryBundle\Application\GalleryPages;
use Phil\GalleryBundle\Domain\ContributionPolicy;
use Phil\GalleryBundle\Domain\Visibility;
use Phil\GalleryBundle\Infrastructure\Twig\GalleryExtension;
use Phil\GalleryBundle\Tests\Fixture\World;
use Phil\MediaBundle\Application\UrlSigner;
use Phil\MediaBundle\Infrastructure\Twig\MediaExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(GalleryExtension::class)]
final class GalleryExtensionTest extends TestCase
{
    public function testTheImagesOfTheGalleryRecipe(): void
    {
        $world = new World();
        $galleries = new Galleries($world->desk);
        $album = $galleries->create(World::EDITOR, 'Camp', null, Visibility::Public);
        $media = $world->media->image('A medium', 1_600, 1_200);
        $photo = $galleries->add($album->id(), World::EDITOR, $media->id, 'Day one', 'A tent');
        $plain = $world->media->image('Another', 800, 600);
        $galleries->add($album->id(), World::EDITOR, $plain->id);
        $page = new GalleryPages($world->desk)->album($album->id(), null);

        $images = new GalleryExtension($this->media())->images($page, 'card', 640);

        self::assertCount(2, $images);
        self::assertSame(['src', 'alt', 'width', 'height', 'caption', 'credit', 'license', 'full'], array_keys($images[0]));
        self::assertStringStartsWith(\sprintf('/media/%s/1/card@640.webp?', $media->id), $images[0]['src']);
        self::assertSame('A tent', $images[0]['alt']);
        self::assertSame(1_600, $images[0]['width']);
        self::assertSame(1_200, $images[0]['height']);
        self::assertSame($photo->caption(), $images[0]['caption']);
        self::assertSame('Studio', $images[0]['credit']);
        self::assertSame('all-rights-reserved', $images[0]['license']);
        self::assertStringStartsWith(\sprintf('/media/%s/1/original?', $media->id), $images[0]['full']['src']);
        self::assertSame(1_600, $images[0]['full']['width']);
        self::assertSame(1_200, $images[0]['full']['height']);
        self::assertSame('Another', $images[1]['alt']);
        self::assertNull($images[1]['caption']);
        self::assertSame(800, $images[1]['full']['width']);
    }

    public function testTheThumbnailFormatByDefault(): void
    {
        $world = new World();
        $galleries = new Galleries($world->desk);
        $album = $galleries->create(World::EDITOR, 'Camp', null, Visibility::Public);
        $media = $world->media->image();
        $galleries->add($album->id(), World::EDITOR, $media->id);

        $images = new GalleryExtension($this->media())->images(new GalleryPages($world->desk)->album($album->id(), null));

        self::assertStringStartsWith(\sprintf('/media/%s/1/thumbnail.webp?', $media->id), $images[0]['src']);
    }

    public function testAContributionWithoutAText(): void
    {
        $world = new World();
        $galleries = new Galleries($world->desk);
        $album = $galleries->acceptContributions($galleries->create(World::EDITOR, 'Camp', null, Visibility::Members)->id(), World::EDITOR, ContributionPolicy::Members);
        new Contributions($world->desk)->submit($album->id(), 'ana', $world->media->image(null)->id);

        $images = new GalleryExtension($this->media())->images(new GalleryPages($world->desk)->pending($album->id(), World::EDITOR));

        self::assertSame('', $images[0]['alt']);
    }

    public function testAnEmptyPage(): void
    {
        $world = new World();
        $album = new Galleries($world->desk)->create(World::EDITOR, 'Camp');

        self::assertSame([], new GalleryExtension($this->media())->images(new AlbumPage($album, [], 0, 50, 0)));
    }

    private function media(): MediaExtension
    {
        $routes = new RouteCollection();
        $routes->add('phil_media_original', new Route('/media/{id}/{version}/original'));
        $routes->add('phil_media_format', new Route('/media/{id}/{version}/{format}.{type}'));
        $routes->add('phil_media_format_width', new Route('/media/{id}/{version}/{format}@{width}.{type}'));

        return new MediaExtension(new UrlGenerator($routes, new RequestContext()), new UrlSigner(str_repeat('s', 32)), new MockClock());
    }
}
