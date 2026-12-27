<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application;

use Closure;
use Override;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The dispatcher of the library's service: it passes events on at once, except while the work of another package runs in
 * a transaction of the ledger, whose events then leave after the commit, or never when the work fails.
 *
 * A listener that fails is logged, and the next events still go: the change is recorded already, an error page would say
 * otherwise.
 *
 * @internal
 */
final class HeldEvents implements EventDispatcherInterface
{
    private ?EventBuffer $buffer = null;

    public function __construct(
        private readonly ?EventDispatcherInterface $events = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    #[Override]
    public function dispatch(object $event): object
    {
        if ($this->buffer instanceof EventBuffer) {
            return $this->buffer->dispatch($event);
        }

        try {
            return $this->events?->dispatch($event) ?? $event;
        } catch (Throwable $throwable) {
            $this->logger?->error('A listener of the event {event} failed.', ['event' => $event::class, 'exception' => $throwable]);

            return $event;
        }
    }

    /**
     * @param Closure(): void $work
     */
    public function during(Closure $work): void
    {
        $outer = $this->buffer;
        $buffer = new EventBuffer();
        $this->buffer = $buffer;

        try {
            $work();
        } finally {
            $this->buffer = $outer;
        }

        $buffer->releaseTo($this);
    }
}
