<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain\ValueObject;

use Phil\LodgingBundle\Domain\Exception\InvalidLodging;
use Phil\LodgingBundle\Domain\LodgingNeed;

/**
 * What the organiser asks guests, and nothing more: the needs the lodging can act on and how many roommates a guest
 * may name. A stay that carries anything else is refused rather than kept (Loi 25, art. 5: only what is necessary).
 * By default nothing sensitive is asked: each need is listed on purpose.
 */
final readonly class IntakePolicy
{
    /** @var list<LodgingNeed> */
    public array $needs;

    /**
     * @param list<LodgingNeed> $needs     the needs the form asks
     * @param int               $roommates how many guests a stay may ask to room with; 0 asks for none
     *
     * @throws InvalidLodging
     */
    public function __construct(array $needs = [], public int $roommates = 3)
    {
        if ($roommates < 0 || $roommates > Stay::MAX_ROOMMATES) {
            throw InvalidLodging::because(\sprintf('A guest may name 0 to %d roommates.', Stay::MAX_ROOMMATES));
        }

        $this->needs = LodgingNeed::sorted($needs);
    }

    /**
     * @throws InvalidLodging when the stay carries a need not asked or more roommates than allowed
     */
    public function check(Stay $stay): void
    {
        $extra = array_udiff($stay->needs, $this->needs, static fn (LodgingNeed $a, LodgingNeed $b): int => strcmp($a->value, $b->value));

        if ([] !== $extra) {
            throw InvalidLodging::because(\sprintf('The lodging does not ask for "%s".', reset($extra)->value));
        }

        if (\count($stay->roommates) > $this->roommates) {
            throw InvalidLodging::because(\sprintf('A guest names at most %d roommates.', $this->roommates));
        }
    }
}
