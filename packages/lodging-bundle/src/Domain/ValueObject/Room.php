<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain\ValueObject;

use Phil\LodgingBundle\Domain\Exception\InvalidLodging;
use Phil\LodgingBundle\Domain\Identifier;
use Phil\LodgingBundle\Domain\LodgingNeed;
use Phil\LodgingBundle\Domain\RoomFeature;

/**
 * A room of the event's lodging — a hotel room, a cabin, a dormitory — with its beds and what it offers.
 */
final readonly class Room
{
    public const int MAX_BEDS = 64;

    public const int MAX_LABEL_LENGTH = 100;

    /** @var non-empty-string */
    public string $id;

    /** @var non-empty-list<Bed> in the order given */
    public array $beds;

    /** @var list<RoomFeature> in their declared order, each once */
    public array $features;

    /**
     * @param list<Bed>         $beds
     * @param list<RoomFeature> $features
     *
     * @throws InvalidLodging
     */
    public function __construct(
        string $id,
        public string $label,
        array $beds,
        array $features = [],
    ) {
        $this->id = Identifier::check($id, 'room');

        if ('' === trim($label) || !mb_check_encoding($label, 'UTF-8') || mb_strlen($label) > self::MAX_LABEL_LENGTH || 1 === preg_match('/[\x00-\x1F\x7F]/', $label)) {
            throw InvalidLodging::because(\sprintf('A room label is 1 to %d characters on one line.', self::MAX_LABEL_LENGTH));
        }

        if ([] === $beds || \count($beds) > self::MAX_BEDS) {
            throw InvalidLodging::because(\sprintf('A room has 1 to %d beds.', self::MAX_BEDS));
        }

        $ids = array_map(static fn (Bed $bed): string => $bed->id, $beds);

        if (\count(array_unique($ids)) !== \count($ids)) {
            throw InvalidLodging::because(\sprintf('Room "%s" names a bed twice.', $id));
        }

        $this->beds = $beds;
        $this->features = array_values(array_filter(RoomFeature::cases(), static fn (RoomFeature $feature): bool => \in_array($feature, $features, true)));
    }

    public function bed(string $id): ?Bed
    {
        return array_find($this->beds, static fn (Bed $bed): bool => $bed->id === $id);
    }

    /**
     * Whether the room offers every feature the needs ask for; the beds are not looked at.
     *
     * @param list<LodgingNeed> $needs
     */
    public function offers(array $needs): bool
    {
        foreach ($needs as $need) {
            $feature = $need->feature();

            if (null !== $feature && !\in_array($feature, $this->features, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the room offers every feature the needs ask for, and a bed for a guest who cannot climb.
     *
     * @param list<LodgingNeed> $needs
     */
    public function meets(array $needs): bool
    {
        return $this->offers($needs) && array_any($this->beds, static fn (Bed $bed): bool => $bed->suits($needs));
    }
}
