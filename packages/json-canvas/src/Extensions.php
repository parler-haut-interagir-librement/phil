<?php

declare(strict_types=1);

namespace Phil\JsonCanvas;

use Phil\JsonCanvas\Exception\InvalidCanvas;

/**
 * The fields a canvas, a node or an edge carries beyond the format: kept as read, and written back.
 *
 * @internal
 */
final class Extensions
{
    /**
     * An application's own field names carry a prefix, such as `mind-map:folded`, so that they never meet a field a
     * later version of the format adds, and other applications pass them over.
     */
    private const string PREFIXED = '/^[a-z][a-z0-9-]*:[A-Za-z0-9_.-]+$/D';

    /**
     * @param array<int|string, mixed> $extra
     * @param list<string>             $known
     *
     * @throws InvalidCanvas when a field of the format is among them
     */
    public static function check(array $extra, array $known): void
    {
        foreach ($known as $field) {
            if (\array_key_exists($field, $extra)) {
                throw InvalidCanvas::at($field, 'a field of the format is not an extension');
            }
        }
    }

    /**
     * @throws InvalidCanvas when the name has no prefix
     */
    public static function name(string $name): string
    {
        return 1 === preg_match(self::PREFIXED, $name)
            ? $name
            : throw InvalidCanvas::at($name, 'an extension field is named with a prefix, such as "mind-map:folded"');
    }
}
