<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Application;

use Phil\Spaces\Identifier;
use Phil\SpacesBundle\Application\Contract\SpaceKindInterface;
use Phil\SpacesBundle\Application\Exception\DuplicateSpaceKind;

/**
 * The kinds of space the application describes, by name.
 */
final readonly class SpaceKinds
{
    /** @var array<string, SpaceKindInterface> */
    private array $kinds;

    /**
     * @param iterable<SpaceKindInterface> $kinds
     */
    public function __construct(iterable $kinds)
    {
        $byName = [];

        foreach ($kinds as $kind) {
            $name = Identifier::name($kind->name(), 'kind of space');

            if (isset($byName[$name])) {
                throw DuplicateSpaceKind::named($name);
            }

            $byName[$name] = $kind;
        }

        $this->kinds = $byName;
    }

    public function find(string $name): ?SpaceKindInterface
    {
        return $this->kinds[$name] ?? null;
    }
}
