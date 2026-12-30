<?php

declare(strict_types=1);

namespace Phil\DoctrineBehaviours;

use DateInterval;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * How long after its publication a text may be corrected without keeping the former one: a slip caught at once leaves
 * no version. The application decides what else ends it, an answer already given for one.
 */
final readonly class CorrectionWindow
{
    public const int DEFAULT_SECONDS = 300;

    public const int MAX_SECONDS = 86_400;

    /**
     * @param int $seconds 0 keeps every former text
     */
    public function __construct(
        private int $seconds = self::DEFAULT_SECONDS,
    ) {
        if ($seconds < 0 || $seconds > self::MAX_SECONDS) {
            throw new InvalidArgumentException(\sprintf('A correction window lasts 0 to %d seconds, not %d.', self::MAX_SECONDS, $seconds));
        }
    }

    public function covers(DateTimeImmutable $publishedAt, DateTimeImmutable $now): bool
    {
        return $now < $publishedAt->add(new DateInterval(\sprintf('PT%dS', $this->seconds)));
    }
}
