<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Unit\Fixture;

use Override;
use Phil\ContentBundle\Domain\Contract\ApprovedDraftRepository;
use Phil\ContentBundle\Domain\Draft\ApprovedDraft;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\LocaleDimensions\Locale;

/**
 * The approved drafts by content then locale, as their primary key holds them.
 */
final class InMemoryApprovedDrafts implements ApprovedDraftRepository
{
    /** @var array<string, array<string, ApprovedDraft>> */
    public array $approved = [];

    #[Override]
    public function record(ApprovedDraft $approved): void
    {
        $this->approved[$approved->resourceKey.':'.$approved->resourceId][$approved->locale] = $approved;
    }

    #[Override]
    public function find(ContentReference $content, Locale $locale): ?ApprovedDraft
    {
        return $this->approved[$content->toString()][$locale->value] ?? null;
    }

    #[Override]
    public function forget(ContentReference $content, ?Locale $locale = null): void
    {
        if ($locale instanceof Locale) {
            unset($this->approved[$content->toString()][$locale->value]);
        } else {
            unset($this->approved[$content->toString()]);
        }
    }
}
