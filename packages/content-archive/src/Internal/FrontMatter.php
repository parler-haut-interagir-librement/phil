<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Internal;

use DateTimeInterface;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * The fields at the top of a Markdown file, in YAML between two lines of `---`. Only the first two such lines are bounds:
 * one further down belongs to the text.
 *
 * @internal
 */
final class FrontMatter
{
    public const int MAX_BYTES = 262_144;

    private const int MAX_VALUES = 20_000;

    /**
     * No value is written on several lines, so that no line of the YAML is a bound.
     *
     * @param array<string, mixed> $fields
     */
    public static function write(array $fields): string
    {
        return Yaml::dump($fields, 4, 2, Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE);
    }

    /**
     * The YAML and the text under it, or null when the file does not start with a front matter.
     *
     * @return array{string, string}|null
     */
    public static function split(string $file): ?array
    {
        $file = str_replace(["\r\n", "\r"], "\n", str_starts_with($file, "\u{FEFF}") ? substr($file, 3) : $file);

        if (!str_starts_with($file, "---\n")) {
            return null;
        }

        // Read from the line feed that ends the first bound: it also starts the second one, under an empty front matter.
        $parts = preg_split('/\n---(?:\n+|$)/D', substr($file, 3), 2);

        return \is_array($parts) && isset($parts[1]) ? [substr($parts[0]."\n", 1), $parts[1]] : null;
    }

    /**
     * The fields, or the reason they cannot be read. A date stays the text it is written as, for the model of the kind to
     * judge it.
     *
     * @return array<array-key, mixed>|string
     */
    public static function read(string $yaml): array|string
    {
        if (\strlen($yaml) > self::MAX_BYTES) {
            return \sprintf('The front matter is longer than %d bytes.', self::MAX_BYTES);
        }

        // An unquoted date is an instant in YAML, and 2026-02-31 the 3rd of March. A key at the start of a line is never
        // inside a longer text.
        $yaml = preg_replace('/^([A-Za-z_][A-Za-z0-9_.-]*:[ \t]+)(\d{4}-\d{1,2}-\d{1,2}(?:[Tt \t]\d[^\'"#\n]*?)?)([ \t]*(?:#.*)?)$/m', "$1'$2'$3", $yaml) ?? $yaml;

        try {
            $fields = Yaml::parse($yaml, Yaml::PARSE_DATETIME | Yaml::PARSE_EXCEPTION_ON_ALIAS | Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
        } catch (ParseException $parseException) {
            return $parseException->getMessage();
        }

        if (!\is_array($fields)) {
            return 'The front matter is not a list of fields.';
        }

        $values = 0;
        array_walk_recursive($fields, static function (mixed &$value) use (&$values): void {
            ++$values;

            if ($value instanceof DateTimeInterface) {
                $value = $value->format('00:00:00' === $value->format('H:i:s') ? 'Y-m-d' : \DATE_ATOM);
            }
        });

        return $values > self::MAX_VALUES ? \sprintf('The front matter holds more than %d values.', self::MAX_VALUES) : $fields;
    }
}
