<?php

declare(strict_types=1);

namespace Phil\SamlSp\Xml;

use Phil\SamlSp\Exception\InvalidMessage;

/**
 * The durations of SAML, `xs:duration`, read as a bound: a year counts 365 days and a month 28, their shortest
 * lengths, and the fraction of a second is dropped.
 */
final class Duration
{
    private const string PATTERN = '/^P(?=[\dT])(?:(\d{1,9})Y)?(?:(\d{1,9})M)?(?:(\d{1,9})D)?(?:T(?=\d)(?:(\d{1,9})H)?(?:(\d{1,9})M)?(?:(\d{1,9})(?:\.\d+)?S)?)?$/D';

    private const array SECONDS = [365 * 86_400, 28 * 86_400, 86_400, 3_600, 60, 1];

    private function __construct()
    {
    }

    public static function seconds(string $text, string $what): int
    {
        if (1 !== preg_match(self::PATTERN, $text, $parts)) {
            throw InvalidMessage::because(\sprintf('%s is not a duration.', $what));
        }

        $seconds = 0;

        foreach (self::SECONDS as $index => $length) {
            $seconds += (int) ($parts[$index + 1] ?? 0) * $length;
        }

        return $seconds;
    }
}
