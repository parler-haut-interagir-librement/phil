<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Application;

use DateTimeImmutable;
use Phil\GalleryBundle\Application\Contract\ContributionScreen;
use Phil\GalleryBundle\Application\Contract\EventParticipants;
use Phil\GalleryBundle\Application\Exception\ContributionRefused;
use Phil\GalleryBundle\Domain\ContributionPolicy;
use Phil\GalleryBundle\Domain\Exception\InvalidGallery;
use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\Model\Photo;
use Phil\GalleryBundle\Domain\PhotoStatus;
use Phil\GalleryBundle\Domain\Values;

/**
 * The photos members add to an album open to them: any member who sees it, or the participants of its event. Each
 * waits for an editor's approval, or the moderation's; a member has at most so many waiting in one album.
 */
final readonly class Contributions
{
    /**
     * @param int<1, max> $maxPending
     */
    public function __construct(
        private GalleryDesk $desk,
        private ?EventParticipants $participants = null,
        private ?ContributionScreen $screen = null,
        private int $maxPending = 20,
    ) {
    }

    /**
     * @throws ContributionRefused when the album does not take this member's photos, or the screen refuses this one
     * @throws InvalidGallery      when the album is full, or the medium is not an image
     */
    public function submit(string $albumId, string $member, string $mediaId, ?string $caption = null, ?string $alt = null, ?DateTimeImmutable $takenAt = null): Photo
    {
        $album = $this->desk->visibleAlbum($albumId, Values::member($member));

        if (!$this->takesFrom($album, $member)) {
            throw ContributionRefused::because("This album does not take this member's photos.");
        }

        if ($this->pending($album, $member) >= $this->maxPending) {
            throw ContributionRefused::because(\sprintf('A member has at most %d photos waiting for approval in one album.', $this->maxPending));
        }

        $photo = $this->desk->newPhoto($album, $mediaId, $member);
        $photo->describe($caption, $alt, null);
        $photo->date($takenAt);

        $this->desk->repository->save($photo);

        if ($this->screen instanceof ContributionScreen && !$this->screen->admits($photo, $member)) {
            $this->desk->repository->remove($photo);

            throw ContributionRefused::because('The moderation refused this photo.');
        }

        return $photo;
    }

    /**
     * Whether the album takes a member's photos, whom it shows.
     */
    public function takesFrom(Album $album, string $member): bool
    {
        return match ($album->contributions()) {
            ContributionPolicy::Closed => false,
            ContributionPolicy::Members => true,
            ContributionPolicy::Participants => $this->participants instanceof EventParticipants && $this->participants->participates((string) $album->eventId(), $member),
        };
    }

    private function pending(Album $album, string $member): int
    {
        $waiting = 0;

        foreach ($this->desk->repository->contributedBy($member) as $photo) {
            if ($photo->albumId() === $album->id() && PhotoStatus::Pending === $photo->status()) {
                ++$waiting;
            }
        }

        return $waiting;
    }
}
