<?php

declare(strict_types=1);

namespace Phil\ErrorTracking\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\ErrorTracking\Contract\ErrorStore;
use Phil\ErrorTracking\ErrorEvent;
use Phil\ErrorTracking\ErrorGroup;

final class MemoryStore implements ErrorStore
{
    /**
     * @var array<string, ErrorGroup>
     */
    public array $groups = [];

    /**
     * @var array<string, list<ErrorEvent>>
     */
    public array $events = [];

    /** What another process does once, right after a group is read. */
    public ?Closure $meanwhile = null;

    #[Override]
    public function find(string $fingerprint): ?ErrorGroup
    {
        $group = $this->groups[$fingerprint] ?? null;
        $meanwhile = $this->meanwhile;
        $this->meanwhile = null;

        if ($meanwhile instanceof Closure) {
            $meanwhile();
        }

        return $group;
    }

    #[Override]
    public function save(ErrorGroup $group, ?ErrorEvent $event = null): void
    {
        $this->groups[$group->fingerprint] = $group;

        if ($event instanceof ErrorEvent) {
            $this->events[$group->fingerprint][] = $event;
        }
    }

    #[Override]
    public function addEvent(ErrorGroup $group, ErrorEvent $event): bool
    {
        $kept = $this->groups[$group->fingerprint];
        $next = $kept->seen($event);
        $this->save($next, $event);

        return $next->status !== $kept->status;
    }

    #[Override]
    public function saveStatus(ErrorGroup $group): void
    {
        $this->groups[$group->fingerprint] = $group;
    }
}
