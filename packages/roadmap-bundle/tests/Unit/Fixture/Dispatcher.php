<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Tests\Unit\Fixture;

use Override;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Records every event, and hands each to the listeners registered for its class, as the Symfony dispatcher would.
 */
final class Dispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    private array $events = [];

    /** @var array<class-string, list<callable(object): void>> */
    private array $listeners = [];

    #[Override]
    public function dispatch(object $event): object
    {
        $this->events[] = $event;

        foreach ($this->listeners[$event::class] ?? [] as $listener) {
            $listener($event);
        }

        return $event;
    }

    /**
     * @param class-string           $class
     * @param callable(object): void $listener
     */
    public function listen(string $class, callable $listener): void
    {
        $this->listeners[$class][] = $listener;
    }

    /**
     * The events recorded whose class is in the namespace given.
     *
     * @return list<object>
     */
    public function of(string $namespace): array
    {
        return array_values(array_filter($this->events, static fn (object $event): bool => str_starts_with($event::class, $namespace)));
    }

    public function clear(): void
    {
        $this->events = [];
    }
}
