<?php

declare(strict_types=1);

namespace Phil\Dictionary\Hunspell;

use Normalizer;
use Phil\Dictionary\Exception\InvalidLexicalData;
use ValueError;

/**
 * A Hunspell dictionary read from its affix (`.aff`) and word (`.dic`) files, such as those LibreOffice and Firefox
 * ship for each language.
 *
 * The subset read covers the dictionaries of the common languages: the encoding (`SET`), the flag syntax (`FLAG`) and
 * its aliases (`AF`), one prefix and one suffix per word with their cross product (`PFX`, `SFX`, `FULLSTRIP`), the
 * characters written another way (`ICONV`) and those a word is cut at (`BREAK`), the characters tried for suggestions
 * (`TRY`), the replacement table (`REP`), and the `FORBIDDENWORD`, `NOSUGGEST`, `NEEDAFFIX` and `ONLYINCOMPOUND` flags. Compounding, two
 * suffixes on one word and morphology are not read: a word they alone form is unknown.
 */
final readonly class HunspellDictionary
{
    /**
     * @param array<string, list<array<string, true>>> $stems         the flag sets of each stem: homonyms have one each
     * @param array<string, list<AffixRule>>           $suffixes      by the text the suffix adds
     * @param array<string, list<AffixRule>>           $prefixes      by the text the prefix adds
     * @param list<string>                             $tryCharacters
     * @param list<array{string, string}>              $replacements  a common misspelling, then its correction
     * @param array<string, string>                    $flags         the special flags by directive name
     * @param array<string, string>                    $conversions   a typed text, then how the dictionary writes it
     * @param bool                                     $fullStrip     whether an affix may replace the whole stem
     */
    private function __construct(
        private array $stems,
        private array $suffixes,
        private array $prefixes,
        public array $tryCharacters,
        public array $replacements,
        private array $flags,
        private array $conversions,
        private bool $fullStrip,
        private WordBreaks $breaks,
    ) {
    }

    /**
     * @throws InvalidLexicalData for a file that cannot be read, an encoding mbstring does not know, or an affix line
     *                            that cannot be read
     */
    public static function fromFiles(string $affixFile, string $dictionaryFile): self
    {
        $affixes = is_file($affixFile) ? @file_get_contents($affixFile) : false;
        $words = is_file($dictionaryFile) ? @file_get_contents($dictionaryFile) : false;
        if (false === $affixes || false === $words) {
            throw InvalidLexicalData::because(\sprintf('The Hunspell files "%s" and "%s" cannot be read.', $affixFile, $dictionaryFile));
        }

        return self::fromStrings($affixes, $words);
    }

    /**
     * @throws InvalidLexicalData for an encoding mbstring does not know, text that is not in it, or an affix line that
     *                            cannot be read
     */
    public static function fromStrings(string $affixes, string $words): self
    {
        $encoding = 1 === preg_match('/^SET[ \t]+(\S+)/m', $affixes, $match) ? self::encodingName($match[1]) : 'UTF-8';
        $affixes = self::inUtf8($affixes, $encoding);
        $words = self::inUtf8($words, $encoding);
        if (str_starts_with($affixes, "\u{FEFF}")) {
            $affixes = substr($affixes, 3);
        }

        $flagSyntax = 'char';
        $aliasesDeclared = false;
        $aliases = [];
        $flags = [];
        $tryCharacters = [];
        $replacements = [];
        $rules = [];
        $classes = [];
        $conversions = [];
        $fullStrip = false;
        $breaks = null;
        foreach (self::linesOf($affixes) as $line) {
            $fields = explode(' ', (string) preg_replace('/[ \t]+/', ' ', trim($line)));
            switch ($fields[0]) {
                case 'FLAG':
                    $flagSyntax = $fields[1] ?? 'char';
                    break;
                case 'AF':
                    // The first AF line counts the aliases; the next ones are numbered from one.
                    if ($aliasesDeclared) {
                        $aliases[] = self::flagsOf($fields[1] ?? '', $flagSyntax);
                    }
                    $aliasesDeclared = true;
                    break;
                case 'TRY':
                    $tryCharacters = mb_str_split($fields[1] ?? '', 1, 'UTF-8');
                    break;
                case 'REP':
                    if (3 <= \count($fields)) {
                        $replacements[] = [str_replace('_', ' ', $fields[1]), str_replace('_', ' ', $fields[2])];
                    }
                    break;
                case 'ICONV':
                    // The first ICONV line counts the next ones, as that of BREAK does.
                    if (3 <= \count($fields)) {
                        $conversions[$fields[1]] = $fields[2];
                    }
                    break;
                case 'BREAK':
                    if (null === $breaks) {
                        $breaks = [];
                    } else {
                        $breaks[] = $fields[1] ?? '';
                    }
                    break;
                case 'FULLSTRIP':
                    $fullStrip = true;
                    break;
                case 'FORBIDDENWORD':
                case 'NOSUGGEST':
                case 'NEEDAFFIX':
                case 'ONLYINCOMPOUND':
                    $flags[$fields[0]] = $fields[1] ?? '';
                    break;
                case 'PFX':
                case 'SFX':
                    $rule = self::affixLine($fields, $classes, $flagSyntax, $aliases);
                    if ($rule instanceof AffixRule) {
                        $rules[] = $rule;
                    }
                    break;
            }
        }
        $suffixes = [];
        $prefixes = [];
        foreach ($rules as $rule) {
            if ($rule->isSuffix) {
                $suffixes[$rule->add][] = $rule;
            } else {
                $prefixes[$rule->add][] = $rule;
            }
        }

        return new self(
            self::stemsOf($words, $flagSyntax, $aliases),
            $suffixes,
            $prefixes,
            $tryCharacters,
            $replacements,
            $flags,
            $conversions,
            $fullStrip,
            new WordBreaks($breaks),
        );
    }

    /**
     * The typed word as the dictionary writes its own: in Unicode NFC, its characters converted by the ICONV table, such
     * as a typographic apostrophe.
     */
    public function asWritten(string $word): string
    {
        return strtr((string) Normalizer::normalize($word), $this->conversions);
    }

    /**
     * The word cut where the dictionary says, at each hyphen by default: a part, what cuts it from the next, and so on.
     *
     * @return non-empty-list<string>
     */
    public function partsOf(string $word): array
    {
        return $this->breaks->partsOf($word);
    }

    public function isForbidden(string $word): bool
    {
        return array_any($this->stems[$word] ?? [], fn (array $flagSet): bool => $this->has($flagSet, 'FORBIDDENWORD'));
    }

    /**
     * Whether the word is a stem or a stem with its affixes, as written: HunspellSpeller tries the case variants.
     */
    public function isKnown(string $word): bool
    {
        return null !== $this->suggestibility($word);
    }

    /**
     * Whether the word may be offered as a correction: known, and not marked NOSUGGEST, such as a vulgar word.
     */
    public function isSuggestible(string $word): bool
    {
        return true === $this->suggestibility($word);
    }

    /**
     * Null for an unknown or forbidden word, else whether it may be suggested.
     */
    private function suggestibility(string $word): ?bool
    {
        $flagSets = $this->formsOf($word);
        if (null === $flagSets) {
            return null;
        }

        return array_any($flagSets, fn (array $flagSet): bool => !$this->has($flagSet, 'NOSUGGEST'));
    }

    /**
     * The flag sets of the stems that form the word, or null when none does or the word itself is forbidden.
     *
     * @return non-empty-list<array<string, true>>|null
     */
    private function formsOf(string $word): ?array
    {
        // An affix that replaces the whole stem and adds nothing would give the empty word.
        if ('' === $word || $this->isForbidden($word)) {
            return null;
        }
        $forms = [];
        foreach ($this->stems[$word] ?? [] as $flagSet) {
            if (!$this->has($flagSet, 'NEEDAFFIX') && !$this->has($flagSet, 'ONLYINCOMPOUND')) {
                $forms[] = $flagSet;
            }
        }
        foreach ($this->rulesMatching($this->suffixes, $word, true) as [$rule, $stem]) {
            array_push($forms, ...$this->stemsCarrying($stem, $rule));
        }
        foreach ($this->rulesMatching($this->prefixes, $word, false) as [$prefix, $stem]) {
            array_push($forms, ...$this->stemsCarrying($stem, $prefix));
            if (!$prefix->combinesWithOtherSide) {
                continue;
            }
            foreach ($this->rulesMatching($this->suffixes, $stem, true) as [$suffix, $root]) {
                if ($suffix->combinesWithOtherSide) {
                    array_push($forms, ...(isset($suffix->continuation[$prefix->flag])
                        ? $this->stemsCarrying($root, $suffix)
                        : $this->stemsCarrying($root, $prefix, $suffix)));
                }
            }
        }

        return [] === $forms ? null : $forms;
    }

    /**
     * @param array<string, list<AffixRule>> $rules
     *
     * @return list<array{AffixRule, string}> each rule the word may carry, and the stem it gives
     */
    private function rulesMatching(array $rules, string $word, bool $atEnd): array
    {
        $matching = [];
        $length = \strlen($word);
        $longest = $this->fullStrip ? $length : $length - 1;
        for ($taken = 0; $taken <= $longest; ++$taken) {
            $added = $atEnd ? substr($word, $length - $taken) : substr($word, 0, $taken);
            foreach ($rules[$added] ?? [] as $rule) {
                $stem = $rule->stemOf($word);
                if (null !== $stem) {
                    $matching[] = [$rule, $stem];
                }
            }
        }

        return $matching;
    }

    /**
     * @return list<array<string, true>> the flag sets of the stem's homonyms that allow every rule, forbidden ones left
     *                                   out
     */
    private function stemsCarrying(string $stem, AffixRule ...$rules): array
    {
        $carrying = [];
        foreach ($this->stems[$stem] ?? [] as $flagSet) {
            if ($this->has($flagSet, 'ONLYINCOMPOUND') || $this->has($flagSet, 'FORBIDDENWORD')) {
                continue;
            }
            foreach ($rules as $rule) {
                if (!isset($flagSet[$rule->flag])) {
                    continue 2;
                }
            }
            $carrying[] = $flagSet;
        }

        return $carrying;
    }

    /**
     * @param array<string, true> $flagSet
     */
    private function has(array $flagSet, string $directive): bool
    {
        return isset($this->flags[$directive]) && isset($flagSet[$this->flags[$directive]]);
    }

    /**
     * @param list<string>                                   $fields
     * @param array<string, array<string, array{bool, int}>> $classes whether each open class combines with the other
     *                                                                side, and how many of its rules are still to come,
     *                                                                by kind and flag
     * @param list<array<string, true>>                      $aliases
     *
     * @throws InvalidLexicalData for a line too short, a class line that cannot be read, or a condition with an
     *                            unclosed bracket
     */
    private static function affixLine(array $fields, array &$classes, string $flagSyntax, array $aliases): ?AffixRule
    {
        if (4 > \count($fields)) {
            throw InvalidLexicalData::because(\sprintf('The affix line "%s" reads "%2$s flag Y|N count", then "%2$s flag strip add condition".', implode(' ', $fields), $fields[0]));
        }
        [$kind, $flag] = $fields;
        if (0 === ($classes[$kind][$flag][1] ?? 0)) {
            if (!\in_array($fields[2], ['Y', 'N'], true) || !ctype_digit($fields[3])) {
                throw InvalidLexicalData::because(\sprintf('The affix class line "%s" reads "%s flag Y|N count".', implode(' ', $fields), $kind));
            }
            $classes[$kind][$flag] = ['Y' === $fields[2], (int) $fields[3]];

            return null;
        }
        --$classes[$kind][$flag][1];
        [$add, $continuation] = explode('/', $fields[3], 2) + ['', ''];

        return new AffixRule(
            $flag,
            'SFX' === $kind,
            $classes[$kind][$flag][0],
            '0' === $fields[2] ? '' : $fields[2],
            '0' === $add ? '' : $add,
            $fields[4] ?? '.',
            self::flagSetOf($continuation, $flagSyntax, $aliases),
        );
    }

    /**
     * @param list<array<string, true>> $aliases
     *
     * @return array<string, list<array<string, true>>>
     */
    private static function stemsOf(string $words, string $flagSyntax, array $aliases): array
    {
        $stems = [];
        foreach (self::linesOf($words) as $index => $line) {
            // The first line counts the words, as a hint for the reader's memory.
            if (0 === $index && ctype_digit(trim($line))) {
                continue;
            }
            // Morphological fields follow a tab, or a space before a field such as `po:noun`.
            $entry = preg_replace('/(\t| +[a-z]{2}:).*$/', '', $line) ?? '';
            // The flags follow the first slash that a backslash does not escape.
            [$word, $field] = explode('/', str_replace('\\/', "\0", trim($entry)), 2) + ['', ''];
            $word = str_replace("\0", '/', $word);
            if ('' === $word) {
                continue;
            }
            $stems[$word][] = self::flagSetOf($field, $flagSyntax, $aliases);
        }

        return $stems;
    }

    /**
     * The flags of a stem or of an affix, by the number of their alias when the file declares some.
     *
     * @param list<array<string, true>> $aliases
     *
     * @return array<string, true>
     */
    private static function flagSetOf(string $field, string $flagSyntax, array $aliases): array
    {
        return [] !== $aliases && ctype_digit($field)
            ? $aliases[(int) $field - 1] ?? []
            : self::flagsOf($field, $flagSyntax);
    }

    /**
     * @return array<string, true>
     */
    private static function flagsOf(string $field, string $flagSyntax): array
    {
        if ('' === $field) {
            return [];
        }
        $flags = match ($flagSyntax) {
            'long' => array_map(implode(...), array_chunk(mb_str_split($field, 1, 'UTF-8'), 2)),
            'num' => explode(',', $field),
            default => mb_str_split($field, 1, 'UTF-8'),
        };

        return array_fill_keys($flags, true);
    }

    /**
     * @throws InvalidLexicalData for text that is not in the encoding
     */
    private static function inUtf8(string $text, string $encoding): string
    {
        $converted = 'UTF-8' === $encoding ? $text : mb_convert_encoding($text, 'UTF-8', $encoding);
        // Conditions and replacements become PCRE patterns in UTF-8 mode, which refuse any other byte.
        if (!\is_string($converted) || !mb_check_encoding($converted, 'UTF-8')) {
            throw InvalidLexicalData::because(\sprintf('The Hunspell files are written in the encoding their SET names, %s.', $encoding));
        }

        return (string) Normalizer::normalize($converted);
    }

    /**
     * @return list<string>
     */
    private static function linesOf(string $text): array
    {
        // A CRLF line end gives a blank line, which nothing reads.
        return explode("\n", str_replace("\r", "\n", $text));
    }

    /**
     * @throws InvalidLexicalData for an encoding mbstring does not know
     */
    private static function encodingName(string $set): string
    {
        // Hunspell writes `ISO8859-1` and `microsoft-cp1251`; mbstring knows `ISO-8859-1` and `CP1251`.
        $name = preg_replace(['/^ISO8859-/i', '/^microsoft-/i'], ['ISO-8859-', ''], $set) ?? $set;
        try {
            mb_convert_encoding('', 'UTF-8', $name);

            return $name;
        } catch (ValueError) {
            // Its message names the encoding as rewritten for mbstring; the one below names it as the file does.
        }

        throw InvalidLexicalData::because(\sprintf('The Hunspell encoding "%s" is not one mbstring converts.', $set));
    }
}
