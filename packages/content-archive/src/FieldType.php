<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

use DateTimeImmutable;

/**
 * What a field of the metadata holds.
 */
enum FieldType: string
{
    case Text = 'text';

    case Integer = 'integer';

    /** An integer or a finite float. */
    case Number = 'number';

    case Boolean = 'boolean';

    /** A day, `2026-12-23`. */
    case Date = 'date';

    /** An instant with its offset, `2026-12-23T09:30:00-05:00` or `2026-12-23T14:30:00Z`. */
    case DateTime = 'datetime';

    /** A list of texts, such as tags. */
    case TextList = 'text-list';

    /** Any value an item carries. */
    case Any = 'any';

    public function accepts(mixed $value): bool
    {
        return match ($this) {
            self::Text => \is_string($value),
            self::Integer => \is_int($value),
            self::Number => \is_int($value) || (\is_float($value) && is_finite($value)),
            self::Boolean => \is_bool($value),
            self::Date => \is_string($value) && self::isDate($value),
            self::DateTime => \is_string($value) && self::isInstant($value),
            self::TextList => \is_array($value) && array_is_list($value) && array_all($value, \is_string(...)),
            self::Any => true,
        };
    }

    private static function isDate(string $value): bool
    {
        return 1 === preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $match)
            && checkdate((int) $match[2], (int) $match[3], (int) $match[1]);
    }

    private static function isInstant(string $value): bool
    {
        if (1 !== preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}:\d{2})(?:\.\d{1,6})?(Z|[+-](?:0\d|1[0-4]):[0-5]\d)$/D', $value, $match)) {
            return false;
        }

        $time = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $match[1].' '.$match[2]);

        return false !== $time && $match[1].' '.$match[2] === $time->format('Y-m-d H:i:s');
    }
}
