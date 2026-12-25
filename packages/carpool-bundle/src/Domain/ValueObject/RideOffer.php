<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Enum\RideFeature;
use Phil\CarpoolBundle\Domain\Exception\InputRefused;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Domain\Text;
use Phil\Money\Money;

/**
 * What a driver says of a ride. Everyone who takes part in the event reads it, the meeting point excepted: only the
 * passengers accepted do.
 */
final readonly class RideOffer
{
    public const int MAX_SEATS = 50;

    /** The longest ride, in kilometres. */
    public const int MAX_DISTANCE = 10000;

    public const int MAX_MEETING_POINT = 500;

    public string $meetingPoint;

    /** @var list<RideFeature> in the order of the list, each once */
    public array $features;

    /**
     * @param Area              $area         the neighbourhood the ride leaves from, or takes back to
     * @param string            $meetingPoint where exactly to meet, and what the passengers need to know
     * @param int               $kilometers   the length of the ride one way, by road
     * @param Money             $contribution what each seat is asked for, zero for nothing
     * @param list<RideFeature> $features
     *
     * @throws InputRefused
     */
    public function __construct(
        public DateTimeImmutable $departsAt,
        public Area $area,
        string $meetingPoint,
        public int $seats,
        public int $kilometers,
        public Money $contribution,
        array $features = [],
    ) {
        if ($seats < 1 || $seats > self::MAX_SEATS) {
            throw InputRefused::because(Refusal::Seats, ['%max%' => self::MAX_SEATS]);
        }

        if ($kilometers < 1 || $kilometers > self::MAX_DISTANCE) {
            throw InputRefused::because(Refusal::Distance, ['%max%' => self::MAX_DISTANCE]);
        }

        if ($contribution->isNegative()) {
            throw InputRefused::because(Refusal::Amount);
        }

        $this->meetingPoint = Text::text($meetingPoint, self::MAX_MEETING_POINT);
        $this->features = array_values(array_filter(RideFeature::cases(), static fn (RideFeature $feature): bool => \in_array($feature, $features, true)));
    }
}
