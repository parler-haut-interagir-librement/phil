<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Tests\Functional\App;

/**
 * The events of mentoring the application heard, in order.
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
