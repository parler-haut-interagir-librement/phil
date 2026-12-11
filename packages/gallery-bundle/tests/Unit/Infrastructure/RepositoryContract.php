<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\Model\Photo;
use Phil\GalleryBundle\Domain\PhotoStatus;
use Phil\GalleryBundle\Domain\Repository\GalleryRepository;
use Phil\GalleryBundle\Domain\ValueObject\SmartRule;
use Phil\GalleryBundle\Domain\Visibility;
use Phil\MediaBundle\Domain\ValueObject\MediaId;
use PHPUnit\Framework\TestCase;

/**
 * What every repository of the gallery does, whatever keeps the albums.
 */
abstract class RepositoryContract extends TestCase
{
    protected const string MEDIA = '0192f3c4-1d2e-7a3b-8c4d-00000000000a';

    abstract protected function store(): GalleryRepository;

    /**
     * Forgets what the repository holds in memory, so that the next read comes from where it keeps the albums.
     */
    abstract protected function refresh(): void;

    public function testAnAlbumKeptAndReadBack(): void
    {
        $album = $this->album(1, Visibility::Members, 'event-1');
        $album->gather(SmartRule::of(['lake'], [], new DateTimeImmutable('2026-07-01 UTC')), new DateTimeImmutable('2026-12-02 UTC'));
        $album->cover(self::id(9), new DateTimeImmutable('2026-12-02 UTC'));
        $album->share('secret', new DateTimeImmutable('2026-12-03 UTC'));
        $this->store()->save($album);
        $this->refresh();

        $read = $this->store()->album($album->id());

        self::assertNotNull($read);
        self::assertSame('Album 1', $read->title());
        self::assertSame(Visibility::Members, $read->visibility());
        self::assertSame('event-1', $read->eventId());
        self::assertSame(['tags' => ['lake'], 'categories' => [], 'from' => '2026-07-01T00:00:00Z', 'until' => null], $read->rule()?->toArray());
        self::assertSame(self::id(9), $read->coverPhotoId());
        self::assertTrue($read->isSharedWith('secret'));
        self::assertSame('2026-12-03 00:00:00', $read->updatedAt()->format('Y-m-d H:i:s'));
        self::assertNull($this->store()->album(self::id(99)));
    }

    public function testAPhotoKeptAndReadBack(): void
    {
        $this->store()->save($this->album(1));
        $photo = $this->photo(10, 1, 4, 'ana');
        $photo->describe('Day one', 'A tent', null);
        $photo->date(new DateTimeImmutable('2026-07-01 08:00:00 UTC'));
        $photo->publish(null);
        $this->store()->save($photo);
        $this->refresh();

        $read = $this->store()->photo($photo->id());

        self::assertNotNull($read);
        self::assertSame(self::id(1), $read->albumId());
        self::assertTrue($read->media()->equals(MediaId::fromString(self::MEDIA)));
        self::assertSame(4, $read->position());
        self::assertSame('Day one', $read->caption());
        self::assertSame('A tent', $read->alt());
        self::assertSame('2026-07-01 08:00:00', $read->takenAt()?->format('Y-m-d H:i:s'));
        self::assertSame('ana', $read->contributor());
        self::assertSame(PhotoStatus::Published, $read->status());
        self::assertNull($this->store()->photo(self::id(99)));
    }

    public function testRemovedWithItsPhotos(): void
    {
        $this->store()->save($this->album(1), $this->album(2));
        $this->store()->save($this->photo(10, 1, 0), $this->photo(11, 1, 1), $this->photo(20, 2, 0));
        $this->refresh();

        $this->store()->remove($this->loaded($this->store()->album(self::id(1))), $this->loaded($this->store()->photo(self::id(20))));
        $this->refresh();

        self::assertNull($this->store()->album(self::id(1)));
        self::assertNull($this->store()->photo(self::id(10)));
        self::assertNull($this->store()->photo(self::id(11)));
        self::assertNull($this->store()->photo(self::id(20)));
        self::assertNotNull($this->store()->album(self::id(2)));
    }

    public function testTheAlbumsOfAnEventOldestFirst(): void
    {
        $this->store()->save($this->album(3, Visibility::Public, 'event-1', '2026-12-02'), $this->album(1, Visibility::Private, 'event-1', '2026-12-03'), $this->album(2, Visibility::Public, 'event-1', '2026-12-02'), $this->album(4, Visibility::Public, 'event-2'));
        $this->refresh();

        self::assertSame([self::id(2), self::id(3), self::id(1)], $this->ids($this->store()->albumsOfEvent('event-1')));
        self::assertSame([], $this->store()->albumsOfEvent('event-3'));
    }

