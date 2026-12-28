<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Application\Contract\CalendarAccess;

/**
 * The rights a test gives.
 */
final class Access implements CalendarAccess
{
    public bool $view = true;

    public bool $plan = true;

    public bool $publish = true;

    public ?string $person = 'ada';

    /** @var (Closure(): void)|null what another person does while the rights on an item are read */
    public ?Closure $meanwhile = null;

    /** @var list<string> the accounts that no longer see the calendar */
    public array $closed = [];

    /** @var (Closure(PlannedItem): bool)|null which items this person plans, as a voter would say */
    public ?Closure $plans = null;

    /** @var (Closure(PlannedItem): bool)|null which items this person publishes */
    public ?Closure $publishes = null;

    /** @var list<string> the titles of the items this person may neither plan nor publish */
    public array $reserved = [];

    #[Override]
    public function mayView(): bool
    {
        return $this->view;
    }

    #[Override]
    public function mayPlan(?PlannedItem $item = null): bool
    {
        if ($item instanceof PlannedItem && $this->meanwhile instanceof Closure) {
            ($this->meanwhile)();
        }

        return $this->plan && !\in_array($item?->title, $this->reserved, true) && (!$item instanceof PlannedItem || !$this->plans instanceof Closure || ($this->plans)($item));
    }

    #[Override]
    public function mayPublish(PlannedItem $item): bool
    {
        return $this->publish && !\in_array($item->title, $this->reserved, true) && (!$this->publishes instanceof Closure || ($this->publishes)($item));
    }

    #[Override]
    public function mayFollow(string $person): bool
    {
        return !\in_array($person, $this->closed, true);
    }

    #[Override]
    public function person(): ?string
    {
        return $this->person;
    }
}
