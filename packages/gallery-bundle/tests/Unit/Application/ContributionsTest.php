<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\GalleryBundle\Application\Contributions;
use Phil\GalleryBundle\Application\Exception\AlbumNotFound;
use Phil\GalleryBundle\Application\Exception\ContributionRefused;
use Phil\GalleryBundle\Application\Galleries;
use Phil\GalleryBundle\Application\GalleryDesk;
use Phil\GalleryBundle\Domain\ContributionPolicy;
use Phil\GalleryBundle\Domain\Exception\InvalidGallery;
use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\PhotoStatus;
use Phil\GalleryBundle\Domain\Visibility;
use Phil\GalleryBundle\Tests\Fixture\Participants;
use Phil\GalleryBundle\Tests\Fixture\SavesCounted;
use Phil\GalleryBundle\Tests\Fixture\Screen;
use Phil\GalleryBundle\Tests\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Contributions::class)]
#[CoversClass(GalleryDesk::class)]
#[CoversClass(ContributionRefused::class)]
final class ContributionsTest extends TestCase
{
    private World $world;

    private Galleries $galleries;

    protected function setUp(): void
    {
        $this->world = new World(new SavesCounted());
        $this->galleries = new Galleries($this->world->desk);
    }

    public function testAMemberContributesToAnOpenAlbum(): void
    {
        $album = $this->album(ContributionPolicy::Members);
        $media = $this->world->media->image(null);
        $photo = new Contributions($this->world->desk)->submit($album->id(), 'ana', $media->id, ' Day one ', ' A tent ', new DateTimeImmutable('2026-07-01 08:00:00-04:00'));

        self::assertSame(PhotoStatus::Pending, $photo->status());
        self::assertSame('ana', $photo->contributor());
        self::assertSame('Day one', $photo->caption());
        self::assertSame('A tent', $photo->alt());
        self::assertSame('2026-07-01T12:00:00+00:00', $photo->takenAt()?->format(\DATE_ATOM));
        self::assertSame($photo, $this->world->repository->photo($photo->id()));
        self::assertSame($media->id, $photo->media()->value);
    }

    public function testAContributionMayLackAText(): void
    {
        $photo = new Contributions($this->world->desk)->submit($this->album(ContributionPolicy::Members)->id(), 'ana', $this->world->media->image(null)->id);

        self::assertNull($photo->alt());
        self::assertNull($photo->caption());
        self::assertNull($photo->takenAt());
    }

    public function testAClosedAlbumTakesNothing(): void
    {
        $album = $this->album(ContributionPolicy::Closed);

        $this->expectException(ContributionRefused::class);
        $this->expectExceptionMessageIsOrContains("This album does not take this member's photos.");

        new Contributions($this->world->desk)->submit($album->id(), 'ana', $this->world->media->image()->id);
    }

    public function testAnAlbumUnseenIsNotFound(): void
    {
        $album = $this->album(ContributionPolicy::Members, Visibility::Private);

        $this->expectException(AlbumNotFound::class);

        new Contributions($this->world->desk)->submit($album->id(), 'ana', $this->world->media->image()->id);
    }

    public function testAContributorIsAMember(): void
    {
        $album = $this->album(ContributionPolicy::Members);

        $this->expectException(InvalidGallery::class);

        new Contributions($this->world->desk)->submit($album->id(), 'ana@example.com', $this->world->media->image()->id);
    }

    public function testTheParticipantsOfTheEvent(): void
    {
        $album = $this->album(ContributionPolicy::Participants);
        $contributions = new Contributions($this->world->desk, new Participants(['event-1' => ['ana']]));

        self::assertTrue($contributions->takesFrom($album, 'ana'));
        self::assertFalse($contributions->takesFrom($album, 'bob'));
        self::assertSame('ana', $contributions->submit($album->id(), 'ana', $this->world->media->image()->id)->contributor());

        $this->expectException(ContributionRefused::class);

        $contributions->submit($album->id(), 'bob', $this->world->media->image()->id);
    }

    public function testNoParticipantsWithoutACalendar(): void
    {
        self::assertFalse(new Contributions($this->world->desk)->takesFrom($this->album(ContributionPolicy::Participants), 'ana'));
    }

    public function testTheMembersOfAnAlbum(): void
    {
        $contributions = new Contributions($this->world->desk);

        self::assertTrue($contributions->takesFrom($this->album(ContributionPolicy::Members), 'ana'));
        self::assertFalse($contributions->takesFrom($this->album(ContributionPolicy::Closed), 'ana'));
    }

    public function testAMemberHasSoManyWaiting(): void
    {
        $album = $this->album(ContributionPolicy::Members);
        $other = $this->album(ContributionPolicy::Members);
        $contributions = new Contributions($this->world->desk, maxPending: 2);
        $first = $contributions->submit($album->id(), 'ana', $this->world->media->image()->id);
        $contributions->submit($album->id(), 'ana', $this->world->media->image()->id);
        $contributions->submit($album->id(), 'bob', $this->world->media->image()->id);
        $contributions->submit($other->id(), 'ana', $this->world->media->image()->id);

        try {
            $contributions->submit($album->id(), 'ana', $this->world->media->image()->id);
            self::fail('A third contribution waits too many.');
        } catch (ContributionRefused $contributionRefused) {
            self::assertSame('A member has at most 2 photos waiting for approval in one album.', $contributionRefused->getMessage());
        }

        $this->galleries->approve($first->id(), World::EDITOR);

        self::assertSame(PhotoStatus::Pending, $contributions->submit($album->id(), 'ana', $this->world->media->image()->id)->status());
    }

    public function testTwentyWaitingByDefault(): void
    {
        $album = $this->album(ContributionPolicy::Members);
        $contributions = new Contributions($this->world->desk);

        for ($i = 0; $i < 20; ++$i) {
            $contributions->submit($album->id(), 'ana', $this->world->media->image()->id);
        }

        $this->expectException(ContributionRefused::class);
        $this->expectExceptionMessageIsOrContains('A member has at most 20 photos waiting');

        $contributions->submit($album->id(), 'ana', $this->world->media->image()->id);
    }

    public function testTheScreenAdmitsTheContribution(): void
    {
        $screen = new Screen(true);
        $photo = new Contributions($this->world->desk, null, $screen)->submit($this->album(ContributionPolicy::Members)->id(), 'ana', $this->world->media->image()->id, 'Day one');

        self::assertSame([[$photo, 'ana']], $screen->screened);
        self::assertSame('Day one', $screen->captions[0]);
        self::assertSame($photo, $this->world->repository->photo($photo->id()));
    }

    public function testTheScreenRefusesTheContribution(): void
    {
        $album = $this->album(ContributionPolicy::Members);

        try {
            new Contributions($this->world->desk, null, new Screen(false))->submit($album->id(), 'ana', $this->world->media->image()->id);
            self::fail('A refused contribution is not kept.');
        } catch (ContributionRefused $contributionRefused) {
            self::assertSame('The moderation refused this photo.', $contributionRefused->getMessage());
        }

        self::assertSame(0, $this->world->repository->countPhotos($album->id(), null));
    }

    private function album(ContributionPolicy $contributions, Visibility $visibility = Visibility::Members): Album
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp', null, $visibility, 'event-1');

        return $this->galleries->acceptContributions($album->id(), World::EDITOR, $contributions);
    }
}
