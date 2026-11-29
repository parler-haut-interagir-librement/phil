<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A named rule refused before it is stored: its name, its scope or its label breaks the form the store keeps. The
 * message shows a refused value only once it is cut short and stripped of control characters.
 */
final class InvalidNamedRule extends InvalidArgumentException implements RulesBundleExceptionInterface
{
    public static function name(string $name): self
    {
        return new self(\sprintf('"%s" is not a rule name: a lowercase letter or digit, then lowercase letters, digits, ".", "_", ":", "/" or "-", 128 bytes at most.', self::shown($name)));
    }

    public static function scope(string $scope): self
    {
        return new self(\sprintf('"%s" is not a scope: lowercase words of letters and digits joined by ".", "_" or "-", 64 bytes at most.', self::shown($scope)));
    }

    public static function label(): self
    {
        return new self('A rule label is UTF-8 text without control characters, 255 bytes at most.');
    }

    /**
     * A value as a message may show it: 40 bytes at most, without control characters.
     */
    public static function shown(string $value): string
    {
        $value = (string) preg_replace('/[\x00-\x1F\x7F]/', '?', $value);

        return \strlen($value) > 40 ? substr($value, 0, 40).'…' : $value;
    }
}
