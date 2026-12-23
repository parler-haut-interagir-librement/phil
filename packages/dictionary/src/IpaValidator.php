<?php

declare(strict_types=1);

namespace Phil\Dictionary;

use Normalizer;
use Phil\Dictionary\Exception\InvalidLexicalData;

/**
 * Finds the signs of a pronunciation that the International Phonetic Alphabet does not write, so that a lexicographer
 * sees the whole letter around a stray sign, its diacritics with it, and which sign it is.
 *
 * The inventory is explicit: the letters, modifiers, diacritics, tone letters, delimiters and boundaries of the IPA
 * chart (revised 2020) and its extensions in Unicode. A precomposed letter, such as « é » for a high tone, is checked
 * in its decomposed form.
 */
final class IpaValidator
{
    /**
     * Inclusive code point ranges of the inventory.
     */
    private const array RANGES = [
        [0x61, 0x7A],     // a–z
        [0x250, 0x2AF],   // IPA Extensions
        [0x2B0, 0x2FF],   // Spacing Modifier Letters: ʰ ʲ ʷ ˈ ˌ ː ˑ, tone letters ˥–˩
        [0x300, 0x36F],   // Combining Diacritical Marks, ties ͡ and ͜ included
        [0x1DC0, 0x1DFF], // Combining Diacritical Marks Supplement: contour tones
        [0x1C0, 0x1C3],   // clicks ǀ ǁ ǂ ǃ
    ];

    /**
     * Code points of the inventory outside RANGES.
     */
    private const array SIGNS = [
        0x20,   // space between words
        0x28,   // ( ) a silent articulation
        0x29,
        0x2E,   // . syllable break
        0x2F,   // / / a phonemic transcription
        0x5B,   // [ ] a phonetic one
        0x5D,
        0x7C,   // | minor group
        0xE6,   // æ
        0xE7,   // ç
        0xF0,   // ð
        0xF8,   // ø
        0x127,  // ħ
        0x14B,  // ŋ
        0x153,  // œ
        0x3B2,  // β
        0x3B8,  // θ
        0x3C7,  // χ
        0x1D4A, // ᵊ
        0x1D50, // ᵐ
        0x1D51, // ᵑ
        0x1D7B, // ᵻ
        0x1D7F, // ᵿ
        0x1DBF, // ᶿ
        0x2016, // ‖ major group
        0x203F, // ‿ linking
        0x207F, // ⁿ
        0x2191, // ↑ upstep, ↓ downstep in some transcriptions
        0x2193,
        0x2197, // ↗ global rise, ↘ global fall
        0x2198,
        0x2C71, // ⱱ
        0xA71B, // ꜛ upstep
        0xA71C, // ꜜ downstep
    ];

    /**
     * The IPA sign a keyboard sign usually stands for.
     */
    private const array LOOKALIKES = [
        "'" => 'ˈ',
        ',' => 'ˌ',
        ':' => 'ː',
    ];

    /**
     * The clusters that hold a sign outside the inventory, in the order they appear; empty for a valid transcription.
     *
     * @return list<UnexpectedSign>
     *
     * @throws InvalidLexicalData for a transcription that is not UTF-8
     */
    public static function unexpectedSigns(string $transcription): array
    {
        // `\X` is an extended grapheme cluster, as Unicode's text segmentation (UAX #29) defines it.
        if (false === preg_match_all('/\X/u', $transcription, $clusters)) {
            throw InvalidLexicalData::because('A pronunciation is written in UTF-8.');
        }
        $unexpected = [];
        foreach ($clusters[0] as $offset => $cluster) {
            $decomposed = (string) Normalizer::normalize($cluster, Normalizer::NFD);
            $signs = mb_str_split($decomposed, 1, 'UTF-8');
            // A diacritic that opens the text or follows a space has no letter to mark.
            $hasNoLetter = 1 === preg_match('/\p{M}/u', $signs[0]) || ' ' === $signs[0];
            foreach ($signs as $sign) {
                $codePoint = mb_ord($sign, 'UTF-8');
                $isStrayMark = $hasNoLetter && 1 === preg_match('/\p{M}/u', $sign);
                if ($isStrayMark || !self::isInInventory($codePoint)) {
                    $unexpected[] = new UnexpectedSign($cluster, $sign, \sprintf('U+%04X', $codePoint), $offset, self::LOOKALIKES[$sign] ?? null);

                    break;
                }
            }
        }

        return $unexpected;
    }

    public static function isValid(string $transcription): bool
    {
        return '' !== trim($transcription) && [] === self::unexpectedSigns($transcription);
    }

    private static function isInInventory(int $codePoint): bool
    {
        foreach (self::RANGES as [$first, $last]) {
            if ($codePoint >= $first && $codePoint <= $last) {
                return true;
            }
        }

        return \in_array($codePoint, self::SIGNS, true);
    }
}
