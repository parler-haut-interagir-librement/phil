<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application;

use Closure;
use Override;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The dispatcher of the library's service: it passes events on at once, except while the work of another package runs in
 * a transaction of the ledger, whose events then leave after the commit, or never when the work fails.
 *
 * @internal
 */
final class HeldEvents implements EventDispatcherInterface
{
    private ?EventBuffer $buffer = null;

    public function __construct(
        private readonly ?EventDispatcherInterface $events = null,
    ) {
    }

    #[Override]
    public function dispatch(object $event): object
    {
        if ($this->buffer instanceof EventBuffer) {
            return $this->buffer->dispatch($event);
        }

        return $this->events?->dispatch($event) ?? $event;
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
