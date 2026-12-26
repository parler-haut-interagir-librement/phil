<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Tests\Fixtures;

use Override;
use Psr\EventDispatcher\EventDispatcherInterface;
use Throwable;

/**
 * Keeps the events dispatched, in order; a listener of the classes in `$failures` throws the error given.
 */
final class RecordingDispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $events = [];

    /** @var array<class-string, Throwable> */
    public array $failures = [];

    #[Override]
    public function dispatch(object $event): object
    {
        $this->events[] = $event;

        if (isset($this->failures[$event::class])) {
            throw $this->failures[$event::class];
        }

        return $event;
    }

    /**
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

    /**
     * @return list<class-string>
     */
    public function classes(): array
    {
        return array_map(static fn (object $event): string => $event::class, $this->events);
    }

    public function clear(): void
    {
        $this->events = [];
    }
}
