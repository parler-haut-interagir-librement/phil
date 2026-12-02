<?php

declare(strict_types=1);

namespace Phil\UserBlocks;

use DateTimeImmutable;

/**
 * A keyword filter a member saved: its definition, since a moment, until another or for good. Its keywords are
 * compiled once into one regular expression, without regard to case.
 */
final readonly class KeywordFilter
{
    private string $pattern;

    /**
     * @param string                 $id    a ULID, in base 32
     * @param string                 $owner the member who saved it
     * @param DateTimeImmutable|null $until the moment the filter ends; null for good
     */
    public function __construct(
        public string $id,
        public string $owner,
        public FilterDefinition $definition,
        public DateTimeImmutable $since,
        public ?DateTimeImmutable $until = null,
    ) {
        $this->pattern = '/'.implode('|', array_map(static fn (Keyword $keyword): string => $keyword->pattern(), $definition->keywords)).'/iu';
    }

    /**
     * Whether the filter holds at that moment: it holds until the moment it ends, excluded.
     */
    public function isActiveAt(DateTimeImmutable $moment): bool
    {
        return !$this->until instanceof DateTimeImmutable || $moment < $this->until;
    }

    /**
     * Whether one of the keywords is in the text, which is valid UTF-8.
     */
    public function matches(string $text): bool
    {
        return 1 === preg_match($this->pattern, $text);
    }
}
