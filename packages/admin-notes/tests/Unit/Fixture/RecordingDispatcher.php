<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Tests\Unit\Fixture;

use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Keeps every event dispatched, in order.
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

    public function clear(): void
    {
        $this->events = [];
    }

    public function last(): ?object
    {
        return $this->events[array_key_last($this->events) ?? -1] ?? null;
    }
}
