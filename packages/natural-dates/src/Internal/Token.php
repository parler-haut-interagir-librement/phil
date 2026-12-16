<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Internal;

use Phil\NaturalDates\Word;

/**
 * A word of the text and what it means; the text is kept to name it in an error.
 *
 * @internal
 */
final readonly class Token
{
    public function __construct(
        public Word $word,
        public string $text,
    ) {
    }
}
