<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Fixture;

use Override;
use Psr\EventDispatcher\EventDispatcherInterface;
use Throwable;

/**
 * Keeps the events, in their order.
 */
final class RecordingDispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $events = [];

    /** What each listener throws, once the event is kept. */
    public ?Throwable $failure = null;

    #[Override]
    public function dispatch(object $event): object
    {
        $this->events[] = $event;

        return $this->failure instanceof Throwable ? throw $this->failure : $event;
    }

    /**
     * The events since the last call.
     *
     * @return list<object>
     */
    public function take(): array
    {
        [$events, $this->events] = [$this->events, []];

        return $events;
    }
}
