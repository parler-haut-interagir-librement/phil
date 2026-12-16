<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain\ValueObject;

use Phil\LodgingBundle\Domain\Exception\InvalidLodging;
use Phil\LodgingBundle\Domain\Identifier;
use Phil\LodgingBundle\Domain\LodgingNeed;

/**
 * A guest's lodging request for an event: their nights, the needs they declared, the guests they would room with and
 * the rooms they would rather have. Nothing else: no name, no reason for a need, no free text.
 */
final readonly class Stay
{
    public const int MAX_ROOMMATES = 10;

    public const int MAX_PREFERENCES = 20;

    /** @var non-empty-string */
    public string $event;

    /** @var non-empty-string */
    public string $guest;

    /** @var list<LodgingNeed> in their declared order, each once */
    public array $needs;

    /** @var list<non-empty-string> the guests asked for, in the order given */
    public array $roommates;

    /** @var list<non-empty-string> room identifiers, the most wanted first */
    public array $preferences;

    /**
     * @param list<LodgingNeed> $needs
     * @param list<string>      $roommates
     * @param list<string>      $preferences
     *
     * @throws InvalidLodging
     */
    public function __construct(
        string $event,
        string $guest,
        public StayDates $dates,
        array $needs = [],
        array $roommates = [],
        array $preferences = [],
    ) {
        $this->event = Identifier::check($event, 'event');
        $this->guest = Identifier::check($guest, 'guest');
        $this->needs = LodgingNeed::sorted($needs);
        $this->roommates = $this->identifiers($roommates, 'guest', self::MAX_ROOMMATES, 'roommates');
        $this->preferences = $this->identifiers($preferences, 'room', self::MAX_PREFERENCES, 'preferred rooms');

        if (\in_array($this->guest, $this->roommates, true)) {
            throw InvalidLodging::because('A guest does not ask to room with themselves.');
        }
    }

    public function asked(string $guest): bool
    {
        return \in_array($guest, $this->roommates, true);
    }

    /**
     * The rank of a room among the preferences, from 1, or null when the guest did not name it.
     *
     * @return positive-int|null
     */
    public function rankOf(string $room): ?int
    {
        $index = array_search($room, $this->preferences, true);

        return false === $index ? null : $index + 1;
    }

    /**
     * @param list<string> $values
     *
     * @return list<non-empty-string>
     */
    private function identifiers(array $values, string $what, int $limit, string $plural): array
    {
        if (\count($values) > $limit) {
            throw InvalidLodging::because(\sprintf('A stay names at most %d %s.', $limit, $plural));
        }

        $checked = array_map(static fn (string $value): string => Identifier::check($value, $what), $values);

        if (\count(array_unique($checked)) !== \count($checked)) {
            throw InvalidLodging::because(\sprintf('A stay names one of its %s twice.', $plural));
        }

        return $checked;
    }
}
