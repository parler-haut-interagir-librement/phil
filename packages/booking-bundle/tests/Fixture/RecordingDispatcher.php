<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Fixture;

use Closure;
use Override;
use Psr\EventDispatcher\EventDispatcherInterface;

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
     * The events of a class told so far.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    public function of(string $class): array
    {
        return array_values(array_filter($this->events, static fn (object $event): bool => $event instanceof $class));
    }
}
