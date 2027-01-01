<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Application\Editing;

/**
 * The fields of an editing form that say something else than the draft it showed.
 *
 * The form shows the draft merged from the row its locales share and the row of its locale, and sends every field back.
 * Written as they come, the values nobody touched would be copied from the shared row onto the locale, which would stop
 * following it.
 *
 * @internal
 */
final readonly class ChangedFields
{
    /**
     * @param array<string, mixed> $submitted
     * @param array<string, mixed> $draft     the draft the form showed, normalized; empty without one
     *
     * @return array<string, mixed>
     */
    public static function of(array $submitted, array $draft): array
    {
        $changed = array_filter(
            $submitted,
            static fn (mixed $value, string $field): bool => !\array_key_exists($field, $draft) || self::shown($value) !== self::shown($draft[$field]),
            \ARRAY_FILTER_USE_BOTH,
        );

        // A source is compiled in the format given with it, and a format given alone is ignored.
        if ([] !== array_intersect_key($changed, ['bodySource' => true, 'bodyFormat' => true])) {
            $changed += array_intersect_key($submitted, ['bodySource' => true, 'bodyFormat' => true]);
        }

        return $changed;
    }

    /**
     * A text as a `<textarea>` gives it back: HTML drops the line break it starts with, and a browser sends CRLF.
     */
    private static function shown(mixed $value): mixed
    {
        if (!\is_string($value)) {
            return $value;
        }

        $value = str_replace(["\r\n", "\r"], "\n", $value);

        return str_starts_with($value, "\n") ? substr($value, 1) : $value;
    }
}
