<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ClassifiedsBundle\Domain\Exception\AdProblem;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidAd;

/**
 * An event of the site where things may change hands: a convention, a games day, a swap meet.
 */
final readonly class HandoverEvent
{
    public const int NAME_LENGTH = 200;

    /** The identifier is a value of a criterion of phil/listings. */
    private const string ID = '/^[A-Za-z0-9][A-Za-z0-9._:-]{0,63}$/D';

    private function __construct(
        public string $id,
        public string $name,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public DateTimeZone $timeZone,
    ) {
    }

    /**
     * @param string $id 1 to 64 ASCII letters, digits, ".", "_", ":" or "-", starting with a letter or a digit
     *
     * @throws InvalidAd
     */
    public static function of(string $id, string $name, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt, DateTimeZone $timeZone): self
    {
        $name = PlainText::line($name, 1, self::NAME_LENGTH);

        if (null === $name || !self::isId($id) || $endsAt <= $startsAt) {
            throw InvalidAd::because(AdProblem::UnknownEvent, \sprintf('An event has an identifier of 1 to 64 ASCII characters, a name of 1 to %d characters, and ends after it starts.', self::NAME_LENGTH));
        }

        return new self($id, $name, $startsAt, $endsAt, $timeZone);
    }

    public static function isId(string $id): bool
    {
        return 1 === preg_match(self::ID, $id);
    }
}
