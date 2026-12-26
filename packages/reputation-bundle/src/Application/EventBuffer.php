<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application;

use Override;
use Psr\EventDispatcher\EventDispatcherInterface;
use Throwable;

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

    /**
     * The change is recorded already: a listener in error keeps no other event back, and its error is thrown at the end.
     */
    public function releaseTo(?EventDispatcherInterface $dispatcher): void
    {
        $events = $this->events;
        $this->events = [];
        $error = null;

        foreach ($events as $event) {
            try {
                $dispatcher?->dispatch($event);
            } catch (Throwable $exception) {
                $error ??= $exception;
            }
        }

        if ($error instanceof Throwable) {
            throw $error;
        }
    }
}
