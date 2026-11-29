<?php

declare(strict_types=1);

namespace Phil\FieldLayout;

use Phil\FieldLayout\Exception\InvalidLayout;

/**
 * The shape of the names of a layout: fields, handles, tabs, field sets, prefixes and context variables.
 *
 * @internal
 */
final class Names
{
    /** A name: a letter or "_", then up to 63 letters, digits or "_". It is a variable of the conditions, without dots. */
    public const string NAME = '/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D';

    /** A prefix of an imported field set: a letter or "_", then up to 31 letters, digits or "_". */
    public const string PREFIX = '/^[A-Za-z_][A-Za-z0-9_]{0,31}$/D';

    public static function check(string $name, string $what): string
    {
        if (1 !== preg_match(self::NAME, $name)) {
            throw InvalidLayout::because(\sprintf('A %s is named by a letter or "_", then up to 63 letters, digits or "_"; "%s" is not.', $what, mb_substr($name, 0, 80)));
        }

        return $name;
    }

    public static function text(?string $text, int $max, string $what, string $handle): ?string
    {
        if (null !== $text && ('' === trim($text) || mb_strlen($text) > $max)) {
            throw InvalidLayout::because(\sprintf('The %s of "%s" is a text of 1 to %d characters, or none.', $what, $handle, $max), $handle);
        }

        return $text;
    }
}
