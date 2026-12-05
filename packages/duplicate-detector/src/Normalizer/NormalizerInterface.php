<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Normalizer;

/**
 * Brings a value to the form its rule compares: lower case, without accents, digits only. It takes and gives UTF-8.
 */
interface NormalizerInterface
{
    public function normalize(string $value): string;
}
