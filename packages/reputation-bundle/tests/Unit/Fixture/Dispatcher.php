<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Notes what is dispatched, and hands it to a listener.
 */
final class Dispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $events = [];

    /**
     * @param (Closure(object): void)|null $listener
     */
    public function __construct(
        public ?Closure $listener = null,
    ) {
    }

    #[Override]
    public function dispatch(object $event): object
    {
        $this->events[] = $event;

        if ($this->listener instanceof Closure) {
            ($this->listener)($event);
        }

        return $event;
    }

    /**
     * @return list<class-string>
     */
    public function classes(): array
    {
        return array_map(static fn (object $event): string => $event::class, $this->events);
    }
}
