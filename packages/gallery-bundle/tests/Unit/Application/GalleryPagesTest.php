<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\GalleryBundle\Application\AlbumPage;
use Phil\GalleryBundle\Application\Contributions;
use Phil\GalleryBundle\Application\Exception\AccessDenied;
use Phil\GalleryBundle\Application\Exception\AlbumNotFound;
use Phil\GalleryBundle\Application\Galleries;
use Phil\GalleryBundle\Application\GalleryPages;
use Phil\GalleryBundle\Application\PhotoView;
use Phil\GalleryBundle\Domain\ContributionPolicy;
use Phil\GalleryBundle\Domain\Exception\InvalidGallery;
use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\Model\Photo;
use Phil\GalleryBundle\Domain\ValueObject\SmartRule;
use Phil\GalleryBundle\Domain\Visibility;
use Phil\GalleryBundle\Tests\Fixture\Terms;
use Phil\GalleryBundle\Tests\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GalleryPages::class)]
#[CoversClass(AlbumPage::class)]
#[CoversClass(PhotoView::class)]
final class GalleryPagesTest extends TestCase
{
    private World $world;

    private Galleries $galleries;

    private Terms $terms;

    private GalleryPages $pages;

    protected function setUp(): void
    {
        $this->world = new World();
        $this->terms = new Terms();
        $this->galleries = new Galleries($this->world->desk, $this->terms);
        $this->pages = new GalleryPages($this->world->desk, $this->terms);
    }

    public function testTheAlbumsListedToEachViewer(): void
    {
        $public = $this->album('Public', Visibility::Public);
        $members = $this->album('Members', Visibility::Members);
        $this->album('Private', Visibility::Private);

        self::assertEquals([$public], $this->pages->albums(null));
        self::assertEquals([$members, $public], $this->pages->albums('ana'));
        self::assertEquals([$public], $this->pages->albums('ana', 1, 1));
    }

    public function testAListingIsBounded(): void
    {
        $this->expectException(InvalidGallery::class);

        $this->pages->albums(null, 0);
    }

    public function testTheAlbumsOfAnEventTheViewerSees(): void
    {
        $members = $this->album('Members', Visibility::Members, 'event-1');
        $public = $this->album('Public', Visibility::Public, 'event-1');
        $this->album('Elsewhere', Visibility::Public, 'event-2');

        self::assertEquals([$public], $this->pages->ofEvent('event-1', null));
        self::assertEquals([$members, $public], $this->pages->ofEvent('event-1', 'ana'));
    }

    public function testFiftyRowsByDefault(): void
    {
        $album = $this->galleries->acceptContributions($this->album('Camp', Visibility::Members)->id(), World::EDITOR, ContributionPolicy::Members);
        $contributions = new Contributions($this->world->desk, maxPending: 51);

        for ($i = 0; $i < 51; ++$i) {
            $this->galleries->create(World::EDITOR, 'Album '.$i, null, Visibility::Public);
            $contributions->submit($album->id(), 'ana', $this->world->media->image()->id);
        }

        self::assertCount(50, $this->pages->albums(null));
        self::assertCount(50, $this->pages->pending($album->id(), World::EDITOR)->photos);
    }

    public function testAnEventIsChecked(): void
    {
        $this->expectException(InvalidGallery::class);

        $this->pages->ofEvent('', null);
    }

    public function testTheAlbumsOfTheirOwner(): void
    {
        $private = $this->album('Private', Visibility::Private);

        self::assertEquals([$private], $this->pages->ownedBy(World::EDITOR));
        self::assertSame([], $this->pages->ownedBy('ana'));

        $this->expectException(InvalidGallery::class);

        $this->pages->ownedBy('');
    }

    public function testThePhotosShownOfAnAlbum(): void
    {
        $album = $this->album('Camp', Visibility::Public);
        $withText = $this->world->media->image('A medium');
        $first = $this->galleries->add($album->id(), World::EDITOR, $withText->id);
        $second = $this->galleries->add($album->id(), World::EDITOR, $this->world->media->image(null)->id, null, 'The photo');
        $hidden = $this->galleries->add($album->id(), World::EDITOR, $this->world->media->image()->id);
        $this->galleries->hide($hidden->id(), World::EDITOR);

        $page = $this->pages->album($album->id(), null);

        self::assertEquals($album, $page->album);
        self::assertSame(2, $page->total);
        self::assertSame(50, $page->limit);
        self::assertSame(0, $page->offset);
        self::assertFalse($page->hasNext());
        self::assertEquals([$first, $second], array_map(static fn (PhotoView $view): Photo => $view->photo, $page->photos));
        self::assertSame($withText, $page->photos[0]->media);
        self::assertSame(['A medium', 'The photo'], array_map(static fn (PhotoView $view): ?string => $view->alt, $page->photos));
    }

