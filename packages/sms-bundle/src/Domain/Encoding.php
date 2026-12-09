<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Domain;

/**
 * The alphabet a text travels in: GSM 03.38 when every character belongs to it, UCS-2 otherwise.
 */
enum Encoding: string
{
    case Gsm7 = 'gsm-7';
    case Ucs2 = 'ucs-2';

    /**
     * The units a lone segment holds: septets for GSM-7, UTF-16 code units for UCS-2.
     */
    public function singleSegment(): int
    {
        return match ($this) {
            self::Gsm7 => 160,
            self::Ucs2 => 70,
        };
    }

    /**
     * The units each segment of a concatenated text holds, its header taken.
     */
    public function concatenatedSegment(): int
    {
        return match ($this) {
            self::Gsm7 => 153,
            self::Ucs2 => 67,
        };
    }
}
