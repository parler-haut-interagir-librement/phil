<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Application\Contract;

use DateTimeImmutable;
use Phil\ClassifiedsBundle\Domain\HandoverEvent;

/**
 * The events of the site where members may hand things over. Without a service, no ad names an event.
 */
interface HandoverEvents
{
    /**
     * Null when there is no such event, or members may not see it: a draft, a cancelled one.
     */
    public function find(string $id): ?HandoverEvent;

    /**
     * The events not over at the instant, the soonest first, for the author to choose from.
     *
     * @return list<HandoverEvent>
     */
    public function upcoming(DateTimeImmutable $at, int $limit): array;
}
