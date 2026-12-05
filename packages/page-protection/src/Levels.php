<?php

declare(strict_types=1);

namespace Phil\PageProtection;

use Phil\PageProtection\Exception\InvalidLevels;

/**
 * The catalogue of levels, from the least strict to the strictest: their order alone ranks them, never a number. A
 * level that left the catalogue is stricter than every other, so that a protection kept at it refuses everyone until a
 * person of the strictest level changes or lifts it.
 */
final readonly class Levels
{
    public const int MAX_LEVELS = 32;

    /** @var array<string, int> the rank of each level, by name */
    private array $ranks;

    /** @var array<string, Level> */
    private array $levels;

    /**
     * @throws InvalidLevels when there are no levels, more than 32, or two share a name
     */
    public function __construct(Level ...$levels)
    {
        if ([] === $levels || \count($levels) > self::MAX_LEVELS) {
            throw InvalidLevels::because(\sprintf('a catalogue holds between 1 and %d levels', self::MAX_LEVELS));
        }

        $ranks = [];
        $byName = [];

        foreach (array_values($levels) as $rank => $level) {
            if (isset($byName[$level->name])) {
                throw InvalidLevels::because(\sprintf('the level "%s" is given twice', $level->name));
            }

            $ranks[$level->name] = $rank;
            $byName[$level->name] = $level;
        }

        $this->ranks = $ranks;
        $this->levels = $byName;
    }

    public function has(string $name): bool
    {
        return isset($this->levels[$name]);
    }

    public function get(string $name): ?Level
    {
        return $this->levels[$name] ?? null;
    }

    /**
     * The strictest level of the catalogue, its last one.
     */
    public function strictest(): Level
    {
        return array_last($this->levels);
    }

    /**
     * The rank of a level, from 0 for the least strict; a level outside the catalogue ranks above every other.
     */
    public function rank(string $name): int
    {
        return $this->ranks[$name] ?? \count($this->ranks);
    }

    /**
     * The names of the levels, from the least strict to the strictest.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->levels);
    }
}
