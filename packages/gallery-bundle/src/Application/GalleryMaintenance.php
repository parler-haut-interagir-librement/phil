<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Application;

use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\Model\Photo;
use Phil\GalleryBundle\Domain\PhotoStatus;
use Phil\GalleryBundle\Domain\Values;

/**
 * What an access request and the erasure of an account ask of the gallery. The erasure: the member's contributions still waiting are removed, those
 * shown or hidden forget who added them, and their albums go to the stand-in.
 */
final readonly class GalleryMaintenance
{
    public const string STAND_IN = 'former-member';

    public function __construct(
        private GalleryDesk $desk,
        private string $standIn = self::STAND_IN,
    ) {
        Values::member($standIn);
    }

    /**
     * What the gallery holds about a member, for an access request: their albums and the photos they contributed.
     *
     * @return array{albums: list<array<string, mixed>>, photos: list<array<string, mixed>>}
     */
    public function export(string $member): array
    {
        $member = Values::member($member);
        $photos = $this->desk->repository->contributedBy($member);
        $media = $this->desk->mediaOf($photos);

        return [
            'albums' => array_map(static fn (Album $album): array => [
                'title' => $album->title(),
                'description' => $album->description(),
                'visibility' => $album->visibility()->value,
                'created_at' => $album->createdAt()->format(\DATE_ATOM),
            ], $this->desk->repository->ownedBy($member)),
            'photos' => array_map(static fn (Photo $photo): array => [
                'media' => (string) $photo->media(),
                'caption' => $photo->caption(),
                'alt' => $photo->altFor(($media[$photo->media()->value] ?? null)?->alt()),
                'taken_at' => $photo->takenAt()?->format(\DATE_ATOM),
                'status' => $photo->status()->value,
                'added_at' => $photo->addedAt()->format(\DATE_ATOM),
            ], $photos),
        ];
    }

    public function forgetMember(string $member): void
    {
        $member = Values::member($member);
        $now = $this->desk->now();

        foreach ($this->desk->repository->contributedBy($member) as $photo) {
            if (PhotoStatus::Pending === $photo->status()) {
                $this->desk->repository->remove($photo);
            } else {
                $photo->forgetContributor();
                $this->desk->repository->save($photo);
            }
        }

        foreach ($this->desk->repository->ownedBy($member) as $album) {
            $album->handTo($this->standIn, $now);
            $this->desk->repository->save($album);
        }
    }
}
