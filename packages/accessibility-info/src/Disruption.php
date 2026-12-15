<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo;

use DateTimeImmutable;
use Phil\AccessibilityInfo\Exception\InvalidAccessibilityInfo;
use Phil\AccessibilityInfo\Internal\Text;

/**
 * A notice that an accessibility feature is out of service. CAN-ASC-5.2.1 (clause 11) asks that it give the estimated
 * duration, the alternatives and a contact for immediate help, so none of them is optional.
 */
final readonly class Disruption
{
    public const int SERVICE = 200;

    public const int TEXT = 1000;

    private function __construct(
        public string $id,
        public string $service,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $estimatedEndAt,
        public string $alternatives,
        public string $contact,
    ) {
    }

    /**
     * @param string $service      what is out of service, such as "Elevator to the second floor"
     * @param string $alternatives what to do meanwhile
     * @param string $contact      who helps right away, such as a phone number at the desk
     *
     * @throws InvalidAccessibilityInfo when a text breaks its rule, or the disruption ends before it starts
     */
    public static function of(
        string $id,
        string $service,
        DateTimeImmutable $startsAt,
        DateTimeImmutable $estimatedEndAt,
        string $alternatives,
        string $contact,
    ): self {
        if ($estimatedEndAt <= $startsAt) {
            throw InvalidAccessibilityInfo::because('a disruption ends after it starts');
        }

        return new self(
            Text::id($id, 'disruption id'),
            Text::line($service, 'disrupted service', self::SERVICE),
            $startsAt,
            $estimatedEndAt,
            Text::block($alternatives, 'alternatives', self::TEXT),
            Text::line($contact, 'disruption contact', self::TEXT),
        );
    }

    /**
     * Whether the notice still matters: the disruption is under way or announced ahead, and not yet over.
     */
    public function isCurrentAt(DateTimeImmutable $now): bool
    {
        return $now < $this->estimatedEndAt;
    }

    public function isUnderWayAt(DateTimeImmutable $now): bool
    {
        return $now >= $this->startsAt && $this->isCurrentAt($now);
    }
}
