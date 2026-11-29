<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Tests\Functional\App;

/**
 * The events of the named rules the application heard, in order.
 */
final class RecordedEvents
{
    /** @var list<object> */
    public array $events = [];

    public function __invoke(object $event): void
    {
        $this->events[] = $event;
    }
}
