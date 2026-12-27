<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Application\Contract\ContentPublisher;

/**
 * Notes the titles it publishes, and does what the test says before.
 */
final class Publisher implements ContentPublisher
{
    /** @var list<string> */
    public array $published = [];

    /** @var (Closure(PlannedItem): void)|null */
    public ?Closure $before = null;

    #[Override]
    public function publish(PlannedItem $item): void
    {
        ($this->before ?? static fn (PlannedItem $item): null => null)($item);
        $this->published[] = $item->title;
    }
}
