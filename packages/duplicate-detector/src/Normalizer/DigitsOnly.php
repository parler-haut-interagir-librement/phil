<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Normalizer;

/**
 * The ASCII digits only: "+1 (514) 555-0199" is "15145550199". For a telephone number, normalizing it first with
 * phil/phone to E.164 compares better across countries.
 */
final readonly class DigitsOnly implements NormalizerInterface
{
    public function normalize(string $value): string
    {
        return (string) preg_replace('/[^0-9]+/', '', $value);
    }
}
