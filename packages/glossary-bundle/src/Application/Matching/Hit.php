<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Application\Matching;

use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;

/**
 * One spelling of a term found in a text: the term, the byte offset where the spelling starts, and the text as written,
 * entities included.
 */
final readonly class Hit
{
    public function __construct(
        public GlossaryEntry $entry,
        public int $offset,
        public string $text,
    ) {
    }

    /**
     * The length of the text found, in bytes.
     */
    public function length(): int
    {
        return \strlen($this->text);
    }
}
