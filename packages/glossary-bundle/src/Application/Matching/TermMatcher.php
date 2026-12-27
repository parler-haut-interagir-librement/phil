<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Application\Matching;

use LogicException;
use Normalizer;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\Spelling;

/**
 * Finds the spellings of the terms of a glossary in a text, compiled once for many texts.
 *
 * A spelling is found as a whole word — `ISBN` never inside `ISBNs` unless `ISBNs` is a spelling too — and the longest
 * spelling wins where two start at the same place, so that `ISBN-13` is found whole before `ISBN`. The order the terms
 * were created in changes nothing: spellings are tried by length, then in byte order, then by slug. A spelling claimed
 * by two terms goes to the term whose slug comes first; `GlossaryAudit` lists such conflicts.
 *
 * The text is HTML text, escaped: a space of a spelling matches any run of white space or no-break spaces, written as
 * characters or as `&nbsp;`; an apostrophe matches `'`, `’` and their entities; a hyphen matches `-`, `‐` and `‑`; `&`,
 * `<`, `>` and `"` match their entities. Letters compare without case, Unicode-aware, unless the term says the case
 * counts; accents always count, whether the text writes a letter and its accents as one character or as several, the
 * composed and decomposed forms of Unicode. The text itself is never normalized: offsets are those of its own bytes.
 *
 * The spellings are indexed by their first word: a text is split into words once, and only the spellings that start with
 * a word of the text are tried there, longest first, by one anchored expression per first word. A glossary of thousands
 * of terms costs about what a glossary of ten does. The rare spellings that start with neither a letter nor a digit, as
 * `.NET`, are tried over the whole text by expressions of bounded size.
 */
