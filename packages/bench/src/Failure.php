<?php

declare(strict_types=1);

namespace Phil\Bench;

/**
 * A file that could not be read, or a variant that could not be measured: the run goes on without it.
 */
final readonly class Failure
{
    /**
     * @param string $subject the path of the file, or the name of the variant
     */
    public function __construct(
        public string $subject,
        public string $message,
    ) {
    }
}
