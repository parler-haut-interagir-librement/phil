<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Tests\Unit\Support;

use Override;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Keeps every event dispatched, in order; `take()` hands them over and starts again.
 */
final class RecordingDispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    private array $events = [];

    /**
     * @return list<object>
     */
    public function take(): array
    {
        [$events, $this->events] = [$this->events, []];

        return $events;
    }

    #[Override]
    public function dispatch(object $event, ?string $eventName = null): object
    {
        $this->events[] = $event;

        return $event;
    }
}
