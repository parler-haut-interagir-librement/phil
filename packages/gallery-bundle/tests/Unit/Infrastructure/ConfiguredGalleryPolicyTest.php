<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\Visibility;
use Phil\GalleryBundle\Infrastructure\Policy\ConfiguredGalleryPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfiguredGalleryPolicy::class)]
final class ConfiguredGalleryPolicyTest extends TestCase
{
    public function testTheEditorsCreate(): void
    {
        $policy = new ConfiguredGalleryPolicy(['editor']);

        self::assertTrue($policy->canCreate('editor'));
        self::assertFalse($policy->canCreate('ana'));
        self::assertTrue(new ConfiguredGalleryPolicy([], true)->canCreate('ana'));
        self::assertFalse(new ConfiguredGalleryPolicy()->canCreate('ana'));
    }

    public function testTheOwnerAndTheEditorsEdit(): void
    {
        $policy = new ConfiguredGalleryPolicy(['editor']);
        $album = $this->album(Visibility::Public);

        self::assertTrue($policy->canEdit($album, 'owner'));
        self::assertTrue($policy->canEdit($album, 'editor'));
        self::assertFalse($policy->canEdit($album, 'ana'));
    }

    public function testWhoSeesEachAlbum(): void
    {
        $policy = new ConfiguredGalleryPolicy(['editor']);

        self::assertTrue($policy->canView($this->album(Visibility::Public), null));
        self::assertTrue($policy->canView($this->album(Visibility::Members), 'ana'));
        self::assertFalse($policy->canView($this->album(Visibility::Members), null));
        self::assertTrue($policy->canView($this->album(Visibility::Private), 'owner'));
        self::assertTrue($policy->canView($this->album(Visibility::Private), 'editor'));
        self::assertFalse($policy->canView($this->album(Visibility::Private), 'ana'));
        self::assertFalse($policy->canView($this->album(Visibility::Private), null));
    }

    public function testTheAlbumsListed(): void
    {
        $policy = new ConfiguredGalleryPolicy(['editor']);

        self::assertSame([Visibility::Public], $policy->visibleTo(null));
        self::assertSame([Visibility::Public, Visibility::Members], $policy->visibleTo('ana'));
        self::assertSame([Visibility::Public, Visibility::Members], $policy->visibleTo('editor'));
    }

    private function album(Visibility $visibility): Album
    {
        return new Album('0192f3c4-1d2e-7a3b-8c4d-5e6f7a8b9c0d', 'Camp', null, 'owner', $visibility, new DateTimeImmutable());
    }
}
