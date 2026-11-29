<?php

declare(strict_types=1);

namespace Phil\WatchedWords\Internal;

/**
 * One word of a scanned text: where it lies, folded for the entries that ignore case, and as typed for those that
 * do not.
 *
 * @internal
 */
final readonly class TextWord
{
    /**
     * @param list<array{string, int}> $folded
     * @param list<array{string, int}> $raw
     */
    public function __construct(
        public int $offset,
        public int $length,
        public array $folded,
        public string $foldedKey,
        public array $raw,
        public string $rawKey,
    ) {
    }
}
