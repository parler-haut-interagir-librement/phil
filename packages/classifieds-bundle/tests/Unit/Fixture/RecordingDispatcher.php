<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Keeps what it is told, in order.
 */
final class RecordingDispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $events = [];

    /** @var array<class-string, Closure(): mixed> */
    private array $listeners = [];

    /**
     * What someone does as soon as an event of the class is told.
     *
     * @param class-string     $event
     * @param Closure(): mixed $listener
     */
    public function on(string $event, Closure $listener): void
    {
        $this->listeners[$event] = $listener;
    }

    #[Override]
    public function dispatch(object $event): object
    {
        $this->events[] = $event;

        if (isset($this->listeners[$event::class])) {
            $this->listeners[$event::class]();
        }

        return $event;
    }

    /**
     * What was told since the last call.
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
