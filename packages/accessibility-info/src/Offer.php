<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo;

use Phil\AccessibilityInfo\Exception\InvalidAccessibilityInfo;
use Phil\AccessibilityInfo\Internal\Text;

/**
 * A support offered, whether it is always there or asked for, and how long ahead to ask.
 */
final readonly class Offer
{
    public const int NOTE = 500;

    public const int MAX_NOTICE_DAYS = 90;

    private function __construct(
        public Feature $feature,
        public Availability $availability,
        public ?string $note,
        public ?int $noticeDays,
    ) {
    }

    /**
     * @param ?string $note       where it is or how to get it, such as "Rows A and B, ask at the desk"
     * @param ?int    $noticeDays the days ahead to ask, for a support given on request only
     *
     * @throws InvalidAccessibilityInfo when the note breaks its rule, or a notice is given for what is always there
     */
    public static function of(Feature $feature, Availability $availability, ?string $note = null, ?int $noticeDays = null): self
    {
        if (null !== $noticeDays && Availability::OnRequest !== $availability) {
            throw InvalidAccessibilityInfo::because('a notice is asked only for a support given on request');
        }

        if (null !== $noticeDays && ($noticeDays < 0 || $noticeDays > self::MAX_NOTICE_DAYS)) {
            throw InvalidAccessibilityInfo::because(\sprintf('the notice is not from 0 to %d days', self::MAX_NOTICE_DAYS));
        }

        return new self($feature, $availability, null === $note ? null : Text::line($note, 'note', self::NOTE), $noticeDays);
    }
}
