<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Application;

use Phil\MenuBuilderUi\Domain\ValueObject\Destination;

/**
 * The destinations an editor may choose from, and whether a search would find others.
 */
final readonly class DestinationChoices
{
    /**
     * @param list<Destination> $destinations
     */
    public function __construct(
        public array $destinations,
        public bool $hasMore = false,
    ) {
    }

    /**
     * The destinations under the title of their group, those without one first under an empty title.
     *
     * @return array<string, list<Destination>>
     */
    public function byGroup(): array
    {
        $groups = ['' => []];

        foreach ($this->destinations as $destination) {
            $groups[$destination->group ?? ''][] = $destination;
        }

        return array_filter($groups, static fn (array $group): bool => [] !== $group);
    }

    public function has(string $id): bool
    {
        return array_any($this->destinations, static fn (Destination $destination): bool => $destination->id === $id);
    }
}
