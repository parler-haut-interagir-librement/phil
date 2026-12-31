<?php

declare(strict_types=1);

namespace Phil\Availability\Holidays;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Availability\Exception\AvailabilityException;
use Phil\Availability\Exception\InvalidFeed;
use Phil\Availability\Internal\Text;

/**
 * What the application knows of a feed between two reads: the holidays last read, when it was last checked and last
 * read, and its failure since, if any. A failure keeps the holidays.
 */
final readonly class FeedState
{
    /** The longest failure kept, in characters. */
    public const int MAX_FAILURE_LENGTH = 500;

    /**
     * @param list<Holiday> $holidays the last ones read
     * @param int           $failures the failures in a row
     */
    private function __construct(
        public string $feedId,
        public array $holidays,
        public ?DateTimeImmutable $checkedAt,
        public ?DateTimeImmutable $succeededAt,
        public ?string $failure,
        public int $failures,
    ) {
    }

    /**
     * The state of a feed never read.
     */
    public static function of(HolidayFeed $feed): self
    {
        return new self($feed->id, [], null, null, null, 0);
    }

    /**
     * @param list<Holiday> $holidays
     */
    public function succeeded(array $holidays, DateTimeImmutable $at): self
    {
        return new self($this->feedId, $holidays, $at, $at, null, 0);
    }

    public function failed(string $failure, DateTimeImmutable $at): self
    {
        return new self($this->feedId, $this->holidays, $at, $this->succeededAt, Text::line($failure, self::MAX_FAILURE_LENGTH), $this->failures + 1);
    }

    public function isFailing(): bool
    {
        return $this->failures > 0;
    }

    /**
     * The state as plain values, to keep as JSON.
     *
     * @return array{feed: string, holidays: list<array{key: string, name: string, day: string, days: int}>, checkedAt: ?int, succeededAt: ?int, failure: ?string, failures: int}
     */
    public function toArray(): array
    {
        return [
            'feed' => $this->feedId,
            'holidays' => array_map(static fn (Holiday $holiday): array => ['key' => $holiday->key, 'name' => $holiday->name, 'day' => $holiday->firstDay, 'days' => $holiday->days], $this->holidays),
            'checkedAt' => $this->checkedAt?->getTimestamp(),
            'succeededAt' => $this->succeededAt?->getTimestamp(),
            'failure' => $this->failure,
            'failures' => $this->failures,
        ];
    }

    /**
     * The state `toArray()` gave.
     *
     * @param array<array-key, mixed> $data
     *
     * @throws InvalidFeed when it does not hold together
     */
    public static function fromArray(array $data): self
    {
        $feedId = $data['feed'] ?? null;
        $holidays = $data['holidays'] ?? null;
        $failure = $data['failure'] ?? null;
        $failures = $data['failures'] ?? null;

        if (!\is_string($feedId) || !Text::isId($feedId) || !\is_array($holidays) || !\is_int($failures) || $failures < 0 || (null !== $failure && !\is_string($failure))) {
            throw self::unreadable();
        }

        if (\count($holidays) > HolidayCalendar::MAX_HOLIDAYS) {
            throw self::unreadable();
        }

        return new self(
            $feedId,
            array_map(self::holiday(...), array_values($holidays)),
            self::moment($data['checkedAt'] ?? null),
            self::moment($data['succeededAt'] ?? null),
            null === $failure ? null : Text::line($failure, self::MAX_FAILURE_LENGTH),
            $failures,
        );
    }

    private static function holiday(mixed $data): Holiday
    {
        $key = \is_array($data) ? $data['key'] ?? null : null;
        $name = \is_array($data) ? $data['name'] ?? null : null;
        $day = \is_array($data) ? $data['day'] ?? null : null;
        $days = \is_array($data) ? $data['days'] ?? null : null;

        if (!\is_string($key) || !\is_string($name) || !\is_string($day) || !\is_int($days)) {
            throw self::unreadable();
        }

        try {
            return new Holiday($key, $name, $day, $days);
        } catch (AvailabilityException) {
            throw self::unreadable();
        }
    }

    private static function moment(mixed $timestamp): ?DateTimeImmutable
    {
        if (null === $timestamp) {
            return null;
        }

        return \is_int($timestamp) ? new DateTimeImmutable('@'.$timestamp)->setTimezone(new DateTimeZone('UTC')) : throw self::unreadable();
    }

    private static function unreadable(): InvalidFeed
    {
        return InvalidFeed::because('The kept state of a feed cannot be read.');
    }
}
