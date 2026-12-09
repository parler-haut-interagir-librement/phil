<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Application;

use Phil\TimelineBundle\Domain\ValueObject\Thread;

/**
 * A thread of a timeline and its entries, in order; the lane without a thread holds the entries of none, or of a
 * thread the timeline does not declare.
 */
final readonly class Lane
{
    /**
     * @param list<Item> $items
     */
    public function __construct(public ?Thread $thread, public array $items)
    {
    }
}
