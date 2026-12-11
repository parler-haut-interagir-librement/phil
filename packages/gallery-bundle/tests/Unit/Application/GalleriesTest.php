<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\GalleryBundle\Application\Exception\AccessDenied;
use Phil\GalleryBundle\Application\Exception\AlbumNotFound;
use Phil\GalleryBundle\Application\Exception\PhotoNotFound;
use Phil\GalleryBundle\Application\Galleries;
use Phil\GalleryBundle\Application\GalleryDesk;
use Phil\GalleryBundle\Domain\ContributionPolicy;
use Phil\GalleryBundle\Domain\Exception\InvalidGallery;
use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\Model\Photo;
use Phil\GalleryBundle\Domain\PhotoStatus;
use Phil\GalleryBundle\Domain\ValueObject\SmartRule;
use Phil\GalleryBundle\Domain\Visibility;
use Phil\GalleryBundle\Infrastructure\Policy\ConfiguredGalleryPolicy;
use Phil\GalleryBundle\Tests\Fixture\SavesCounted;
use Phil\GalleryBundle\Tests\Fixture\Terms;
use Phil\GalleryBundle\Tests\Fixture\World;
use Phil\MediaBundle\Domain\ValueObject\MediaId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Galleries::class)]
#[CoversClass(GalleryDesk::class)]
#[CoversClass(AccessDenied::class)]
#[CoversClass(AlbumNotFound::class)]
#[CoversClass(PhotoNotFound::class)]
final class GalleriesTest extends TestCase
{
    private World $world;

    private Galleries $galleries;

    protected function setUp(): void
    {
        $this->world = new World();
        $this->galleries = new Galleries($this->world->desk, new Terms());
    }