    public function testAPageOfPhotos(): void
    {
        $album = $this->album('Camp', Visibility::Public);
        $photos = array_map(fn (): Photo => $this->galleries->add($album->id(), World::EDITOR, $this->world->media->image()->id), range(1, 3));

        $page = $this->pages->album($album->id(), null, null, 1, 1);

        self::assertEquals([$photos[1]], array_map(static fn (PhotoView $view): Photo => $view->photo, $page->photos));
        self::assertSame(3, $page->total);
        self::assertTrue($page->hasNext());
        self::assertFalse($this->pages->album($album->id(), null, null, 1, 2)->hasNext());
        self::assertFalse($this->pages->album($album->id(), null, null, 3, 0)->hasNext());
    }

    public function testAPhotoWhoseMediumIsGone(): void
    {
        $album = $this->album('Camp', Visibility::Public);
        $gone = $this->world->media->image();
        $this->galleries->add($album->id(), World::EDITOR, $gone->id);
        $kept = $this->galleries->add($album->id(), World::EDITOR, $this->world->media->image()->id);
        $this->world->media->forget($gone);

        $page = $this->pages->album($album->id(), null);

        self::assertEquals([$kept], array_map(static fn (PhotoView $view): Photo => $view->photo, $page->photos));
        self::assertSame(2, $page->total);
    }

    public function testAnAlbumUnseenIsNotFound(): void
    {
        $album = $this->album('Members', Visibility::Members);

        $this->expectException(AlbumNotFound::class);

        $this->pages->album($album->id(), null);
    }

    public function testAnAlbumThatIsNot(): void
    {
        $this->expectException(AlbumNotFound::class);

        $this->pages->album('0192f3c4-1d2e-7a3b-8c4d-ffffffffffff', World::EDITOR);
    }

    public function testThePageOfAnAlbumIsBounded(): void
    {
        $album = $this->album('Camp', Visibility::Public);

        $this->expectException(InvalidGallery::class);

        $this->pages->album($album->id(), null, null, 1, -1);
    }

    public function testTheShareLinkOpensAnAlbum(): void
    {
        $album = $this->album('Private', Visibility::Private);
        $photo = $this->galleries->add($album->id(), World::EDITOR, $this->world->media->image()->id);
        $secret = $this->galleries->share($album->id(), World::EDITOR);

        self::assertEquals($photo, $this->pages->album($album->id(), null, $secret)->photos[0]->photo);

        $this->expectException(AlbumNotFound::class);

        $this->pages->album($album->id(), null, 'not-the-secret');
    }

    public function testAnAlbumSeenNeedsNoSecret(): void
    {
        $album = $this->album('Public', Visibility::Public);
        $this->galleries->share($album->id(), World::EDITOR);

        self::assertSame(0, $this->pages->album($album->id(), null, 'not-the-secret')->total);
    }

    public function testASmartAlbumGathersFromTheAlbumsTheViewerSees(): void
    {
        $public = $this->album('Public', Visibility::Public);
        $members = $this->album('Members', Visibility::Members);
        $private = $this->album('Private', Visibility::Private);
        $july = $this->dated($public, '2026-07-10');
        $june = $this->dated($members, '2026-06-10');
        $undated = $this->galleries->add($public->id(), World::EDITOR, $this->world->media->image()->id);
        $this->dated($private, '2026-07-11');
        $smart = $this->smart(Visibility::Public, SmartRule::of(takenUntil: new DateTimeImmutable('2026-12-31 UTC')));

        self::assertEquals([$july], $this->photosOf($this->pages->album($smart->id(), null)));
        self::assertEquals([$june, $july], $this->photosOf($this->pages->album($smart->id(), 'ana')));
        self::assertSame(2, $this->pages->album($smart->id(), 'ana', null, 1, 0)->total);
        self::assertEquals([$july], $this->photosOf($this->pages->album($smart->id(), 'ana', null, 1, 1)));
        self::assertSame([], $this->terms->asked);

        $everything = $this->smart(Visibility::Public, SmartRule::of(takenFrom: new DateTimeImmutable('2000-01-01 UTC')));

        self::assertNotContains($undated, $this->photosOf($this->pages->album($everything->id(), null)));
    }

