<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Tests\Unit\Fixture;

use Override;
use Phil\TimelineBundle\Domain\Contract\EntrySourceInterface;
use Phil\TimelineBundle\Domain\ValueObject\Entry;

/**
 * A source that gives the entries it holds, whatever the limit, and remembers the limits it was asked for.
 */
final class ArraySource implements EntrySourceInterface
{
    /** @var list<array{string, int}> */
    public array $asked = [];

    /** How many entries it gave, counted as the reader takes them. */
    public int $given = 0;

    /**
     * @param list<Entry> $entries
     */
    public function __construct(private readonly string $name, private readonly array $entries)
    {
    }

    #[Override]
    public function name(): string
    {
        return $this->name;
    }

    #[Override]
    public function entries(string $timeline, int $limit): iterable
    {
        $this->asked[] = [$timeline, $limit];

        foreach ($this->entries as $entry) {
            ++$this->given;

            yield $entry;
        }
    }
}
