<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\GalleryBundle\Domain\ContributionPolicy;
use Phil\GalleryBundle\Domain\Exception\InvalidGallery;
use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\ValueObject\SmartRule;
use Phil\GalleryBundle\Domain\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Album::class)]
final class AlbumTest extends TestCase
{
    private const string ID = '0192f3c4-1d2e-7a3b-8c4d-5e6f7a8b9c0d';

    private const string PHOTO = '0192f3c4-1d2e-7a3b-8c4d-000000000001';

    public function testANewAlbum(): void
    {
        $at = new DateTimeImmutable('2026-12-10 12:00:00 UTC');
        $album = new Album(self::ID, ' Summer camp ', ' Seven days ', 'ana', Visibility::Members, $at);

        self::assertSame(self::ID, $album->id());
        self::assertSame('Summer camp', $album->title());
        self::assertSame('Seven days', $album->description());
        self::assertSame('ana', $album->owner());
        self::assertSame(Visibility::Members, $album->visibility());
        self::assertNull($album->eventId());
        self::assertSame(ContributionPolicy::Closed, $album->contributions());
        self::assertNull($album->rule());
        self::assertFalse($album->isSmart());
        self::assertNull($album->coverPhotoId());
        self::assertFalse($album->isShared());
        self::assertSame($at, $album->createdAt());
        self::assertSame($at, $album->updatedAt());
    }

    public function testItsValuesAreChecked(): void
    {
        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('A member is a stable identifier');

        new Album(self::ID, 'Camp', null, 'ana@example.com', Visibility::Public, new DateTimeImmutable());
    }

    public function testItsIdentifierIsChecked(): void
    {
        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('The album identifier is a lower-case UUID');

        new Album('42', 'Camp', null, 'ana', Visibility::Public, new DateTimeImmutable());
    }

    public function testRevisedAndRestricted(): void
    {
        $album = $this->album();
        $album->revise('Winter camp', null, $at = new DateTimeImmutable('2026-12-11 UTC'));

        self::assertSame('Winter camp', $album->title());
        self::assertNull($album->description());
        self::assertSame($at, $album->updatedAt());

        $album->restrict(Visibility::Private, $later = new DateTimeImmutable('2026-12-12 UTC'));

        self::assertSame(Visibility::Private, $album->visibility());
        self::assertSame($later, $album->updatedAt());
    }

    public function testTheParticipantsOfItsEventContribute(): void
    {
        $album = $this->album();
        $album->showEvent('event-1', new DateTimeImmutable('2026-12-11 UTC'));
        $album->acceptContributions(ContributionPolicy::Participants, $at = new DateTimeImmutable('2026-12-12 UTC'));

        self::assertSame('event-1', $album->eventId());
        self::assertSame(ContributionPolicy::Participants, $album->contributions());
        self::assertSame($at, $album->updatedAt());

        $album->showEvent('event-2', new DateTimeImmutable('2026-12-13 UTC'));

        self::assertSame(ContributionPolicy::Participants, $album->contributions());

        $album->showEvent(null, $later = new DateTimeImmutable('2026-12-14 UTC'));

        self::assertNull($album->eventId());
        self::assertSame(ContributionPolicy::Closed, $album->contributions());
        self::assertSame($later, $album->updatedAt());
    }

    public function testLeavingItsEventKeepsTheMembersContributing(): void
    {
        $album = $this->album();
        $album->showEvent('event-1', new DateTimeImmutable());
        $album->acceptContributions(ContributionPolicy::Members, new DateTimeImmutable());
        $album->showEvent(null, new DateTimeImmutable());

        self::assertSame(ContributionPolicy::Members, $album->contributions());
    }

    public function testAnEventIsChecked(): void
    {
        $this->expectException(InvalidGallery::class);

        $this->album()->showEvent('', new DateTimeImmutable());
    }

    public function testNoParticipantsWithoutAnEvent(): void
    {
        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('Only an album linked to an event takes the contributions of its participants.');

        $this->album()->acceptContributions(ContributionPolicy::Participants, new DateTimeImmutable());
    }

    public function testASmartAlbumTakesNoContributions(): void
    {
        $album = $this->album();
        $album->acceptContributions(ContributionPolicy::Members, new DateTimeImmutable());
        $album->gather(SmartRule::of(['lake']), $at = new DateTimeImmutable('2026-12-11 UTC'));

        self::assertTrue($album->isSmart());
        self::assertSame(['lake'], $album->rule()?->tags);
        self::assertSame(ContributionPolicy::Closed, $album->contributions());
        self::assertSame($at, $album->updatedAt());

        $album->acceptContributions(ContributionPolicy::Closed, new DateTimeImmutable());

        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('A smart album takes no contributions');

        $album->acceptContributions(ContributionPolicy::Members, new DateTimeImmutable());
    }

    public function testASmartAlbumBecomesPlainAgain(): void
    {
        $album = $this->album();
        $album->acceptContributions(ContributionPolicy::Members, new DateTimeImmutable());
        $album->gather(null, $at = new DateTimeImmutable('2026-12-11 UTC'));

        self::assertFalse($album->isSmart());
        self::assertNull($album->rule());
        self::assertSame(ContributionPolicy::Members, $album->contributions());
        self::assertSame($at, $album->updatedAt());
    }

    public function testItsCover(): void
    {
        $album = $this->album();
        $album->cover(self::PHOTO, $at = new DateTimeImmutable('2026-12-11 UTC'));

        self::assertSame(self::PHOTO, $album->coverPhotoId());
        self::assertSame($at, $album->updatedAt());

        $album->cover(null, new DateTimeImmutable());

        self::assertNull($album->coverPhotoId());

        $this->expectException(InvalidGallery::class);

        $album->cover('cover', new DateTimeImmutable());
    }

    public function testSharedByASecret(): void
    {
        $album = $this->album();

        self::assertFalse($album->isSharedWith('secret'));

        $album->share('secret', $at = new DateTimeImmutable('2026-12-11 UTC'));

        self::assertTrue($album->isShared());
        self::assertTrue($album->isSharedWith('secret'));
        self::assertFalse($album->isSharedWith('Secret'));
        self::assertSame($at, $album->updatedAt());

        $album->share('another', new DateTimeImmutable());

        self::assertFalse($album->isSharedWith('secret'));
        self::assertTrue($album->isSharedWith('another'));

        $album->unshare($later = new DateTimeImmutable('2026-12-12 UTC'));

        self::assertFalse($album->isShared());
        self::assertFalse($album->isSharedWith('another'));
        self::assertSame($later, $album->updatedAt());
    }

    public function testHandedToAnotherOwner(): void
    {
        $album = $this->album();
        $album->share('secret', new DateTimeImmutable('2026-12-10 UTC'));
        $album->handTo('former-member', $at = new DateTimeImmutable('2026-12-11 UTC'));

        self::assertSame('former-member', $album->owner());
        self::assertSame($at, $album->updatedAt());
        self::assertFalse($album->isShared());
        self::assertFalse($album->isSharedWith('secret'));

        $this->expectException(InvalidGallery::class);

        $album->handTo('', new DateTimeImmutable());
    }

    private function album(): Album
    {
        return new Album(self::ID, 'Camp', null, 'ana', Visibility::Public, new DateTimeImmutable('2026-12-10 UTC'));
    }
}
