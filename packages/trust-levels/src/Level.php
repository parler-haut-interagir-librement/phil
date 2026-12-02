<?php

declare(strict_types=1);

namespace Phil\TrustLevels;

use DateInterval;
use DateTimeImmutable;
use Phil\TrustLevels\Exception\InvalidTrustLadder;

/**
 * One rung of the ladder: what reaches it, what keeps it, and how long a member keeps it once that is no longer met.
 *
 * The requirements to keep a level default to those to reach it; lower ones leave a margin, so that a member near a
 * threshold does not lose and regain the level from one evaluation to the next. A manual level is never reached by
 * activity: it is granted by hand, and held as long as the grant lasts.
 */
final readonly class Level
{
    public const int MAX_REQUIREMENTS = 16;

    public string $name;

    /** @var list<Requirement> */
    public array $requires;

    /** @var list<Requirement> */
    public array $keeps;

    /**
     * @param list<Requirement>      $requires What reaches the level
     * @param list<Requirement>|null $keeps    What keeps it; the requirements to reach it when null
     * @param DateInterval|null      $grace    How long it is kept once no longer met; the ladder's grace when null
     */
    public function __construct(
        string $name,
        array $requires = [],
        ?array $keeps = null,
        public bool $manual = false,
        public ?DateInterval $grace = null,
    ) {
        $this->name = Identifier::ladderName($name);
        $keeps ??= $requires;

        if (\count($requires) > self::MAX_REQUIREMENTS || \count($keeps) > self::MAX_REQUIREMENTS) {
            throw InvalidTrustLadder::because(\sprintf('The level "%s" lists at most %d requirements to reach it and %d to keep it.', $name, self::MAX_REQUIREMENTS, self::MAX_REQUIREMENTS));
        }

        if ($manual && ([] !== $requires || [] !== $keeps || $grace instanceof DateInterval)) {
            throw InvalidTrustLadder::because(\sprintf('The level "%s" is granted by hand: it has no requirements and no grace.', $name));
        }

        $this->requires = $requires;
        $this->keeps = $keeps;
    }

    public function isReachedBy(Activity $activity, DateTimeImmutable $now): bool
    {
        return $this->allMet($this->requires, $activity, $now);
    }

    public function isKeptBy(Activity $activity, DateTimeImmutable $now): bool
    {
        return $this->allMet($this->keeps, $activity, $now);
    }

    /**
     * @param list<Requirement> $requirements
     */
    private function allMet(array $requirements, Activity $activity, DateTimeImmutable $now): bool
    {
        return array_all($requirements, static fn (Requirement $requirement): bool => $requirement->isMetBy($activity, $now));
    }
}
