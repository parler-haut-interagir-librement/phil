<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Domain;

/**
 * What a text costs before it is sent: its alphabet, its units, its segments, and the characters that moved it to UCS-2.
 */
final readonly class SegmentCount
{
    /**
     * @param int          $units        septets for GSM-7, a character of the extension table counting two; UTF-16 code
     *                                   units for UCS-2, a character outside the basic plane counting two
     * @param list<string> $ucs2Triggers the characters outside GSM 03.38, each once, in their order in the text
     */
    public function __construct(
        public Encoding $encoding,
        public int $units,
        public int $segments,
        public array $ucs2Triggers,
    ) {
    }

    /**
     * Whether a single character outside GSM 03.38 moved the text to UCS-2: the warning to show before sending.
     */
    public function isUcs2BecauseOfOneCharacter(): bool
    {
        return 1 === \count($this->ucs2Triggers);
    }
}
