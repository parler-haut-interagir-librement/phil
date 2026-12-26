<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application;

use Override;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Holds the events of one change until its transaction is committed.
 *
 * @internal
 */
final class EventBuffer implements EventDispatcherInterface
{
    /** @var list<object> */
    private array $events = [];

    #[Override]
    public function dispatch(object $event): object
    {
        $this->events[] = $event;

        return $event;
    }

    public function releaseTo(?EventDispatcherInterface $dispatcher): void
    {
        $events = $this->events;
        $this->events = [];

        foreach ($events as $event) {
            $dispatcher?->dispatch($event);
        }
    }
}
