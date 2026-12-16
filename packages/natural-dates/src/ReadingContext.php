<?php

declare(strict_types=1);

namespace Phil\NaturalDates;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * What a reading depends on, always given: "next Thursday" depends on when and where it was typed, and in which
 * language.
 */
final readonly class ReadingContext
{
    /** The reference moment, in the timezone of the reading. */
    public DateTimeImmutable $reference;

    /**
     * @param string $language a BCP 47 tag, such as "fr-CA"
     */
    public function __construct(
        DateTimeInterface $reference,
        public DateTimeZone $timezone,
        public string $language,
        public Preference $preference = Preference::Future,
    ) {
        $this->reference = DateTimeImmutable::createFromInterface($reference)->setTimezone($timezone);
    }

    public function at(DateTimeImmutable $reference, Preference $preference): self
    {
        return new self($reference, $this->timezone, $this->language, $preference);
    }
}
