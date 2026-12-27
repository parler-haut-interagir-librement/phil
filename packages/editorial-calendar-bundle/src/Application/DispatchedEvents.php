<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Application;

use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Hands the events of the calendar to the dispatcher of the application, once the change is saved.
 *
 * A listener that fails is logged, and the work goes on: the change is saved already, an error page would say otherwise,
 * and the publications still due would wait.
 *
 * @internal
 */
final readonly class DispatchedEvents
{
    public function __construct(
        private ?EventDispatcherInterface $dispatcher = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function send(object ...$events): void
    {
        foreach ($events as $event) {
            try {
                $this->dispatcher?->dispatch($event);
            } catch (Throwable $throwable) {
                $this->logger?->error('A listener of the event {event} failed.', ['event' => $event::class, 'exception' => $throwable]);
            }
        }
    }
}
