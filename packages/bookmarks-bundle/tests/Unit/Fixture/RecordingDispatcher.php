<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit\Fixture;

use Override;
use Psr\EventDispatcher\EventDispatcherInterface;

final class RecordingDispatcher implements EventDispatcherInterface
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
     * The events dispatched, then forgets them.
     *
     * @return list<object>
     */
    public function take(): array
    {
        $events = $this->events;
        $this->events = [];

        return $events;
    }
}
