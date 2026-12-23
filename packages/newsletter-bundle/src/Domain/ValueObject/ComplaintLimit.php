<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Domain\ValueObject;

use Phil\NewsletterBundle\Domain\Exception\InvalidNewsletterValue;

/**
 * The share of its recent messages, in percent, a sender profile may see reported as spam and still start a campaign:
 * read over the send runs started in the last `days`, once they sent at least `minimum` messages.
 */
final readonly class ComplaintLimit
{
    /**
     * @throws InvalidNewsletterValue when the rate is not between 0 and 100, or the minimum or the days are not positive
     */
    public function __construct(
        public float $rate = 0.3,
        public int $minimum = 100,
        public int $days = 30,
    ) {
        if ($rate < 0.0 || $rate > 100.0) {
            throw InvalidNewsletterValue::because('The complaint rate of a sender profile is a percentage, from 0 to 100.');
        }

        if ($minimum < 1 || $days < 1) {
            throw InvalidNewsletterValue::because('The minimum and the days of a complaint limit are positive.');
        }
    }

    public function isExceeded(int $sent, int $complained): bool
    {
        return $sent >= $this->minimum && $complained * 100 > $this->rate * $sent;
    }
}
