<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Domain\Contract;

use Phil\ContentBundle\Domain\Draft\ApprovedDraft;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\LocaleDimensions\Locale;

/**
 * The drafts approved by the scheduled publications, one per content and locale.
 * `Infrastructure\Doctrine\DoctrineApprovedDraftRepository` is the Doctrine adapter, on the table of `ApprovedDraft`.
 */
interface ApprovedDraftRepository
{
    /**
     * Keeps the approval in place of the one of the same content and locale, in the caller's transaction, at once.
     */
    public function record(ApprovedDraft $approved): void;

    public function find(ContentReference $content, Locale $locale): ?ApprovedDraft;

    /**
     * Forgets the approval of one locale, or those of every locale of the content.
     */
    public function forget(ContentReference $content, ?Locale $locale = null): void;
}
