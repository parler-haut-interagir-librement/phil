<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Domain\ValueObject;

/**
 * Two questions that use nearly the same words, shown side by side as written: the moderator reads them to decide
 * whether one answer serves both, since the same words in another order can ask something else.
 */
final readonly class SimilarPair
{
    /**
     * @param int $score 0 to 100, the similarity of their sorted words
     */
    public function __construct(
        public Question $first,
        public Question $second,
        public int $score,
    ) {
    }
}
