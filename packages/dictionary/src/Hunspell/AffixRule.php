<?php

declare(strict_types=1);

namespace Phil\Dictionary\Hunspell;

use Phil\Dictionary\Exception\InvalidLexicalData;

/**
 * One line of a PFX or SFX class of a Hunspell affix file: what is stripped from the stem, what is added in its place,
 * and the condition the stem meets.
 *
 * @internal
 */
final readonly class AffixRule
{
    /**
     * The condition as a PCRE pattern anchored at the end of the stem for a suffix, at its start for a prefix.
     */
    private string $condition;

    /**
     * @param array<string, true> $continuation the flags the word this rule gives carries in its turn: a prefix may ask
     *                                          for its own there instead of on the stem
     *
     * @throws InvalidLexicalData for a condition with an unclosed bracket
     */
    public function __construct(
        public string $flag,
        public bool $isSuffix,
        public bool $combinesWithOtherSide,
        public string $strip,
        public string $add,
        string $condition,
        public array $continuation = [],
    ) {
        $this->condition = $this->pattern($condition, $isSuffix);
    }

    /**
     * The stem this rule turns into the word, or null when the word does not end (or start) with the rule's addition
     * or the stem fails the condition.
     */
    public function stemOf(string $word): ?string
    {
        if ($this->isSuffix) {
            if (!str_ends_with($word, $this->add)) {
                return null;
            }
            $stem = substr($word, 0, \strlen($word) - \strlen($this->add)).$this->strip;
        } else {
            if (!str_starts_with($word, $this->add)) {
                return null;
            }
            $stem = $this->strip.substr($word, \strlen($this->add));
        }
        if (1 !== preg_match($this->condition, $stem)) {
            return null;
        }

        return $stem;
    }

    /**
     * Hunspell conditions are a small subset of regular expressions: literal characters, `.`, `[…]` and `[^…]`.
     *
     * @throws InvalidLexicalData for an unclosed bracket
     */
    private function pattern(string $condition, bool $atEnd): string
    {
        $pattern = '';
        // Byte by byte: the markers are ASCII, and the bytes of a letter, quoted one by one, still spell it.
        $characters = str_split($condition);
        $count = \count($characters);
        for ($index = 0; $index < $count; ++$index) {
            $character = $characters[$index];
            if ('.' === $character) {
                $pattern .= '.';
            } elseif ('[' === $character) {
                $close = array_search(']', \array_slice($characters, $index + 1), true);
                if (false === $close) {
                    throw InvalidLexicalData::because(\sprintf('The affix condition "%s" closes its bracket.', $condition));
                }
                $members = \array_slice($characters, $index + 1, $close);
                $negated = '^' === ($members[0] ?? null);
                $class = implode('', array_map(static fn (string $member): string => preg_quote($member, '/'), $negated ? \array_slice($members, 1) : $members));
                if ('' === $class) {
                    throw InvalidLexicalData::because(\sprintf('The affix condition "%s" lists a character in each bracket.', $condition));
                }
                $pattern .= '['.($negated ? '^' : '').$class.']';
                $index += $close + 1;
            } else {
                $pattern .= preg_quote($character, '/');
            }
        }

        return $atEnd ? '/'.$pattern.'$/Du' : '/^'.$pattern.'/u';
    }
}
