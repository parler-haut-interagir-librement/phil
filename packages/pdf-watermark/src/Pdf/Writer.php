<?php

declare(strict_types=1);

namespace Phil\PdfWatermark\Pdf;

/**
 * Writes PDF values and the incremental update that holds the new and changed objects, after the original bytes left
 * as they are: the cross-reference section is of the kind the newest one of the file is, a table or a stream.
 *
 * @internal
 */
final class Writer
{
    private function __construct()
    {
    }

    public static function value(mixed $value): string
    {
        // `null`, and what is no PDF value, is written as the null object.
        return match (true) {
            true === $value => 'true',
            false === $value => 'false',
            \is_int($value) => (string) $value,
            \is_float($value) => self::real($value),
            \is_string($value) => '<'.preg_replace_callback('/./s', static fn (array $byte): string => \sprintf('%02x', \ord($byte[0])), $value).'>',
            $value instanceof Name => '/'.self::name($value->value),
            $value instanceof Reference => $value->number.' '.$value->generation.' R',
            $value instanceof Dictionary => self::dictionary($value),
            $value instanceof Stream => self::stream($value),
            \is_array($value) => '['.implode(' ', array_map(self::value(...), $value)).']',
            default => 'null',
        };
    }

    /**
     * The update that follows the original bytes.
     *
     * @param array<int, array{int, mixed}> $objects the generation and the value of each object, by number
     */
    public static function update(string $original, Document $document, array $objects, Dictionary $trailer): string
    {
        ksort($objects);
        $update = $original;

        if (!str_ends_with($update, "\n") && !str_ends_with($update, "\r")) {
            $update .= "\n";
        }

        $offsets = [];

        foreach ($objects as $number => [$generation, $value]) {
            $offsets[$number] = [\strlen($update), $generation];
            $update .= $number.' '.$generation." obj\n".self::value($value)."\nendobj\n";
        }

        $trailer = $trailer->with('Prev', $document->startxref());
        $start = \strlen($update);
        $next = max([$document->size(), ...array_map(static fn (int $number): int => $number + 1, array_keys($offsets))]);

        if ($document->usesXrefStream()) {
            $number = $next;
            $offsets[$number] = [$start, 0];
            $rows = '';
            $index = [];

            foreach (self::runs($offsets) as $first => $run) {
                $index[] = $first;
                $index[] = \count($run);
                foreach ($run as [$offset, $generation]) {
                    $rows .= "\x01".pack('J', $offset).pack('n', $generation);
                }
            }

            $dictionary = $trailer->with('Type', new Name('XRef'))->with('Size', $number + 1)->with('W', [1, 8, 2])->with('Index', $index);
            $update .= $number." 0 obj\n".self::value(new Stream($dictionary, $rows))."\nendobj\n";
        } else {
            $update .= "xref\n";

            foreach (self::runs($offsets) as $first => $run) {
                $update .= $first.' '.\count($run)."\n";

                foreach ($run as [$offset, $generation]) {
                    $update .= \sprintf("%010d %05d n\r\n", $offset, $generation);
                }
            }

            $update .= "trailer\n".self::value($trailer->with('Size', $next))."\n";
        }

        return $update."startxref\n".$start."\n%%EOF\n";
    }

    /**
     * The entries in runs of consecutive numbers, keyed by the first number of each run.
     *
     * @param array<int, array{int, int}> $offsets sorted by number
     *
     * @return array<int, list<array{int, int}>>
     */
    private static function runs(array $offsets): array
    {
        $runs = [];
        $first = null;
        $last = null;

        foreach ($offsets as $number => $entry) {
            if (null === $last || $number !== $last + 1) {
                $first = $number;
            }

            $runs[$first][] = $entry;
            $last = $number;
        }

        return $runs;
    }

    private static function dictionary(Dictionary $dictionary): string
    {
        $entries = '';

        foreach ($dictionary->entries as $key => $value) {
            $entries .= '/'.self::name((string) $key).' '.self::value($value).' ';
        }

        return '<<'.rtrim($entries).'>>';
    }

    private static function stream(Stream $stream): string
    {
        return self::dictionary($stream->dictionary->with('Length', \strlen($stream->data)))."\nstream\n".$stream->data."\nendstream";
    }

    private static function name(string $name): string
    {
        return (string) preg_replace_callback('/[^!-~]|[#%()\/<>\[\]{}]/', static fn (array $match): string => \sprintf('#%02X', \ord($match[0])), $name);
    }

    private static function real(float $value): string
    {
        if (!is_finite($value)) {
            return '0';
        }

        $text = rtrim(rtrim(\sprintf('%.4F', $value), '0'), '.');

        return '-0' === $text ? '0' : $text;
    }
}
