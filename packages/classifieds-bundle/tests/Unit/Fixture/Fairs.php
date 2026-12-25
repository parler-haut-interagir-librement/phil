<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\ClassifiedsBundle\Application\Contract\HandoverEvents;
use Phil\ClassifiedsBundle\Domain\HandoverEvent;

final class Fairs implements HandoverEvents
{
    /** @var array<string, HandoverEvent> */
    public array $events = [];

    #[Override]
    public function find(string $id): ?HandoverEvent
    {
        return $this->events[$id] ?? null;
    }

    #[Override]
    public function upcoming(DateTimeImmutable $at, int $limit): array
    {
        return \array_slice(array_values($this->events), 0, $limit);
    }
}
