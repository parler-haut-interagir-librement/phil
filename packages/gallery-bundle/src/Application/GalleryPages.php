<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Application;

use Phil\GalleryBundle\Application\Contract\PhotoTerms;
use Phil\GalleryBundle\Application\Exception\AlbumNotFound;
use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\Model\Photo;
use Phil\GalleryBundle\Domain\PhotoStatus;
use Phil\GalleryBundle\Domain\ValueObject\SmartRule;
use Phil\GalleryBundle\Domain\Values;

/**
 * What a viewer reads of the gallery: the albums listed to them, those of an event, one album's photos — by its share
 * link too —, and, for its editors, the contributions waiting in it.
 *
 * A smart album gathers only the shown photos of the plain albums its viewer would see listed, so that it never opens
 * a private album; a share link opens the smart album, never more than it would show a visitor.
 */
final readonly class GalleryPages
{
    /** The most photos a smart album's terms name; the rest are left out. */
    public const int MAX_TERM_PHOTOS = 10_000;

    public function __construct(
        private GalleryDesk $desk,
        private ?PhotoTerms $terms = null,
    ) {
    }

    /**
     * The albums listed to a viewer, or to an anonymous visitor when null, the newest first.
     *
     * @return list<Album>
     */
    public function albums(?string $viewer, int $limit = 50, int $offset = 0): array
    {
        Values::page($limit, $offset);

        return $this->desk->repository->albums($this->desk->policy->visibleTo($viewer), $limit, $offset);
    }

    /**
     * The albums of an event the viewer sees, the oldest first.
     *
     * @return list<Album>
     */
    public function ofEvent(string $eventId, ?string $viewer): array
    {
        return array_values(array_filter(
            $this->desk->repository->albumsOfEvent(Values::event($eventId)),
            fn (Album $album): bool => $this->desk->policy->canView($album, $viewer),
        ));
    }

    /**
     * Every album of a member, for themselves, the newest first.
     *
     * @return list<Album>
     */
    public function ownedBy(string $member): array
    {
        return $this->desk->repository->ownedBy(Values::member($member));
    }

    /**
     * A page of the shown photos of an album the viewer sees, or whose share secret they hold.
     *
     * @throws AlbumNotFound when there is none, or the viewer neither sees it nor holds its secret
     */
    public function album(string $albumId, ?string $viewer, ?string $secret = null, int $limit = 50, int $offset = 0): AlbumPage
    {
        Values::page($limit, $offset);
        $album = $this->desk->repository->album($albumId);

        if (!$album instanceof Album || !$this->desk->policy->canView($album, $viewer) && (null === $secret || !$album->isSharedWith($secret))) {
            throw AlbumNotFound::withId($albumId);
        }

        $rule = $album->rule();

        if (!$rule instanceof SmartRule) {
            return $this->page($album, PhotoStatus::Published, $limit, $offset);
        }

        $photoIds = $rule->namesTerms() ? \array_slice($this->terms?->photosWith($rule->tags, $rule->categories) ?? [], 0, self::MAX_TERM_PHOTOS) : null;
        $visibilities = $this->desk->policy->visibleTo($viewer);
        $photos = $this->desk->repository->gathered($photoIds, $rule->takenFrom, $rule->takenUntil, $visibilities, $limit, $offset);
        $total = $this->desk->repository->countGathered($photoIds, $rule->takenFrom, $rule->takenUntil, $visibilities);

        return new AlbumPage($album, $this->views($photos), $total, $limit, $offset);
    }

    /**
     * A page of the contributions waiting in an album, the oldest first, for its editors.
     */
    public function pending(string $albumId, string $editor, int $limit = 50, int $offset = 0): AlbumPage
    {
        Values::page($limit, $offset);

        return $this->page($this->desk->editableAlbum($albumId, $editor), PhotoStatus::Pending, $limit, $offset);
    }

    private function page(Album $album, PhotoStatus $status, int $limit, int $offset): AlbumPage
    {
        return new AlbumPage(
            $album,
            $this->views($this->desk->repository->photos($album->id(), $status, $limit, $offset)),
            $this->desk->repository->countPhotos($album->id(), $status),
            $limit,
            $offset,
        );
    }

    /**
     * @param list<Photo> $photos
     *
     * @return list<PhotoView>
     */
    private function views(array $photos): array
    {
        $media = $this->desk->mediaOf($photos);
        $views = [];

        foreach ($photos as $photo) {
            $medium = $media[$photo->media()->value] ?? null;

            if (null !== $medium) {
                $views[] = new PhotoView($photo, $medium, $photo->altFor($medium->alt()));
            }
        }

        return $views;
    }
}
