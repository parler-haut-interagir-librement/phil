<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector;

use Phil\DuplicateDetector\Exception\InvalidConfiguration;

/**
 * The bounds of one call, so that a large import or a hostile value cannot hold a worker: the characters of a value,
 * the records read, the records of one block, the pairs compared, and the records of one merge.
 */
final readonly class Limits
{
    public function __construct(
        public int $valueLength = 1000,
        public int $records = 100_000,
        public int $blockSize = 500,
        public int $pairs = 200_000,
        public int $merge = 20,
    ) {
        foreach (['valueLength' => $valueLength, 'records' => $records, 'blockSize' => $blockSize, 'pairs' => $pairs, 'merge' => $merge] as $name => $bound) {
            if ($bound < 1) {
                throw InvalidConfiguration::because(\sprintf('the bound %s is at least 1; got %d', $name, $bound));
            }
        }
    }
}
