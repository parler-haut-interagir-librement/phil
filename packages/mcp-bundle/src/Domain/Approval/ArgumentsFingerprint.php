<?php

declare(strict_types=1);

namespace Phil\McpBundle\Domain\Approval;

/**
 * The arguments of a call, reduced to what an approval is tied to: the same values in any key order give the same
 * fingerprint, any other value another one.
 */
final readonly class ArgumentsFingerprint
{
    private function __construct()
    {
    }

    /**
     * @param array<array-key, mixed> $arguments
     */
    public static function of(array $arguments): string
    {
        return hash('sha256', json_encode(self::canonical($arguments), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION));
    }

    private static function canonical(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }

        if (!array_is_list($value)) {
            ksort($value, \SORT_STRING);
        }

        return array_map(self::canonical(...), $value);
    }
}
