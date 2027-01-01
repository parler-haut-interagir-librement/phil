<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Fixture;

/**
 * What an application that listens to the events of the directory hears.
 */
final class HeardEvents
{
    /** @var list<object> */
    public array $events = [];

    public function __invoke(object $event): void
    {
        $this->events[] = $event;
    }
}
