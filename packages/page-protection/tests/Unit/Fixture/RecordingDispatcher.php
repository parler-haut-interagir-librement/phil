<?php

declare(strict_types=1);

namespace Phil\PageProtection\Tests\Unit\Fixture;

use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Keeps the events dispatched, in order.
 */
final class RecordingDispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $events = [];

    public function dispatch(object $event): object
    {
        $this->events[] = $event;

        return $event;
    }
}
