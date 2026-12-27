<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Content;

use DateTimeImmutable;
use Override;
use Phil\ContentBundle\Application\ContentManager;
use Phil\ContentBundle\Application\ContentStatus;
use Phil\ContentBundle\Application\Publication\ContentWorkflow;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentExpiry\Contract\ContentFacts;
use Phil\ContentExpiry\Contract\ContentInspector;

/**
 * Reads the contents of phil/content-bundle.
 */
final readonly class ContentManagerInspector implements ContentInspector
{
    public function __construct(private ContentManager $contents)
    {
    }

    /**
     * A content that exists without this language is offline in it, not gone.
     */
    #[Override]
    public function inspect(Publication $publication): ?ContentFacts
    {
        if (!$this->contents->exists($publication->reference)) {
            return null;
        }

        $status = array_find($this->contents->status($publication->reference), static fn (ContentStatus $status): bool => $status->locale === $publication->locale->value);

        // Read only in a language online itself: the live content of another one would answer along the fallback chain.
        if (null === $status?->liveVersion) {
            return new ContentFacts(null, null, $status instanceof ContentStatus);
        }

        $published = $this->contents->live($publication->reference, $publication->locale)['workflowPublished'] ?? null;

        return new ContentFacts($status->liveVersion, \is_string($published) ? new DateTimeImmutable($published) : null, ContentWorkflow::PUBLISHED !== $status->place);
    }

    #[Override]
    public function languagesOf(ContentReference $reference): array
    {
        return array_map(static fn (ContentStatus $status): Publication => Publication::of($reference, $status->locale), $this->statuses($reference));
    }

    #[Override]
    public function online(string $kind): iterable
    {
        foreach ($this->contents->list($kind) as $reference) {
            foreach ($this->statuses($reference) as $status) {
                if (null !== $status->liveVersion) {
                    yield Publication::of($reference, $status->locale);
                }
            }
        }
    }

    /**
     * @return list<ContentStatus>
     */
    private function statuses(ContentReference $reference): array
    {
        return $this->contents->exists($reference) ? $this->contents->status($reference) : [];
    }
}
