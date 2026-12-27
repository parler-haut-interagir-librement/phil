<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Fixtures;

use Psr\EventDispatcher\EventDispatcherInterface;

final class Dispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public private(set) array $events = [];

    public function dispatch(object $event): object
    {
        $this->events[] = $event;

        return $event;
    }
}
