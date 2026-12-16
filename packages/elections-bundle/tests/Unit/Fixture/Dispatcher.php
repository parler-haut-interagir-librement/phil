<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Fixture;

use Override;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Records every event.
 */
final class Dispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    private array $events = [];

    #[Override]
    public function dispatch(object $event): object
    {
        $this->events[] = $event;

        return $event;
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
