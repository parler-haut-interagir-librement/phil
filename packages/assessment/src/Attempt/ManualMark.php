<?php

declare(strict_types=1);

namespace Phil\Assessment\Attempt;

use DateTimeImmutable;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Question\Identifier;
use Phil\Assessment\Score\Decimal;

/**
 * The mark a person gave an answer by hand, with who gave it, their comment and when.
 */
final readonly class ManualMark
{
    public const int MAX_COMMENT = 10_000;

    public function __construct(
        public Decimal $mark,
        public string $marker,
        public DateTimeImmutable $at,
        public string $comment = '',
    ) {
        if ('' === $marker || \strlen($marker) > 191) {
            throw InvalidQuestion::because('A marker is named by 1 to 191 bytes.');
        }

        Identifier::text($comment, 'comment of a mark', self::MAX_COMMENT, true);
    }
}
