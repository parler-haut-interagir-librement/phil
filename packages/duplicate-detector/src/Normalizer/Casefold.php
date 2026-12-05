<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Normalizer;

/**
 * Lower case, white space trimmed and every run of white space made one space: "  Marie  CURIE " is "marie curie".
 */
final readonly class Casefold implements NormalizerInterface
{
    public function normalize(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($value, 'UTF-8')));
    }
}