final readonly class TermMatcher
{
    /** A word of a text: letters, digits, combining marks and underscores. */
    private const string WORD = '~[\p{L}\p{N}\p{M}_]++~u';

    /** The largest source of one expression, in bytes, well below what PCRE compiles. */
    private const int CHUNK_BYTES = 12_000;

    private const string BEFORE = '(?<![\p{L}\p{N}\p{M}_&#])';

    private const string AFTER = '(?![\p{L}\p{N}\p{M}_])';

    private const string APOSTROPHE = "(?:'|’|&(?:apos|rsquo|#0*39|#x0*27|#0*8217|#x0*2019);)";

    private const string HYPHEN = '(?:-|‐|‑)';

    /**
     * @param array<string, non-empty-list<string>> $byFirstWord the anchored expressions of the spellings, by their first word in lowercase,
     *                                                           longest spellings first
     * @param list<string>                          $leading     the expressions of the spellings that start with neither a letter nor a digit
     * @param list<GlossaryEntry>                   $owners      the term of each spelling, by the mark of its alternative
     */
    private function __construct(
        private array $byFirstWord,
        private array $leading,
        private array $owners,
    ) {
    }

    /**
     * A matcher of the spellings that link to the terms that link on their own.
     *
     * @param list<GlossaryEntry> $entries
     */
    public static function linking(array $entries): self
    {
        $spellings = [];

        foreach (self::bySlug($entries) as $entry) {
            if ($entry->autoLink) {
                foreach ($entry->linkedSpellings() as $spelling) {
                    $spellings[] = [$spelling, $entry->caseSensitive, $entry];
                }
            }
        }

        return self::compile($spellings);
    }

    /**
     * A matcher of the spellings to correct, each compared as written.
     *
     * @param list<GlossaryEntry> $entries
     */
    public static function correcting(array $entries): self
    {
        $spellings = [];

        foreach (self::bySlug($entries) as $entry) {
            foreach ($entry->discouraged as $spelling) {
                $spellings[] = [$spelling, true, $entry];
            }
        }

        return self::compile($spellings);
    }

    public function isEmpty(): bool
    {
        return [] === $this->owners;
    }

    /**
     * The spellings found in a text, in order, none overlapping. A text that is not valid UTF-8 holds none.
     *
     * @return list<Hit>
     */
    public function find(string $text): array
    {
        if ([] === $this->owners || '' === $text || !mb_check_encoding($text, 'UTF-8')) {
            return [];
        }

        $found = [...$this->byWords($text), ...$this->byLeading($text)];

        if ([] !== $this->leading) {
            // By offset; the sort is stable, so that the spellings that start together stay longest first, as the expressions are.
            usort($found, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        }

        $hits = [];
        $free = 0;

        foreach ($found as [$offset, $length, $mark]) {
            if ($offset >= $free) {
                $hits[] = new Hit($this->owners[$mark], $offset, substr($text, $offset, $length));
                $free = $offset + $length;
            }
        }

        return $hits;
    }

    /**
     * The spellings that start at a word of the text, longest first at each word, none overlapping.
     *
     * @return list<array{int, int, int}> offset, length, mark
     */
    private function byWords(string $text): array
    {
        if ([] === $this->byFirstWord || false === preg_match_all(self::WORD, $text, $words, \PREG_OFFSET_CAPTURE)) {
            return [];
        }

        $found = [];
        $free = 0;

        foreach ($words[0] as [$word, $offset]) {
            $expressions = $this->byFirstWord[mb_strtolower((string) Normalizer::normalize($word, Normalizer::FORM_C))] ?? [];

            // A word of an entity, as `amp` of `&amp;` or `x26` of `&#x26;`, starts no spelling.
            if ($offset < $free || ($offset > 0 && ('&' === $text[$offset - 1] || '#' === $text[$offset - 1]))) {
                continue;
            }

            foreach ($expressions as $expression) {
                if (1 === preg_match($expression, $text, $match, 0, $offset)) {
                    $found[] = [$offset, \strlen($match[0]), $this->mark($match)];
                    $free = $offset + \strlen($match[0]);

                    break;
                }
            }
        }

        return $found;
    }

    /**
     * The spellings that start with neither a letter nor a digit, found over the whole text.
     *
     * @return list<array{int, int, int}> offset, length, mark
     */
    private function byLeading(string $text): array
    {
        $found = [];

        foreach ($this->leading as $expression) {
            if (false === preg_match_all($expression, $text, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE)) {
                continue;
            }

            foreach ($matches as $match) {
                $found[] = [$match[0][1], \strlen($match[0][0]), $this->mark($match)];
            }
        }

        return $found;
    }

    /**
     * The index of the spelling whose alternative matched, which PCRE reports as the mark it passed last.
     *
     * @param array<mixed> $match
     */
    private function mark(array $match): int
    {
        $mark = $match['MARK'] ?? null;

        return \is_string($mark) && 1 === preg_match('/^\d++$/D', $mark) ? (int) $mark : throw new LogicException('A match of the glossary bears no mark.');
    }

    /**
     * @param list<GlossaryEntry> $entries
     *
     * @return list<GlossaryEntry>
     */
    private static function bySlug(array $entries): array
    {
        usort($entries, static fn (GlossaryEntry $a, GlossaryEntry $b): int => strcmp($a->slug->value, $b->slug->value));

        return $entries;
    }

    /**
     * @param list<array{Spelling, bool, GlossaryEntry}> $spellings in the order of the slugs
     */
    private static function compile(array $spellings): self
    {
        $kept = [];

        foreach ($spellings as $spelling) {
            $kept[($spelling[1] ? 's' : 'i').$spelling[0]->key($spelling[1])] ??= $spelling;
        }

        // Longest first, then in byte order, then by slug: sorted on keys computed once.
        $kept = array_values($kept);
        $lengths = array_map(static fn (array $spelling): int => mb_strlen($spelling[0]->text), $kept);
        $texts = array_map(static fn (array $spelling): string => $spelling[0]->text, $kept);
        $slugs = array_map(static fn (array $spelling): string => $spelling[2]->slug->value, $kept);
        $order = array_keys($kept);
        array_multisort($lengths, \SORT_DESC, \SORT_NUMERIC, $texts, \SORT_ASC, \SORT_STRING, $slugs, \SORT_ASC, \SORT_STRING, $order);
        $kept = array_map(static fn (int $index): array => $kept[$index], $order);

        /** @var array<string, non-empty-list<string>> $grouped */
        $grouped = [];
        $leading = [];
        $owners = [];

        foreach ($kept as $mark => [$spelling, $caseSensitive, $entry]) {
            $alternative = self::pattern($spelling->text);
            $alternative = ($caseSensitive ? '(?-i:'.$alternative.')' : $alternative).'(*MARK:'.$mark.')';
            $owners[] = $entry;

            if (1 === preg_match('~^[\p{L}\p{N}\p{M}_]++~u', $spelling->text, $first)) {
                $grouped[mb_strtolower($first[0])][] = $alternative;
            } else {
                $leading[] = $alternative;
            }
        }

        $byFirstWord = array_map(static fn (array $alternatives): array => self::chunks($alternatives, '\G'), $grouped);

        return new self($byFirstWord, [] === $leading ? [] : self::chunks($leading, self::BEFORE), $owners);
    }

    /**
     * The expressions of alternatives, in their order, each of bounded size.
     *
     * @param non-empty-list<string> $alternatives
     * @param string                 $start        what comes before the alternatives: an anchor or a word boundary
     *
     * @return non-empty-list<string>
     */
    private static function chunks(array $alternatives, string $start): array
    {
        $expressions = [];
        $chunk = [];
        $bytes = 0;

        foreach ($alternatives as $alternative) {
            if ([] !== $chunk && $bytes + \strlen($alternative) > self::CHUNK_BYTES) {
                $expressions[] = '~'.$start.'(?:'.implode('|', $chunk).')'.self::AFTER.'~iu';
                $chunk = [];
                $bytes = 0;
            }

            $chunk[] = $alternative;
            $bytes += \strlen($alternative) + 1;
        }

        $expressions[] = '~'.$start.'(?:'.implode('|', $chunk).')'.self::AFTER.'~iu';

        return $expressions;
    }

    /**
     * The expression of one spelling over escaped HTML text.
     */
    private static function pattern(string $spelling): string
    {
        return strtr(implode('', array_map(self::forms(...), mb_str_split(preg_quote($spelling, '~')))), [
            ' ' => '(?:\s|\x{00A0}|\x{202F}|&(?:nbsp|#0*160|#x0*a0);)+',
            "'" => self::APOSTROPHE,
            '’' => self::APOSTROPHE,
            '\-' => self::HYPHEN,
            '‐' => self::HYPHEN,
            '‑' => self::HYPHEN,
            '&' => '&(?:amp|#0*38|#x0*26);',
            '\<' => '&(?:lt|#0*60|#x0*3c);',
            '\>' => '(?:>|&(?:gt|#0*62|#x0*3e);)',
            '"' => '(?:"|&(?:quot|#0*34|#x0*22);)',
        ]);
    }

    /**
     * A character, composed as every spelling is, or its decomposed form.
     */
    private static function forms(string $character): string
    {
        $decomposed = (string) Normalizer::normalize($character, Normalizer::FORM_D);

        return $decomposed === $character ? $character : '(?:'.$character.'|'.$decomposed.')';
    }
}
