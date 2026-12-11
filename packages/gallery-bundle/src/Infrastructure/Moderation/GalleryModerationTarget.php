<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Infrastructure\Moderation;

use Override;
use Phil\GalleryBundle\Application\GalleryDesk;
use Phil\GalleryBundle\Domain\Exception\InvalidGallery;
use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\Model\Photo;
use Phil\ModerationBundle\Application\Contract\ModerationTarget;
use Phil\ModerationBundle\Application\TargetView;
use Phil\ModerationBundle\Domain\Status\DecisionAction;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;

/**
 * The photos of the gallery in the moderation queue of phil/moderation-bundle, as `gallery.photo`: a moderator
 * approves a contribution, hides a photo, shows it again or removes it.
 *
 * A photo without an alternative text is not shown by an approval: it keeps waiting, for an editor to describe it.
 */
final readonly class GalleryModerationTarget implements ModerationTarget
{
    public const string TYPE = 'gallery.photo';

    public function __construct(
        private GalleryDesk $desk,
    ) {
    }

    #[Override]
    public function type(): string
    {
        return self::TYPE;
    }

    #[Override]
    public function describe(string $id): ?TargetView
    {
        $photo = $this->desk->repository->photo($id);
        $album = $photo instanceof Photo ? $this->desk->repository->album($photo->albumId()) : null;

        if (!$photo instanceof Photo || !$album instanceof Album) {
            return null;
        }

        return new TargetView($album->title(), $photo->caption(), null, MemberId::orNull($photo->contributor()));
    }

    #[Override]
    public function apply(string $id, DecisionAction $action): void
    {
        $photo = $this->desk->repository->photo($id);

        if (!$photo instanceof Photo) {
            return;
        }

        match ($action) {
            DecisionAction::Approve, DecisionAction::Restore => $this->show($photo),
            DecisionAction::Hide => $this->hide($photo),
            DecisionAction::Remove => $this->remove($photo),
            DecisionAction::Dismiss, DecisionAction::Warn => null,
        };
    }

    private function show(Photo $photo): void
    {
        try {
            $photo->publish($this->desk->altOf($photo));
        } catch (InvalidGallery) {
            return;
        }

        $this->desk->repository->save($photo);
    }

    private function hide(Photo $photo): void
    {
        $photo->hide();
        $this->uncover($photo);
        $this->desk->repository->save($photo);
    }

    private function remove(Photo $photo): void
    {
        $this->uncover($photo);
        $this->desk->repository->remove($photo);
    }

    private function uncover(Photo $photo): void
    {
        $album = $this->desk->repository->album($photo->albumId());

        if ($album instanceof Album && $album->coverPhotoId() === $photo->id()) {
            $album->cover(null, $this->desk->now());
            $this->desk->repository->save($album);
        }
    }
}
