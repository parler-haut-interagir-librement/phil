<?php

declare(strict_types=1);

namespace Phil\Dictionary;

/**
 * A sign of a pronunciation outside the IPA, within the cluster to highlight so that a letter is never shown apart from
 * its diacritics.
 */
final readonly class UnexpectedSign
{
    /**
     * @param string      $cluster   the user-perceived character that holds the sign, as written
     * @param string      $sign      the code point outside the inventory, decomposed
     * @param string      $codePoint the sign's code point, such as `U+0027`
     * @param int         $offset    the cluster's position among the clusters of the transcription, from zero
     * @param string|null $likelyIpa the IPA sign a keyboard sign usually stands for: `ˈ` for `'`, `ː` for `:`
     */
    public function __construct(
        public string $cluster,
        public string $sign,
        public string $codePoint,
        public int $offset,
        public ?string $likelyIpa = null,
    ) {
    }
}
