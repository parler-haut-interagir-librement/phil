<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\GalleryBundle\Application\Galleries;
use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\Model\Photo;
use Phil\GalleryBundle\Domain\PhotoStatus;
use Phil\GalleryBundle\Infrastructure\Moderation\GalleryModerationTarget;
use Phil\GalleryBundle\Tests\Fixture\SavesCounted;
use Phil\GalleryBundle\Tests\Fixture\World;
use Phil\MediaBundle\Domain\ValueObject\MediaId;
use Phil\ModerationBundle\Domain\Status\DecisionAction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GalleryModerationTarget::class)]
final class GalleryModerationTargetTest extends TestCase
{
    private const string PHOTO = '0192f3c4-1d2e-7a3b-8c4d-000000000001';

    private SavesCounted $repository;

    private World $world;

    private Album $album;

    private GalleryModerationTarget $target;

    protected function setUp(): void
    {
        $this->repository = new SavesCounted();
        $this->world = new World($this->repository);
        $this->album = new Galleries($this->world->desk)->create(World::EDITOR, 'Camp');
        $this->target = new GalleryModerationTarget($this->world->desk);
    }

    public function testItsType(): void
    {
        self::assertSame('gallery.photo', $this->target->type());
    }

    public function testWhatTheQueueShows(): void
    {
        $this->contribution('A medium', 'Day one');

        $view = $this->target->describe(self::PHOTO);

        self::assertNotNull($view);
        self::assertSame('Camp', $view->title);
        self::assertSame('Day one', $view->excerpt);
        self::assertNull($view->url);
        self::assertSame('ana', $view->author?->value);
    }

    public function testAPhotoOfAnEditorHasNoAuthor(): void
    {
        $photo = $this->contribution('A medium', null);
        $photo->forgetContributor();

        self::assertNull($this->target->describe(self::PHOTO)?->author);
    }

    public function testAPhotoGoneOrWithoutAlbum(): void
    {
        self::assertNull($this->target->describe(self::PHOTO));

        $this->repository->save(new Photo(self::PHOTO, '0192f3c4-1d2e-7a3b-8c4d-ffffffffffff', MediaId::fromString($this->world->media->image()->id), 0, null, new DateTimeImmutable()));

        self::assertNull($this->target->describe(self::PHOTO));
    }

    /**
     * @return iterable<string, array{DecisionAction}>
     */
    public static function showing(): iterable
    {
        yield 'approved' => [DecisionAction::Approve];
        yield 'restored' => [DecisionAction::Restore];
    }

    #[DataProvider('showing')]
    public function testAContributionShown(DecisionAction $action): void
    {
        $photo = $this->contribution('A medium', null);
        $this->repository->saved = [];

        $this->target->apply(self::PHOTO, $action);

        self::assertSame(PhotoStatus::Published, $photo->status());
        self::assertSame([$photo], $this->repository->saved);
    }

    public function testAContributionWithoutATextKeepsWaiting(): void
    {
        $photo = $this->contribution(null, null);
        $this->repository->saved = [];

        $this->target->apply(self::PHOTO, DecisionAction::Approve);

        self::assertSame(PhotoStatus::Pending, $photo->status());
        self::assertSame([], $this->repository->saved);
    }

    public function testAPhotoHiddenLeavesTheCover(): void
    {
        $photo = $this->shownCover();

        $this->target->apply(self::PHOTO, DecisionAction::Hide);

        self::assertSame(PhotoStatus::Hidden, $photo->status());
        self::assertNull($this->album->coverPhotoId());
        self::assertEquals($this->world->clock->now(), $this->album->updatedAt());
        self::assertSame([$this->album, $photo], $this->repository->saved);
    }

    public function testAPhotoRemovedLeavesTheCover(): void
    {
        $photo = $this->shownCover();

        $this->target->apply(self::PHOTO, DecisionAction::Remove);

        self::assertNull($this->repository->photo(self::PHOTO));
        self::assertNull($this->album->coverPhotoId());
        self::assertSame([$this->album], $this->repository->saved);
        self::assertSame([$photo], $this->repository->removed);
    }

    public function testAnotherPhotoKeepsTheCover(): void
    {
        $this->shownCover();
        $other = new Photo('0192f3c4-1d2e-7a3b-8c4d-000000000002', $this->album->id(), MediaId::fromString($this->world->media->image()->id), 1, 'bob', new DateTimeImmutable());
        $this->repository->save($other);
        $this->repository->saved = [];

        $this->target->apply($other->id(), DecisionAction::Hide);

        self::assertSame(self::PHOTO, $this->album->coverPhotoId());
        self::assertSame([$other], $this->repository->saved);
    }

    public function testAPhotoWhoseAlbumIsGone(): void
    {
        $photo = new Photo(self::PHOTO, '0192f3c4-1d2e-7a3b-8c4d-ffffffffffff', MediaId::fromString($this->world->media->image()->id), 0, null, new DateTimeImmutable());
        $this->repository->save($photo);
        $this->repository->saved = [];

        $this->target->apply(self::PHOTO, DecisionAction::Hide);

        self::assertSame([$photo], $this->repository->saved);
    }

    /**
     * @return iterable<string, array{DecisionAction}>
     */
    public static function leaving(): iterable
    {
        yield 'dismissed' => [DecisionAction::Dismiss];
        yield 'warned' => [DecisionAction::Warn];
    }

    #[DataProvider('leaving')]
    public function testADecisionThatLeavesThePhoto(DecisionAction $action): void
    {
        $photo = $this->contribution('A medium', null);
        $this->repository->saved = [];

        $this->target->apply(self::PHOTO, $action);

        self::assertSame(PhotoStatus::Pending, $photo->status());
        self::assertSame([], $this->repository->saved);
        self::assertSame([], $this->repository->removed);
    }

    public function testAPhotoGoneIsLeftAlone(): void
    {
        $this->target->apply(self::PHOTO, DecisionAction::Remove);

        self::assertSame([], $this->repository->removed);
    }

    private function contribution(?string $mediaAlt, ?string $caption): Photo
    {
        $photo = new Photo(self::PHOTO, $this->album->id(), MediaId::fromString($this->world->media->image($mediaAlt)->id), 0, 'ana', new DateTimeImmutable());
        $photo->describe($caption, null, null);

        $this->repository->save($photo);

        return $photo;
    }

    private function shownCover(): Photo
    {
        $photo = $this->contribution('A medium', null);
        $photo->publish('A medium');

        $this->album->cover(self::PHOTO, new DateTimeImmutable('2026-01-01 UTC'));
        $this->repository->save($photo, $this->album);
        $this->world->clock->sleep(60);
        $this->repository->saved = [];
        $this->repository->removed = [];

        return $photo;
    }
}
