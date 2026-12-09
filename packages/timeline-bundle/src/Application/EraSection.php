<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Application;

use Phil\TimelineBundle\Domain\ValueObject\Era;

/**
 * An era of a timeline and the entries it holds, in order.
 */
final readonly class EraSection
{
    /**
     * @param list<Item> $items
     */
    public function __construct(public Era $era, public array $items)
    {
    }
}
