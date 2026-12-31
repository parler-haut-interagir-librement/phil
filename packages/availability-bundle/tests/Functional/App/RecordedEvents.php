<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Tests\Functional\App;

/**
 * Listens to the events of the bundle, and keeps them in their order.
 */
final class RecordedEvents
{
    /** @var list<object> */
    public array $ours = [];

    public function __invoke(object $event): void
    {
        $this->ours[] = $event;
    }
}
