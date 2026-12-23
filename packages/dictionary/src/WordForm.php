<?php

declare(strict_types=1);

namespace Phil\Dictionary;

use Normalizer;

/**
 * The form two words are compared under, so that « Élodie » typed with a combining accent, or in capitals, finds the
 * same entry.
 *
 * @internal
 */
final class WordForm
{
    /**
     * Longer than any word of a natural language: past it, what is typed is a pasted token or a paragraph.
     */
    public const int MAX_LENGTH = 64;

    /**
     * Unicode NFC, then full case folding (ß matches SS); null for a blank word or invalid UTF-8.
     */
    public static function key(string $word): ?string
    {
        $normalized = Normalizer::normalize(trim($word));
        if (!\is_string($normalized) || '' === $normalized) {
            return null;
        }

        return mb_convert_case($normalized, \MB_CASE_FOLD, 'UTF-8');
    }
}
