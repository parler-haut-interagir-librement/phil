<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain\ValueObject;

use Phil\LodgingBundle\Domain\BedKind;
use Phil\LodgingBundle\Domain\Exception\InvalidLodging;
use Phil\LodgingBundle\Domain\Identifier;
use Phil\LodgingBundle\Domain\LodgingNeed;
use Phil\Reservation\Bookable;

/**
 * A bed of a room, the unit a guest is given: a phil/reservation resource that sleeps one, or two in a double bed.
 */
final readonly class Bed
{
    /** @var non-empty-string */
    public string $id;

    /**
     * @throws InvalidLodging
     */
    public function __construct(
        string $id,
        public BedKind $kind = BedKind::Single,
    ) {
        $this->id = Identifier::check($id, 'bed');
    }

    /**
     * Whether a guest with these needs may sleep in it: an upper bunk is refused to one who cannot climb.
     *
     * @param list<LodgingNeed> $needs
     */
    public function suits(array $needs): bool
    {
        return BedKind::UpperBunk !== $this->kind || !\in_array(LodgingNeed::NoUpperBunk, $needs, true);
    }

    /**
     * The bed as a resource of phil/reservation: open every night, holding as many as it sleeps.
     */
    public function bookable(): Bookable
    {
        return new Bookable(capacity: $this->kind->sleeps());
    }
}
