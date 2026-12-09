<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Tests\Unit\Fixture;

use ArrayIterator;
use IteratorAggregate;
use Override;
use Phil\TimelineBundle\Domain\Contract\EntrySourceInterface;

/**
 * Sources that count how many times they are gone through, as a tagged iterator of the container would be.
 *
 * @implements IteratorAggregate<int, EntrySourceInterface>
 */
final class CountingSources implements IteratorAggregate
{
    public int $count = 0;

    /**
     * @param list<EntrySourceInterface> $sources
     */
    public function __construct(private readonly array $sources)
    {
    }

    /**
     * @return ArrayIterator<int, EntrySourceInterface>
     */
    #[Override]
    public function getIterator(): ArrayIterator
    {
        ++$this->count;

        return new ArrayIterator($this->sources);
    }
}
