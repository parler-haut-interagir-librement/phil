<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Domain\Product;

use Phil\DddBundle\Domain\Exception\InvalidValue;

/**
 * The axes of a family, on one level or two, and the values a variant or a sub-family gives the axes of its level: one
 * each, 1 to 64 characters, and no other.
 */
final class AxisValues
{
    /** The axes of a family, at most. */
    public const int MAX_AXES = 5;

    /** The characters of a value, at most. */
    public const int MAX_LENGTH = 64;

    /**
     * The axes of a family and those of its first level, each once: up to MAX_AXES names of up to 64 lowercase letters,
     * digits or "_", from a letter; the first level takes the first axes, and leaves one at least to the second.
     *
     * @param list<string> $axes
     * @param list<string> $firstLevel
     *
     * @return array{list<string>, list<string>}
     *
     * @throws InvalidValue when an axis is not named so, there are too many, or the first level is not their beginning
     */
    public static function levels(string $family, array $axes, array $firstLevel): array
    {
        $axes = array_values(array_unique($axes));
        $firstLevel = array_values(array_unique($firstLevel));

        if (\count($axes) > self::MAX_AXES) {
            throw InvalidValue::because(\sprintf('A family has up to %d axes.', self::MAX_AXES));
        }

        foreach ($axes as $axis) {
            if (1 !== preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $axis)) {
                throw InvalidValue::because(\sprintf('"%s" is not an axis name: up to 64 lowercase letters, digits or "_", starting with a letter.', $axis));
            }
        }

        if ([] !== $firstLevel && ($firstLevel !== \array_slice($axes, 0, \count($firstLevel)) || \count($firstLevel) === \count($axes))) {
            throw InvalidValue::because(\sprintf('The first level of %s takes its first axes, and leaves one at least to the second level.', $family));
        }

        return [$axes, $firstLevel];
    }

    /**
     * @param list<string>          $axes
     * @param array<string, string> $options axis → value
     *
     * @return array<string, string> axis → value, in the order of the axes
     *
     * @throws InvalidValue when an axis has no value, a blank one or a longer one, or a value names another axis
     */
    public static function checked(string $family, array $axes, array $options): array
    {
        $values = [];

        foreach ($axes as $axis) {
            $value = $options[$axis] ?? null;

            if (null === $value || '' === trim($value) || mb_strlen($value) > self::MAX_LENGTH) {
                throw InvalidValue::because(\sprintf('A variant of %s gives its axis %s a value of 1 to 64 characters, not blank.', $family, $axis));
            }

            $values[$axis] = $value;
        }

        if (\count($options) !== \count($values)) {
            throw InvalidValue::because(\sprintf('A variant of %s gives values to its axes %s only.', $family, implode(', ', $axes)));
        }

        return $values;
    }
}