    public function testTheAlbumsOfTheseVisibilitiesNewestFirst(): void
    {
        $this->store()->save(
            $this->album(1, Visibility::Public, null, '2026-12-01'),
            $this->album(2, Visibility::Members, null, '2026-12-02'),
            $this->album(3, Visibility::Private, null, '2026-12-03'),
            $this->album(4, Visibility::Public, null, '2026-12-02'),
        );
        $this->refresh();

        self::assertSame([self::id(4), self::id(2), self::id(1)], $this->ids($this->store()->albums([Visibility::Public, Visibility::Members], 10, 0)));
        self::assertSame([self::id(2)], $this->ids($this->store()->albums([Visibility::Public, Visibility::Members], 1, 1)));
        self::assertSame([self::id(4), self::id(1)], $this->ids($this->store()->albums([Visibility::Public], 10, 0)));
        self::assertSame([], $this->store()->albums([], 10, 0));
    }

    public function testTheAlbumsOfAnOwnerNewestFirst(): void
    {
        $this->store()->save($this->album(1, Visibility::Public, null, '2026-12-01'), $this->album(2, Visibility::Private, null, '2026-12-02'), $this->album(3, Visibility::Public, null, '2026-12-03', 'bob'));
        $this->refresh();

        self::assertSame([self::id(2), self::id(1)], $this->ids($this->store()->ownedBy('ana')));
        self::assertSame([], $this->store()->ownedBy('carl'));
    }

    public function testThePhotosOfAnAlbumInTheirOrder(): void
    {
        $this->store()->save($this->album(1), $this->album(2));
        $shown = $this->photo(13, 1, 0);
        $shown->publish('text');
        $this->store()->save($this->photo(10, 1, 2), $this->photo(12, 1, 1), $this->photo(11, 1, 1), $shown, $this->photo(20, 2, 7));
        $this->refresh();

        self::assertSame([self::id(13), self::id(11), self::id(12), self::id(10)], $this->ids($this->store()->photos(self::id(1), null, 10, 0)));
        self::assertSame([self::id(11), self::id(12)], $this->ids($this->store()->photos(self::id(1), null, 2, 1)));
        self::assertSame([self::id(11), self::id(12), self::id(10)], $this->ids($this->store()->photos(self::id(1), PhotoStatus::Pending, 10, 0)));
        self::assertSame(4, $this->store()->countPhotos(self::id(1), null));
        self::assertSame(1, $this->store()->countPhotos(self::id(1), PhotoStatus::Published));
        self::assertSame(0, $this->store()->countPhotos(self::id(3), null));
        self::assertSame(3, $this->store()->nextPosition(self::id(1)));
        self::assertSame(8, $this->store()->nextPosition(self::id(2)));
        self::assertSame(0, $this->store()->nextPosition(self::id(3)));
    }

