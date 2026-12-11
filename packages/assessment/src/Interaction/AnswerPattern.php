<?php

declare(strict_types=1);

namespace Phil\Assessment\Interaction;

use Phil\Assessment\Exception\InvalidQuestion;

/**
 * A text a short answer accepts, `*` standing for any text, with the share of the points it gives, in percent.
 */
final readonly class AnswerPattern
{
    public const int MAX_LENGTH = 200;

    public function __construct(
        public string $pattern,
        public int $percent = 100,
    ) {
        TextMatch::assertPattern($pattern, self::MAX_LENGTH);

        if ($percent < 1 || $percent > 100) {
            throw InvalidQuestion::because('An accepted pattern gives 1 to 100 percent of the points.');
        }
    }
}
