<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Tests\Unit\Fixture;

use Closure;
use Override;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Keeps the events sent, and calls the listeners of their class.
 */
final class EventLog implements EventDispatcherInterface
{
    /** @var array<class-string, Closure(object): void> */
    public array $listeners = [];

    /** @var list<object> */
    private array $events = [];

    #[Override]
    public function dispatch(object $event): object
    {
        $this->events[] = $event;
        ($this->listeners[$event::class] ?? static function (object $event): void {})($event);

        return $event;
    }

    /**
     * The events sent since the last call.
     *
     * @return list<object>
     */
    public function flush(): array
    {
        $events = $this->events;
        $this->events = [];

        return $events;
    }
}
