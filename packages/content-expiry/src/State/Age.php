<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\State;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * An age in its largest whole unit: 3 years, 5 months or 12 days.
 */
final readonly class Age
{
    private function __construct(
        public string $unit,
        public int $count,
    ) {
    }

    public static function between(DateTimeInterface $from, DateTimeInterface $to): self
    {
        $utc = new DateTimeZone('UTC');
        $from = DateTimeImmutable::createFromInterface($from)->setTimezone($utc);
        $to = DateTimeImmutable::createFromInterface($to)->setTimezone($utc);

        // A clock behind the one that published gives no age below zero.
        if ($to <= $from) {
            return new self('day', 0);
        }

        $elapsed = $from->diff($to);

        return match (true) {
            $elapsed->y > 0 => new self('year', $elapsed->y),
            $elapsed->m > 0 => new self('month', $elapsed->m),
            default => new self('day', $elapsed->d),
        };
    }

    public function translationKey(): string
    {
        return 'age.'.$this->unit;
    }
}
