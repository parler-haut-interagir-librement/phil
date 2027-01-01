<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Moderation;

use Override;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\Ddd\Exception\DomainError;
use Phil\DirectoryBundle\Application\Directory;
use Phil\DirectoryBundle\Application\Genre;
use Phil\DirectoryBundle\Application\Genres;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Infrastructure\Routing\DirectoryRoutes;
use Phil\ModerationBundle\Application\Contract\ModerationTarget;
use Phil\ModerationBundle\Application\TargetView;
use Phil\ModerationBundle\Domain\Exception\InvalidModeration;
use Phil\ModerationBundle\Domain\Status\DecisionAction;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The listings in the queue of `phil/moderation-bundle`: reported as closed, out of date or anything else its
 * catalogue of reasons offers. A moderator hides a listing and shows it again; the directory deletes none, so that
 * removing one hides it as well.
 */
final readonly class ListingModerationTarget implements ModerationTarget
{
    public const string TYPE = 'directory.listing';

    public function __construct(
        private Directory $directory,
        private Genres $genres,
        private UrlGeneratorInterface $urls,
        private string $locale,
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
        $listing = $this->listing($id);

        if (!$listing instanceof Listing) {
            return null;
        }

        $reference = ContentReference::of(Directory::RESOURCE_KEY, $id);
        $data = $this->directory->served($reference, $this->locale) ?? [];
        $summary = $data['excerptDescription'] ?? null;
        $slug = $data['slug'] ?? null;
        $genre = $this->genres->find((string) $listing->genre());

        return new TargetView(
            mb_strimwidth($this->directory->title($reference, $this->locale) ?? $id, 0, TargetView::MAX_TITLE_LENGTH, '…', 'UTF-8'),
            \is_string($summary) ? $summary : null,
            \is_string($slug) && $genre instanceof Genre ? $this->urls->generate(DirectoryRoutes::name($genre->key, 'show'), ['slug' => $slug]) : null,
            $this->member($listing->author()),
        );
    }

    #[Override]
    public function apply(string $id, DecisionAction $action): void
    {
        if (!$this->listing($id) instanceof Listing) {
            return;
        }

        $reference = ContentReference::of(Directory::RESOURCE_KEY, $id);

        match ($action) {
            DecisionAction::Approve, DecisionAction::Restore => $this->directory->moderate($reference, hidden: false),
            DecisionAction::Hide, DecisionAction::Remove => $this->directory->moderate($reference, hidden: true),
            DecisionAction::Dismiss, DecisionAction::Warn => null,
        };
    }

    private function listing(string $id): ?Listing
    {
        try {
            return $this->directory->listing(ContentReference::of(Directory::RESOURCE_KEY, $id));
        } catch (DomainError) {
            return null;
        }
    }

    /**
     * The author, when the moderation accepts their identifier: it refuses an e-mail address, which the directory
     * allows, and the queue shows the listing without naming them.
     */
    private function member(?string $author): ?MemberId
    {
        try {
            return MemberId::orNull($author);
        } catch (InvalidModeration) {
            return null;
        }
    }
}
