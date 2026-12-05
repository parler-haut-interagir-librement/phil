<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector;

use Phil\DuplicateDetector\Contract\DismissedPairsInterface;
use Phil\DuplicateDetector\Exception\InvalidRecord;

/**
 * The dismissed pairs in memory, for tests, scripts, and an application that loads its own before a scan.
 */
final class InMemoryDismissedPairs implements DismissedPairsInterface
{
    /** @var array<string, array{string, string}> */
    private array $pairs = [];

    public function isDismissed(string $left, string $right): bool
    {
        return isset($this->pairs[self::key($left, $right)]);
    }

    public function dismiss(string $left, string $right): void
    {
        if ($left === $right) {
            throw InvalidRecord::because('a record is not dismissed as the duplicate of itself');
        }

        $this->pairs[self::key($left, $right)] = [$left, $right];
    }

    public function restore(string $left, string $right): void
    {
        unset($this->pairs[self::key($left, $right)]);
    }

    public function forget(string $record): void
    {
        $this->pairs = array_filter($this->pairs, static fn (array $pair): bool => !\in_array($record, $pair, true));
    }

    /**
     * One key for a pair, whatever its order; the length of the first identifier keeps "a|b" + "c" apart from "a" + "b|c".
     */
    public static function key(string $left, string $right): string
    {
        $pair = [$left, $right];
        sort($pair, \SORT_STRING);

        return \strlen($pair[0]).':'.$pair[0].$pair[1];
    }
}