    public function testWhatASmartAlbumGathers(): void
    {
        $smart = $this->album(4, Visibility::Public);
        $smart->gather(SmartRule::of(['lake']), new DateTimeImmutable('2026-12-02 UTC'));
        $this->store()->save($this->album(1, Visibility::Public), $this->album(2, Visibility::Members), $this->album(3, Visibility::Private), $smart);
        $this->store()->save(
            $this->shown(10, 1, '2026-07-10 12:00:00'),
            $this->shown(11, 1, null),
            $this->shown(12, 2, '2026-06-10 12:00:00'),
            $this->shown(13, 3, '2026-07-11 12:00:00'),
            $this->shown(14, 1, '2026-07-01 00:00:00'),
            $this->shown(15, 1, '2026-07-31 00:00:00'),
            $this->photo(16, 1, 9),
        );
        $this->refresh();
        $visible = [Visibility::Public, Visibility::Members];

        self::assertSame([self::id(12), self::id(14), self::id(10), self::id(15), self::id(11)], $this->ids($this->store()->gathered(null, null, null, $visible, 10, 0)));
        self::assertSame(5, $this->store()->countGathered(null, null, null, $visible));
        self::assertSame([self::id(14), self::id(10)], $this->ids($this->store()->gathered(null, null, null, $visible, 2, 1)));
        self::assertSame([self::id(14), self::id(10), self::id(15)], $this->ids($this->store()->gathered(null, new DateTimeImmutable('2026-07-01 00:00:00 UTC'), new DateTimeImmutable('2026-07-31 00:00:00 UTC'), $visible, 10, 0)));
        self::assertSame(3, $this->store()->countGathered(null, new DateTimeImmutable('2026-07-01 00:00:00 UTC'), new DateTimeImmutable('2026-07-31 00:00:00 UTC'), $visible));
        self::assertSame([self::id(12), self::id(14)], $this->ids($this->store()->gathered(null, null, new DateTimeImmutable('2026-07-01 00:00:00 UTC'), $visible, 10, 0)));
        self::assertSame([self::id(10), self::id(15)], $this->ids($this->store()->gathered(null, new DateTimeImmutable('2026-07-01 00:00:01 UTC'), null, $visible, 10, 0)));
        self::assertSame([self::id(10), self::id(11)], $this->ids($this->store()->gathered([self::id(10), self::id(11), self::id(13), self::id(16)], null, null, $visible, 10, 0)));
        self::assertSame(2, $this->store()->countGathered([self::id(10), self::id(11), self::id(13)], null, null, $visible));
        self::assertSame([self::id(14), self::id(10), self::id(15), self::id(11)], $this->ids($this->store()->gathered(null, null, null, [Visibility::Public], 10, 0)));
        self::assertSame([], $this->store()->gathered([], null, null, $visible, 10, 0));
        self::assertSame(0, $this->store()->countGathered([], null, null, $visible));
        self::assertSame([], $this->store()->gathered(null, null, null, [], 10, 0));
        self::assertSame(0, $this->store()->countGathered(null, null, null, []));
    }

    public function testASmartAlbumGathersNothingFromAnother(): void
    {
        $smart = $this->album(1, Visibility::Public);
        $this->store()->save($smart, $this->shown(10, 1, '2026-07-10 12:00:00'));
        $smart->gather(SmartRule::of(['lake']), new DateTimeImmutable('2026-12-02 UTC'));
        $this->store()->save($smart);
        $this->refresh();

        self::assertSame([], $this->store()->gathered(null, null, null, [Visibility::Public], 10, 0));
    }

    public function testThePhotosOfAContributorOldestFirst(): void
    {
        $this->store()->save($this->album(1));
        $this->store()->save($this->photo(12, 1, 0, 'ana', '2026-12-02'), $this->photo(11, 1, 1, 'ana', '2026-12-02'), $this->photo(10, 1, 2, 'ana', '2026-12-03'), $this->photo(13, 1, 3, 'bob'), $this->photo(14, 1, 4));
        $this->refresh();

        self::assertSame([self::id(11), self::id(12), self::id(10)], $this->ids($this->store()->contributedBy('ana')));
        self::assertSame([], $this->store()->contributedBy('carl'));
    }

    protected static function id(int $n): string
    {
        return \sprintf('0192f3c4-1d2e-7a3b-8c4d-%012d', $n);
    }

    private function album(int $n, Visibility $visibility = Visibility::Public, ?string $eventId = null, string $createdAt = '2026-12-01', string $owner = 'ana'): Album
    {
        $album = new Album(self::id($n), 'Album '.$n, null, $owner, $visibility, new DateTimeImmutable($createdAt.' 10:00:00 UTC'));
        $album->showEvent($eventId, new DateTimeImmutable($createdAt.' 10:00:00 UTC'));

        return $album;
    }

    private function photo(int $n, int $album, int $position, ?string $contributor = null, string $addedAt = '2026-12-01'): Photo
    {
        return new Photo(self::id($n), self::id($album), MediaId::fromString(self::MEDIA), $position, $contributor, new DateTimeImmutable($addedAt.' 10:00:00 UTC'));
    }

    private function shown(int $n, int $album, ?string $takenAt): Photo
    {
        $photo = $this->photo($n, $album, $n);
        $photo->date(null === $takenAt ? null : new DateTimeImmutable($takenAt.' UTC'));
        $photo->publish('text');

        return $photo;
    }

    /**
     * @template T of object
     *
     * @param T|null $object
     *
     * @return T
     */
    private function loaded(?object $object): object
    {
        self::assertNotNull($object);

        return $object;
    }

    /**
     * @param list<Album|Photo> $objects
     *
     * @return list<string>
     */
    private function ids(array $objects): array
    {
        return array_map(static fn (Album|Photo $object): string => $object->id(), $objects);
    }
}
