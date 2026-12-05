<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits;

use Phil\SuggestedEdits\Exception\InvalidSuggestion;

/**
 * The bounds that keep a suggestion, a review and the queue bounded in time and memory.
 */
final readonly class Limits
{
    public const int DEFAULT_TEXT_BYTES = 65536;

    public const int DEFAULT_PENDING_PER_TARGET = 20;

    public const int DEFAULT_PENDING_PER_AUTHOR = 50;

    public const int DEFAULT_EDITS = 1000;

    public const int MAX_PAGE = 200;

    /**
     * @param int $textBytes        the largest base, proposed or current text, in bytes
     * @param int $pendingPerTarget the suggestions that may wait at once for one target
     * @param int $pendingPerAuthor the suggestions of one member that may wait at once
     * @param int $edits            the edits a comparison searches for before it gives the rest as rewritten whole
     *
     * @throws InvalidSuggestion when a bound is not positive
     */
    public function __construct(
        public int $textBytes = self::DEFAULT_TEXT_BYTES,
        public int $pendingPerTarget = self::DEFAULT_PENDING_PER_TARGET,
        public int $pendingPerAuthor = self::DEFAULT_PENDING_PER_AUTHOR,
        public int $edits = self::DEFAULT_EDITS,
    ) {
        foreach (['text size' => $textBytes, 'suggestions waiting for a target' => $pendingPerTarget, 'suggestions waiting from a member' => $pendingPerAuthor, 'edits searched for' => $edits] as $what => $bound) {
            if ($bound < 1) {
                throw InvalidSuggestion::because(\sprintf('the bound of the %s must be positive; got %d', $what, $bound));
            }
        }
    }
}
