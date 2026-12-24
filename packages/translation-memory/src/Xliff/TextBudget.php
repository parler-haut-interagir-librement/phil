<?php

declare(strict_types=1);

namespace Phil\TranslationMemory\Xliff;

use Phil\TranslationMemory\Exception\InvalidXliff;

/**
 * The bytes of text one reading of an XLIFF file joins, each spent before it is joined: the data of an inline code is
 * written once and copied by every code that refers to it, so a small file can ask for hundreds of megabytes.
 *
 * @internal
 */
final class TextBudget
{
    private int $spent = 0;

    public function __construct(
        private readonly int $max = XliffReader::MAX_TEXT_BYTES,
    ) {
    }

    /**
     * @throws InvalidXliff past the bytes of the budget
     */
    public function spend(string $text): string
    {
        $this->spent += \strlen($text);

        if ($this->spent > $this->max) {
            throw InvalidXliff::because(\sprintf('its texts and the data of their inline codes hold more than %d bytes.', $this->max));
        }

        return $text;
    }
}
