<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Contract;

use DateTimeImmutable;

/**
 * Where a content stands in one language.
 */
final readonly class ContentFacts
{
    /**
     * @param int|null               $liveVersion `null` when it is not online
     * @param DateTimeImmutable|null $publishedAt the last publication of what is online
     * @param bool                   $hasDraft    whether a draft of this language is not online; an edit of another
     *                                            language gives one to every language online
     */
    public function __construct(
        public ?int $liveVersion,
        public ?DateTimeImmutable $publishedAt,
        public bool $hasDraft = false,
    ) {
    }

    public function isOnline(): bool
    {
        return null !== $this->liveVersion;
    }
}
