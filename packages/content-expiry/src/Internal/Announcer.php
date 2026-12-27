<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Internal;

use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Dispatches what has been done and saved: a listener that fails is logged, since an error would tell the person, or the
 * scheduler, that nothing was.
 *
 * @internal
 */
final readonly class Announcer
{
    public function __construct(
        private EventDispatcherInterface $events,
        private ?LoggerInterface $logger,
    ) {
    }

    /**
     * Whether every listener was told.
     */
    public function announce(object $event): bool
    {
        try {
            $this->events->dispatch($event);

            return true;
        } catch (Throwable $throwable) {
            $this->logger?->error('A listener of content expiry failed; what it was told of is done.', ['event' => $event::class, 'exception' => $throwable]);

            return false;
        }
    }
}
