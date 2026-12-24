<?php

declare(strict_types=1);

namespace Phil\Dictionary;

use Phil\Dictionary\Exception\InvalidLexicalData;

/**
 * The port behind which spelling is checked: a word list, Hunspell, or a remote service.
 *
 * It tells and proposes, never corrects: SpellCheck keeps the word as typed until the writer chooses.
 */
interface Speller
{
    /**
     * @throws InvalidLexicalData for a language that is not a BCP 47 tag
     */
    public function isKnown(string $word, string $language): bool;

    /**
     * @param int $limit how many corrections at most, one or more
     *
     * @return list<string> the plausible corrections, the likeliest first, never the word itself
     *
     * @throws InvalidLexicalData for a language that is not a BCP 47 tag, or a limit under one
     */
    public function candidates(string $word, string $language, int $limit): array;
}