    public function testAnEditorCreatesAPrivateAlbum(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Summer camp', 'Seven days');

        self::assertEquals($album, $this->world->repository->album($album->id()));
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $album->id());
        self::assertSame('Summer camp', $album->title());
        self::assertSame('Seven days', $album->description());
        self::assertSame(World::EDITOR, $album->owner());
        self::assertSame(Visibility::Private, $album->visibility());
        self::assertNull($album->eventId());
        self::assertEquals($this->world->clock->now(), $album->createdAt());
    }

    public function testAnAlbumOfAnEvent(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Opening', null, Visibility::Public, 'event-1');

        self::assertSame('event-1', $album->eventId());
        self::assertSame(Visibility::Public, $album->visibility());
    }

    public function testAMemberWhoDoesNotCreate(): void
    {
        $this->expectException(AccessDenied::class);
        $this->expectExceptionMessageIsOrContains('This member does not create albums.');

        $this->galleries->create('ana', 'Camp');
    }

    public function testACreatorIsAMember(): void
    {
        $this->expectException(InvalidGallery::class);

        $this->galleries->create('editor@example.com', 'Camp');
    }

    public function testTheOwnerEditsTheirAlbum(): void
    {
        $world = new World(policy: new ConfiguredGalleryPolicy([], true));
        $galleries = new Galleries($world->desk);
        $album = $galleries->create('ana', 'Camp');
        $world->clock->sleep(60);

        $galleries->revise($album->id(), 'ana', 'Winter camp', 'Snow');

        $album = $world->repository->album($album->id());
        self::assertNotNull($album);
        self::assertSame('Winter camp', $album->title());
        self::assertSame('Snow', $album->description());
        self::assertEquals($world->clock->now(), $album->updatedAt());
    }

    public function testAnotherMemberDoesNotEdit(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp', null, Visibility::Public);

        $this->expectException(AccessDenied::class);
        $this->expectExceptionMessageIsOrContains('Only the editors of an album change it.');

        $this->galleries->restrict($album->id(), 'ana', Visibility::Private);
    }

    public function testAnAlbumUnseenIsNotFound(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp');

        $this->expectException(AlbumNotFound::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('No album "%s".', $album->id()));

        $this->galleries->restrict($album->id(), 'ana', Visibility::Public);
    }

    public function testAnAlbumThatIsNot(): void
    {
        $this->expectException(AlbumNotFound::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('No album "%s".', str_repeat('x', 64)));

        $this->galleries->restrict(str_repeat('x', 70), World::EDITOR, Visibility::Public);
    }

    public function testRestrictedLinkedAndOpened(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp');

        self::assertSame(Visibility::Members, $this->galleries->restrict($album->id(), World::EDITOR, Visibility::Members)->visibility());
        self::assertSame('event-2', $this->galleries->showEvent($album->id(), World::EDITOR, 'event-2')->eventId());
        self::assertSame(ContributionPolicy::Participants, $this->galleries->acceptContributions($album->id(), World::EDITOR, ContributionPolicy::Participants)->contributions());
        self::assertSame(ContributionPolicy::Participants, $this->stored($album)->contributions());
    }

    public function testAnEmptyAlbumBecomesSmart(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Sunsets');
        $rule = SmartRule::of(['sunset']);

        self::assertSame(['sunset'], $this->galleries->gather($album->id(), World::EDITOR, $rule)->rule()?->tags);
        self::assertTrue($this->stored($album)->isSmart());
        self::assertFalse($this->galleries->gather($album->id(), World::EDITOR, null)->isSmart());
    }

    public function testAnAlbumWithPhotosStaysPlain(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp');
        $this->galleries->add($album->id(), World::EDITOR, $this->world->media->image()->id);

        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('Only an empty album becomes smart');

        $this->galleries->gather($album->id(), World::EDITOR, SmartRule::of(['sunset']));
    }

    public function testAnAlbumWithPhotosLeavesNoRuleBehind(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp');
        $this->galleries->add($album->id(), World::EDITOR, $this->world->media->image()->id);

        self::assertFalse($this->galleries->gather($album->id(), World::EDITOR, null)->isSmart());
    }

    public function testTermsNeedATaxonomy(): void
    {
        $galleries = new Galleries($this->world->desk);
        $album = $galleries->create(World::EDITOR, 'Summer');

        self::assertTrue($galleries->gather($album->id(), World::EDITOR, SmartRule::of(takenFrom: new DateTimeImmutable('2026-07-01 UTC')))->isSmart());

        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('A smart album names tags or categories only with a taxonomy: install phil/taxonomy-bundle.');

        $galleries->gather($album->id(), World::EDITOR, SmartRule::of(['sunset']));
    }

    public function testAPhotoIsShownAtTheEnd(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp');
        $first = $this->galleries->add($album->id(), World::EDITOR, $this->world->media->image()->id);
        $media = $this->world->media->image(null);
        $photo = $this->galleries->add($album->id(), World::EDITOR, $media->id, ' The lake ', ' A canoe ', new DateTimeImmutable('2026-07-01 08:00:00-04:00'));

        self::assertSame(0, $first->position());
        self::assertSame(1, $photo->position());
        self::assertSame($album->id(), $photo->albumId());
        self::assertTrue($photo->media()->equals(MediaId::fromString($media->id)));
        self::assertSame('The lake', $photo->caption());
        self::assertSame('A canoe', $photo->alt());
        self::assertSame('2026-07-01T12:00:00+00:00', $photo->takenAt()?->format(\DATE_ATOM));
        self::assertNull($photo->contributor());
        self::assertTrue($photo->isPublished());
        self::assertEquals($photo, $this->world->repository->photo($photo->id()));
        self::assertEquals($this->world->clock->now(), $photo->addedAt());
    }

    public function testAPhotoWithoutATextIsNotShown(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp');

        try {
            $this->galleries->add($album->id(), World::EDITOR, $this->world->media->image(null)->id);
            self::fail('A photo without a text is refused.');
        } catch (InvalidGallery $invalidGallery) {
            self::assertStringStartsWith('A photo is shown with an alternative text', $invalidGallery->getMessage());
        }

        self::assertSame(0, $this->world->repository->countPhotos($album->id(), null));
    }

    public function testOnlyAnImageOfTheLibrary(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp');
        $document = $this->world->media->document();

        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The medium "%s" is not an image of the media library.', $document->id));

        $this->galleries->add($album->id(), World::EDITOR, $document->id);
    }

    public function testAMediumThatIsNot(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp');

        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('is not an image of the media library.');

        $this->galleries->add($album->id(), World::EDITOR, '0192f3c4-1d2e-7a3b-8c4d-ffffffffffff');
    }

    public function testAMediumIsNamedByAUuid(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp');

        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('The medium identifier is a lower-case UUID');

        $this->galleries->add($album->id(), World::EDITOR, 'medium');
    }

    public function testASmartAlbumHoldsNoPhoto(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Sunsets');
        $this->galleries->gather($album->id(), World::EDITOR, SmartRule::of(['sunset']));

        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('A smart album holds no photo of its own: its rule gathers them.');

        $this->galleries->add($album->id(), World::EDITOR, $this->world->media->image()->id);
    }

    public function testAFullAlbum(): void
    {
        $world = new World(maxPhotos: 2);
        $galleries = new Galleries($world->desk);
        $album = $galleries->create(World::EDITOR, 'Camp');
        $galleries->add($album->id(), World::EDITOR, $world->media->image()->id);
        $galleries->add($album->id(), World::EDITOR, $world->media->image()->id);

        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('An album holds at most 2 photos.');

        $galleries->add($album->id(), World::EDITOR, $world->media->image()->id);
    }

    public function testTheMostPhotosOfAnAlbum(): void
    {
        self::assertSame(2_000, new GalleryDesk($this->world->repository, $this->world->desk->policy, $this->world->media, $this->world->clock)->maxPhotos);
        self::assertSame(GalleryDesk::MAX_PHOTOS, new World(maxPhotos: GalleryDesk::MAX_PHOTOS)->desk->maxPhotos);

        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('An album holds at most 10000 photos.');

        new World(maxPhotos: GalleryDesk::MAX_PHOTOS + 1);
    }

    public function testAPhotoWhoseMediumIsGoneIsDescribedByItsOwnText(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp');
        $media = $this->world->media->image();
        $photo = $this->galleries->add($album->id(), World::EDITOR, $media->id, null, 'A canoe');
        $this->world->media->forget($media);

        self::assertSame('A lake', $this->galleries->describe($photo->id(), World::EDITOR, null, 'A lake', null)->alt());
    }

    public function testAnAlbumMadePlainWithoutATaxonomy(): void
    {
        $galleries = new Galleries($this->world->desk);
        $album = $galleries->create(World::EDITOR, 'Camp');
        $galleries->gather($album->id(), World::EDITOR, SmartRule::of(takenFrom: new DateTimeImmutable('2026-06-01 UTC')));

        self::assertFalse($galleries->gather($album->id(), World::EDITOR, null)->isSmart());
        self::assertFalse($this->stored($album)->isSmart());
    }

    public function testAPhotoDescribed(): void
    {
        $photo = $this->photo();
        $described = $this->galleries->describe($photo->id(), World::EDITOR, 'Day one', null, new DateTimeImmutable('2026-07-02 UTC'));

        self::assertEquals($described, $this->world->repository->photo($photo->id()));
        self::assertSame('Day one', $described->caption());
        self::assertNull($described->alt());
        self::assertSame('2026-07-02', $described->takenAt()?->format('Y-m-d'));
    }

    public function testAShownPhotoWhoseMediumHasNoText(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp');
        $photo = $this->galleries->add($album->id(), World::EDITOR, $this->world->media->image(null)->id, null, 'A canoe');

        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('A shown photo keeps an alternative text');

        $this->galleries->describe($photo->id(), World::EDITOR, null, null, null);
    }

    public function testAPhotoThatIsNot(): void
    {
        $this->expectException(PhotoNotFound::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('No photo "%s".', str_repeat('p', 64)));

        $this->galleries->describe(str_repeat('p', 80), World::EDITOR, null, null, null);
    }

    public function testAPhotoOfAnAlbumUnseenIsNotFound(): void
    {
        $photo = $this->photo();

        $this->expectException(PhotoNotFound::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('No photo "%s".', $photo->id()));

        $this->galleries->approve($photo->id(), 'ana');
    }

    public function testAPhotoOfAnAlbumSeenButNotEdited(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp', null, Visibility::Public);
        $photo = $this->galleries->add($album->id(), World::EDITOR, $this->world->media->image()->id);

        $this->expectException(AccessDenied::class);

        $this->galleries->hide($photo->id(), 'ana');
    }

    public function testPhotosMoved(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp');
        [$a, $b, $c, $d] = array_map(fn (): Photo => $this->galleries->add($album->id(), World::EDITOR, $this->world->media->image()->id), range(1, 4));

        $this->galleries->move($d->id(), World::EDITOR, 1);

        self::assertSame([$a->id(), $d->id(), $b->id(), $c->id()], $this->order($album));
        self::assertSame([0, 1, 2, 3], array_map(static fn (Photo $photo): int => $photo->position(), $this->world->repository->photos($album->id(), null, 10, 0)));

        $this->galleries->move($a->id(), World::EDITOR, 99);

        self::assertSame([$d->id(), $b->id(), $c->id(), $a->id()], $this->order($album));

        $this->galleries->move($c->id(), World::EDITOR, 0);

        self::assertSame([$c->id(), $d->id(), $b->id(), $a->id()], $this->order($album));
    }

    public function testAMoveSavesOnlyThePhotosThatMoved(): void
    {
        $repository = new SavesCounted();
        $world = new World($repository);
        $galleries = new Galleries($world->desk);
        $album = $galleries->create(World::EDITOR, 'Camp');
        [, $b, $c] = array_map(static fn (): Photo => $galleries->add($album->id(), World::EDITOR, $world->media->image()->id), range(1, 4));
        $repository->saved = [];

        $galleries->move($c->id(), World::EDITOR, 1);

        self::assertSame([$c, $b], $repository->saved);
    }

    public function testAPlaceIsZeroOrMore(): void
    {
        $photo = $this->photo();

        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains("A photo's place in its album is 0 or more.");

        $this->galleries->move($photo->id(), World::EDITOR, -1);
    }

    public function testAContributionApprovedThenHidden(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp');
        $photo = $this->contribution($album);

        self::assertSame(PhotoStatus::Published, $this->galleries->approve($photo->id(), World::EDITOR)->status());

        $this->galleries->cover($album->id(), World::EDITOR, $photo->id());

        self::assertSame(PhotoStatus::Hidden, $this->galleries->hide($photo->id(), World::EDITOR)->status());
        self::assertNull($this->stored($album)->coverPhotoId());
        self::assertSame(PhotoStatus::Hidden, $this->world->repository->photo($photo->id())?->status());
    }

    public function testHidingAnotherPhotoKeepsTheCover(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp');
        $cover = $this->galleries->add($album->id(), World::EDITOR, $this->world->media->image()->id);
        $other = $this->galleries->add($album->id(), World::EDITOR, $this->world->media->image()->id);
        $this->galleries->cover($album->id(), World::EDITOR, $cover->id());

        $this->galleries->hide($other->id(), World::EDITOR);
        $this->galleries->removePhoto($other->id(), World::EDITOR);

        self::assertSame($cover->id(), $this->stored($album)->coverPhotoId());
    }

    public function testAContributionWithoutATextIsNotApproved(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp');
        $photo = new Photo('0192f3c4-1d2e-7a3b-8c4d-000000000001', $album->id(), MediaId::fromString($this->world->media->image(null)->id), 0, 'ana', new DateTimeImmutable());
        $this->world->repository->save($photo);

        $this->expectException(InvalidGallery::class);

        $this->galleries->approve($photo->id(), World::EDITOR);
    }

    public function testAPhotoRemoved(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp');
        $photo = $this->galleries->add($album->id(), World::EDITOR, $this->world->media->image()->id);
        $this->galleries->cover($album->id(), World::EDITOR, $photo->id());

        $this->galleries->removePhoto($photo->id(), World::EDITOR);

        self::assertNull($this->world->repository->photo($photo->id()));
        self::assertNull($this->stored($album)->coverPhotoId());
    }

    public function testTheCoverIsAShownPhotoOfTheAlbum(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp');
        $photo = $this->galleries->add($album->id(), World::EDITOR, $this->world->media->image()->id);
        $this->world->clock->sleep(60);

        self::assertSame($photo->id(), $this->galleries->cover($album->id(), World::EDITOR, $photo->id())->coverPhotoId());
        self::assertSame($photo->id(), $this->stored($album)->coverPhotoId());
        self::assertEquals($this->world->clock->now(), $this->stored($album)->updatedAt());
        self::assertNull($this->galleries->cover($album->id(), World::EDITOR, null)->coverPhotoId());
    }

    public function testACoverRefused(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp');
        $other = $this->galleries->create(World::EDITOR, 'Other');
        $elsewhere = $this->galleries->add($other->id(), World::EDITOR, $this->world->media->image()->id);
        $waiting = $this->contribution($album);

        foreach (['0192f3c4-1d2e-7a3b-8c4d-ffffffffffff', $elsewhere->id(), $waiting->id()] as $photoId) {
            try {
                $this->galleries->cover($album->id(), World::EDITOR, $photoId);
                self::fail('The cover is a shown photo of the album.');
            } catch (InvalidGallery $invalidGallery) {
                self::assertSame("An album's cover is one of its shown photos.", $invalidGallery->getMessage());
            }
        }
    }

    public function testSharedByASecretShownOnce(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp');
        $secret = $this->galleries->share($album->id(), World::EDITOR);

        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $secret);
        self::assertTrue($this->stored($album)->isSharedWith($secret));
        self::assertNotSame($secret, $this->galleries->share($album->id(), World::EDITOR));
        self::assertFalse($this->stored($album)->isSharedWith($secret));
        self::assertFalse($this->galleries->unshare($album->id(), World::EDITOR)->isShared());
    }

    public function testAnAlbumRemovedWithItsPhotos(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp');
        $photo = $this->galleries->add($album->id(), World::EDITOR, $this->world->media->image()->id);

        $this->galleries->remove($album->id(), World::EDITOR);

        self::assertNull($this->world->repository->album($album->id()));
        self::assertNull($this->world->repository->photo($photo->id()));
    }

    public function testAnAlbumRemovedByItsEditorsAlone(): void
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp', null, Visibility::Public);

        try {
            $this->galleries->remove($album->id(), 'ana');
            self::fail('Only an editor removes an album.');
        } catch (AccessDenied) {
            self::assertEquals($album, $this->world->repository->album($album->id()));
        }
    }

    private function photo(): Photo
    {
        $album = $this->galleries->create(World::EDITOR, 'Camp');

        return $this->galleries->add($album->id(), World::EDITOR, $this->world->media->image()->id);
    }

    private function contribution(Album $album): Photo
    {
        $photo = new Photo('0192f3c4-1d2e-7a3b-8c4d-00000000000c', $album->id(), MediaId::fromString($this->world->media->image()->id), 9, 'ana', new DateTimeImmutable());
        $this->world->repository->save($photo);

        return $photo;
    }

    private function stored(Album $album): Album
    {
        $stored = $this->world->repository->album($album->id());
        self::assertNotNull($stored);

        return $stored;
    }

    /**
     * @return list<string>
     */
    private function order(Album $album): array
    {
        return array_map(static fn (Photo $photo): string => $photo->id(), $this->world->repository->photos($album->id(), null, 10, 0));
    }
}
