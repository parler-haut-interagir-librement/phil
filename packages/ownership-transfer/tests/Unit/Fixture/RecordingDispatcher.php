<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Tests\Unit\Fixture;

use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;

/**
 * Keeps every event dispatched, in order, and fails after an event of the class named, as a listener may.
 */
final class RecordingDispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $events = [];

    /** @var ?class-string */
    public ?string $failOn = null;

    public function dispatch(object $event): object
    {
        $this->events[] = $event;

        if (null !== $this->failOn && $event instanceof $this->failOn) {
            throw new RuntimeException('The listener failed.');
        }

        return $event;
    }
}
