<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo;

use DateTimeImmutable;
use Phil\AccessibilityInfo\Exception\InvalidAccessibilityInfo;
use Phil\AccessibilityInfo\Internal\Text;

/**
 * Who reviewed the information, and when: CAN-ASC-5.2.1 (clause 13) asks that it be developed with people with
 * disabilities or the organizations that represent them.
 */
final readonly class Consultation
{
    public const int WITH = 200;

    private function __construct(
        public string $with,
        public DateTimeImmutable $on,
    ) {
    }

    /**
     * @param string $with an organization, or a description such as "Three wheelchair users from our members"
     *
     * @throws InvalidAccessibilityInfo when the text breaks its rule
     */
    public static function of(string $with, DateTimeImmutable $on): self
    {
        return new self(Text::line($with, 'consultation', self::WITH), $on);
    }
}
