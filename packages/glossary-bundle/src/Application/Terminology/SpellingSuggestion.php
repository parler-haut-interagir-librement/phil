<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Application\Terminology;

/**
 * A spelling the glossary corrects, found in a text: where it starts (in bytes of the HTML), what is written there,
 * the spelling the glossary keeps, and the slug of its term. An editor shows it, then accepts it or not.
 */
final readonly class SpellingSuggestion
{
    public function __construct(
        public int $offset,
        public string $found,
        public string $preferred,
        public string $slug,
    ) {
    }

    public function length(): int
    {
        return \strlen($this->found);
    }
}
