<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Domain\ValueObject;

/**
 * What a plural message gives for one number.
 */
final readonly class PluralRow
{
    /**
     * @param string      $number   the number as the language writes it, its decimals kept: `1,0`
     * @param string|null $category the grammatical form the language gives that number, `null` when it is not known
     * @param string|null $text     the message for that number, `null` when it cannot be formatted
     */
    public function __construct(
        public string $number,
        public ?string $category,
        public ?string $text,
    ) {
    }
}