    public function testASmartAlbumByItsTerms(): void
    {
        $public = $this->album('Public', Visibility::Public);
        $lake = $this->dated($public, '2026-07-10');
        $this->dated($public, '2026-07-11');
        $this->terms->photos = [$lake->id()];
        $smart = $this->smart(Visibility::Public, SmartRule::of(['lake'], ['c1']));

        $page = $this->pages->album($smart->id(), null);

        self::assertEquals([$lake], $this->photosOf($page));
        self::assertSame(1, $page->total);
        self::assertSame([[['lake'], ['c1']]], $this->terms->asked);
    }

    public function testASmartAlbumWhoseTermsNameNoPhoto(): void
    {
        $public = $this->album('Public', Visibility::Public);
        $this->dated($public, '2026-07-10');
        $smart = $this->smart(Visibility::Public, SmartRule::of(['lake']));

        self::assertSame(0, $this->pages->album($smart->id(), null)->total);
        self::assertSame(0, new GalleryPages($this->world->desk)->album($smart->id(), null)->total);
    }

    public function testTheMostPhotosATermNames(): void
    {
        $public = $this->album('Public', Visibility::Public);
        $last = $this->dated($public, '2026-07-10');
        $this->terms->photos = [...array_map(static fn (int $n): string => \sprintf('0192f3c4-1d2e-7a3b-8c4d-%012d', $n), range(1, GalleryPages::MAX_TERM_PHOTOS)), $last->id()];
        $smart = $this->smart(Visibility::Public, SmartRule::of(['lake']));

        self::assertSame(0, $this->pages->album($smart->id(), null)->total);
    }

    public function testASmartAlbumSharedShowsWhatAVisitorSees(): void
    {
        $public = $this->album('Public', Visibility::Public);
        $members = $this->album('Members', Visibility::Members);
        $shown = $this->dated($public, '2026-07-10');
        $this->dated($members, '2026-07-10');
        $smart = $this->smart(Visibility::Private, SmartRule::of(takenFrom: new DateTimeImmutable('2026-01-01 UTC')));
        $secret = $this->galleries->share($smart->id(), World::EDITOR);

        self::assertEquals([$shown], $this->photosOf($this->pages->album($smart->id(), null, $secret)));
    }

    public function testTheContributionsWaitingForTheEditors(): void
    {
        $album = $this->album('Camp', Visibility::Members);
        $this->galleries->acceptContributions($album->id(), World::EDITOR, ContributionPolicy::Members);
        $this->galleries->add($album->id(), World::EDITOR, $this->world->media->image()->id);

        $contributions = new Contributions($this->world->desk);
        $first = $contributions->submit($album->id(), 'ana', $this->world->media->image()->id);
        $second = $contributions->submit($album->id(), 'bob', $this->world->media->image()->id);

        $page = $this->pages->pending($album->id(), World::EDITOR);

        self::assertEquals([$first, $second], $this->photosOf($page));
        self::assertSame(2, $page->total);
        self::assertEquals([$second], $this->photosOf($this->pages->pending($album->id(), World::EDITOR, 1, 1)));
        self::assertSame(1, $this->pages->album($album->id(), 'ana')->total);
    }

    public function testOnlyTheEditorsSeeWhatWaits(): void
    {
        $album = $this->album('Camp', Visibility::Members);

        $this->expectException(AccessDenied::class);

        $this->pages->pending($album->id(), 'ana');
    }

    public function testThePageOfWhatWaitsIsBounded(): void
    {
        $album = $this->album('Camp', Visibility::Members);

        $this->expectException(InvalidGallery::class);

        $this->pages->pending($album->id(), World::EDITOR, 201);
    }

    private function album(string $title, Visibility $visibility, ?string $eventId = null): Album
    {
        $this->world->clock->sleep(1);

        return $this->galleries->create(World::EDITOR, $title, null, $visibility, $eventId);
    }

    private function smart(Visibility $visibility, SmartRule $rule): Album
    {
        $album = $this->album('Smart', $visibility);

        return $this->galleries->gather($album->id(), World::EDITOR, $rule);
    }

    private function dated(Album $album, string $day): Photo
    {
        return $this->galleries->add($album->id(), World::EDITOR, $this->world->media->image()->id, null, null, new DateTimeImmutable($day.' 12:00:00 UTC'));
    }

    /**
     * @return list<Photo>
     */
    private function photosOf(AlbumPage $page): array
    {
        return array_map(static fn (PhotoView $view): Photo => $view->photo, $page->photos);
    }
}
