<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Normalizer;

use Normalizer;

/**
 * The combining marks removed after a canonical decomposition: "Hélène Côté" is "Helene Cote". Letters that are not a
 * base letter and a mark, such as "ß" or "ø", stay as they are.
 */
final readonly class StripAccents implements NormalizerInterface
{
    public function normalize(string $value): string
    {
        // Valid UTF-8 always normalizes; the value is kept as it came if intl or PCRE ever refuse it.
        $decomposed = Normalizer::normalize($value, Normalizer::FORM_D);

        if (false === $decomposed) {
            return $value;
        }

        $stripped = preg_replace('/\p{Mn}+/u', '', $decomposed);

        if (null === $stripped) {
            return $value;
        }

        $composed = Normalizer::normalize($stripped, Normalizer::FORM_C);

        return false === $composed ? $value : $composed;
    }
}
