<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Phil\ClassifiedsBundle\Domain\Exception\AdProblem;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidAd;

/**
 * What is sold changes hands at an event: which one, and when the author is there. The name of the event is kept as it
 * was, so that the ad stays readable once the event is gone from the calendar.
 */
final readonly class EventHandover
{
    public const int MAX_HOURS = 12;

    /**
     * @param non-empty-list<Hours> $hours
     */
    private function __construct(
        public string $eventId,
        public string $eventName,
        public DateTimeZone $timeZone,
        public array $hours,
    ) {
    }

    /**
     * @param list<Hours> $hours in any order; they are kept by their start, to the second
     *
     * @throws InvalidAd when there are none, too many, or one is empty, outside the event or over another
     */
    public static function at(HandoverEvent $event, array $hours): self
    {
        if ([] === $hours || \count($hours) > self::MAX_HOURS) {
            throw InvalidAd::because(AdProblem::InvalidHours, \sprintf('An author gives 1 to %d stretches of time at the event.', self::MAX_HOURS));
        }

        $hours = array_map(static fn (Hours $stretch): Hours => new Hours(self::toTheSecond($stretch->from), self::toTheSecond($stretch->to)), $hours);
        usort($hours, static fn (Hours $one, Hours $other): int => $one->from <=> $other->from);
        $free = self::toTheSecond($event->startsAt);

        foreach ($hours as $stretch) {
            if ($stretch->from < $free || $stretch->to <= $stretch->from || $stretch->to > $event->endsAt) {
                throw InvalidAd::because(AdProblem::InvalidHours, 'Each stretch of time ends after it starts, lies within the event, and overlaps no other.');
            }

            $free = $stretch->to;
        }

        return new self($event->id, $event->name, $event->timeZone, $hours);
    }

    /**
     * Whether the author has left the event for good.
     */
    public function isOver(DateTimeImmutable $at): bool
    {
        return array_all($this->hours, static fn (Hours $stretch): bool => $stretch->to <= $at);
    }

    /**
     * @return array{id: string, name: string, zone: string, hours: non-empty-list<array{string, string}>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->eventId,
            'name' => $this->eventName,
            'zone' => $this->timeZone->getName(),
            'hours' => array_map(static fn (Hours $stretch): array => [self::text($stretch->from), self::text($stretch->to)], $this->hours),
        ];
    }

    /**
     * Rebuilds what {@see self::toArray()} wrote.
     *
     * @param array{id: string, name: string, zone: string, hours: non-empty-list<array{string, string}>} $stored
     */
    public static function fromArray(array $stored): self
    {
        $zone = new DateTimeZone($stored['zone']);

        return new self(
            $stored['id'],
            $stored['name'],
            $zone,
            array_map(static fn (array $stretch): Hours => new Hours(
                new DateTimeImmutable($stretch[0])->setTimezone($zone),
                new DateTimeImmutable($stretch[1])->setTimezone($zone),
            ), $stored['hours']),
        );
    }

    private static function text(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM);
    }

    private static function toTheSecond(DateTimeImmutable $instant): DateTimeImmutable
    {
        return $instant->setTimestamp($instant->getTimestamp());
    }
}
