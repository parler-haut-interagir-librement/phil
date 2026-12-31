<?php

declare(strict_types=1);

namespace Phil\Availability\Internal;

/**
 * Spans of time as pairs of Unix timestamps, their end excluded.
 *
 * @internal
 */
final class Spans
{
    private function __construct()
    {
    }

    /**
     * The spans in order, those that overlap or touch made one, the empty ones left out.
     *
     * @param list<array{int, int}> $spans
     *
     * @return list<array{int, int}>
     */
    public static function merge(array $spans): array
    {
        usort($spans, static fn (array $one, array $other): int => $one <=> $other);
        $merged = [];
        $open = null;

        foreach ($spans as [$from, $until]) {
            if ($until <= $from) {
                continue;
            }

            if (null === $open) {
                $open = [$from, $until];
            } elseif ($from <= $open[1]) {
                $open[1] = max($open[1], $until);
            } else {
                $merged[] = $open;
                $open = [$from, $until];
            }
        }

        if (null !== $open) {
            $merged[] = $open;
        }

        return $merged;
    }

    /**
     * What is left of the spans once the cuts are taken away.
     *
     * @param list<array{int, int}> $spans
     * @param list<array{int, int}> $cuts
     *
     * @return list<array{int, int}>
     */
    public static function subtract(array $spans, array $cuts): array
    {
        $left = [];
        $cuts = self::merge($cuts);

        foreach (self::merge($spans) as [$from, $until]) {
            foreach ($cuts as [$start, $end]) {
                if ($end <= $from || $start >= $until) {
                    continue;
                }

                if ($start > $from) {
                    $left[] = [$from, $start];
                }

                $from = min($end, $until);
            }

            if ($from < $until) {
                $left[] = [$from, $until];
            }
        }

        return $left;
    }
}
