<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit\Application;

use Phil\GalleryBundle\Application\Contributions;
use Phil\GalleryBundle\Application\Exception\AlbumNotFound;
use Phil\GalleryBundle\Application\Galleries;
use Phil\GalleryBundle\Application\GalleryMaintenance;
use Phil\GalleryBundle\Application\GalleryPages;
use Phil\GalleryBundle\Domain\ContributionPolicy;
use Phil\GalleryBundle\Domain\Exception\InvalidGallery;
use Phil\GalleryBundle\Domain\PhotoStatus;
use Phil\GalleryBundle\Domain\Visibility;
use Phil\GalleryBundle\Infrastructure\Policy\ConfiguredGalleryPolicy;
use Phil\GalleryBundle\Tests\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GalleryMaintenance::class)]
final class GalleryMaintenanceTest extends TestCase
{
    public function testAnErasedMemberLeavesTheirPhotosUnnamedAndTheirAlbumsToTheStandIn(): void
    {
        $world = new World(policy: new ConfiguredGalleryPolicy([World::EDITOR], true));
        $galleries = new Galleries($world->desk);
        $contributions = new Contributions($world->desk);
        $album = $galleries->create(World::EDITOR, 'Camp', null, Visibility::Members);
        $galleries->acceptContributions($album->id(), World::EDITOR, ContributionPolicy::Members);
        $waiting = $contributions->submit($album->id(), 'ana', $world->media->image()->id);
        $shown = $contributions->submit($album->id(), 'ana', $world->media->image()->id);
        $hidden = $contributions->submit($album->id(), 'ana', $world->media->image()->id);
        $other = $contributions->submit($album->id(), 'bob', $world->media->image()->id);
        $galleries->approve($shown->id(), World::EDITOR);
        $galleries->approve($hidden->id(), World::EDITOR);
        $galleries->hide($hidden->id(), World::EDITOR);

        $owned = $galleries->create('ana', 'Mine');
        $world->clock->sleep(60);

        new GalleryMaintenance($world->desk, 'stand-in')->forgetMember('ana');

        self::assertNull($world->repository->photo($waiting->id()));
        self::assertNull($world->repository->photo($shown->id())?->contributor());
        self::assertSame(PhotoStatus::Published, $world->repository->photo($shown->id())?->status());
        self::assertNull($world->repository->photo($hidden->id())?->contributor());
        self::assertSame('bob', $world->repository->photo($other->id())?->contributor());
        $handed = $world->repository->album($owned->id());
        self::assertNotNull($handed);
        self::assertSame('stand-in', $handed->owner());
        self::assertEquals($world->clock->now(), $handed->updatedAt());
        self::assertSame(World::EDITOR, $world->repository->album($album->id())?->owner());
    }

    public function testAnErasureClosesTheShareLinksOfTheMember(): void
    {
        $world = new World(policy: new ConfiguredGalleryPolicy([World::EDITOR], true));
        $galleries = new Galleries($world->desk);
        $pages = new GalleryPages($world->desk);
        $album = $galleries->create('ana', 'Mine', null, Visibility::Private)->id();
        $secret = $galleries->share($album, 'ana');
        $other = $galleries->create('bob', 'His', null, Visibility::Private)->id();
        $otherSecret = $galleries->share($other, 'bob');

        self::assertSame('Mine', $pages->album($album, null, $secret)->album->title());

        new GalleryMaintenance($world->desk)->forgetMember('ana');

        self::assertSame('His', $pages->album($other, null, $otherSecret)->album->title());

        $this->expectException(AlbumNotFound::class);

        $pages->album($album, null, $secret);
    }

    public function testTheDefaultStandIn(): void
    {
        $world = new World(policy: new ConfiguredGalleryPolicy([], true));
        $owned = new Galleries($world->desk)->create('ana', 'Mine');

        new GalleryMaintenance($world->desk)->forgetMember('ana');

        self::assertSame(GalleryMaintenance::STAND_IN, $world->repository->album($owned->id())?->owner());
    }

    public function testTheStandInIsAMember(): void
    {
        $this->expectException(InvalidGallery::class);

        new GalleryMaintenance(new World()->desk, 'stand in');
    }

    public function testTheMemberIsChecked(): void
    {
        $this->expectException(InvalidGallery::class);

        new GalleryMaintenance(new World()->desk)->forgetMember('ana@example.com');
    }
}
