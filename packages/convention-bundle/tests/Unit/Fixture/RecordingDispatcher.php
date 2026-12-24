<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit\Fixture;

use Override;
use Psr\EventDispatcher\EventDispatcherInterface;
use Throwable;

/**
 * Keeps what it is told, in order.
 */
final class RecordingDispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $events = [];

    /** @var list<Throwable> thrown one per event, once the event is kept, the first events first */
    public array $failures = [];

    #[Override]
    public function dispatch(object $event): object
    {
        $this->events[] = $event;

        if ([] !== $this->failures) {
            throw array_shift($this->failures);
        }

        return $event;
    }
}
