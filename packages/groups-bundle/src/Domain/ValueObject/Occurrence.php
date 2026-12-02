<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\ValueObject;

use DateTimeImmutable;
use DateTimeZone;
use Phil\GroupsBundle\Domain\Exception\InvalidGroup;

/**
 * One occurrence of a meeting: when it starts and ends, in the time zone of the meeting, and its key — its start in
 * UTC — under which its attendance is kept.
 */
final readonly class Occurrence
{
    private const string KEY = 'Y-m-d\TH:i:s\Z';

    public string $key;

    public function __construct(
        public string $meetingId,
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
    ) {
        $this->key = self::keyOf($start);
    }

    /** The key of an occurrence that starts then. */
    public static function keyOf(DateTimeImmutable $start): string
    {
        return $start->setTimezone(new DateTimeZone('UTC'))->format(self::KEY);
    }

    /**
     * A key read from outside, checked: `2026-12-09T00:00:00Z`, a real instant.
     */
    public static function checkKey(string $key): string
    {
        $start = DateTimeImmutable::createFromFormat('!'.self::KEY, $key, new DateTimeZone('UTC'));

        if (false === $start || $start->format(self::KEY) !== $key) {
            throw InvalidGroup::because(\sprintf('An occurrence is its start in UTC, as "2026-12-09T00:00:00Z"; "%s" is not.', mb_scrub(mb_substr($key, 0, 40))));
        }

        return $key;
    }
}
