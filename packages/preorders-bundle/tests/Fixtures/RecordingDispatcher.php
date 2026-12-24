<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Tests\Fixtures;

use Closure;
use Override;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * A dispatcher that keeps what it was given, in order, then hands it to its listener.
 */
final class RecordingDispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $events = [];

    /** @var (Closure(object): void)|null */
    public ?Closure $listener = null;

    #[Override]
    public function dispatch(object $event, ?string $eventName = null): object
    {
        $this->events[] = $event;
        $this->listener?->__invoke($event);

        return $event;
    }
}
