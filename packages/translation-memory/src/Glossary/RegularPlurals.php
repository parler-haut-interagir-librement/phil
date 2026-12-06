<?php

declare(strict_types=1);

namespace Phil\TranslationMemory\Glossary;

use Override;
use Phil\TranslationMemory\Glossary\Contract\Inflector;
use Phil\TranslationMemory\LanguageTag;
use Symfony\Component\String\Inflector\EnglishInflector;
use Symfony\Component\String\Inflector\FrenchInflector;

/**
 * The plural of a term in English and in French, its regional variants included, by the inflectors of symfony/string.
 *
 * In English, the last word takes the plural — `hit point`, `hit points`; `box`, `boxes`; `mouse`, `mice` —, every
 * plural the inflector knows: `dwarf`, `dwarfs` and `dwarves`. In French, every word before the first preposition
 * does — `point de vie`, `points de vie`; `épée longue`, `épées longues`; `cheval`, `chevaux`; `travail`, `travaux` —,
 * words already plural left alone. Words with a digit or an apostrophe are left alone in both languages. The few plurals
 * the inflectors get wrong are written here — `humans`, `viruses`, `régals` —; other irregular plurals — `œil` — are
 * written in the term's forms. A phrase already plural gives itself, which the glossary leaves out.
 */
final readonly class RegularPlurals implements Inflector
{
    /** The French words that end the inflected head of a phrase. */
    private const array FRENCH_PREPOSITIONS = ['à', 'au', 'aux', 'de', 'des', 'du', 'en', 'par', 'pour', 'sans', 'sous', 'sur'];

    /** The English plurals the inflector of symfony/string gets wrong: `-man` that is not a man, `-us` that is not Latin. */
    private const array ENGLISH = [
        'bonus' => 'bonuses', 'caiman' => 'caimans', 'census' => 'censuses', 'chorus' => 'choruses',
        'german' => 'germans', 'human' => 'humans', 'mongoose' => 'mongooses', 'norman' => 'normans',
        'ottoman' => 'ottomans', 'roman' => 'romans', 'shaman' => 'shamans', 'talisman' => 'talismans',
        'virus' => 'viruses', 'walrus' => 'walruses',
    ];

    /**
     * The endings of the English words in `-f` whose plural in `-ves` is a noun; the inflector offers `-ves` beside `-fs`
     * for every other word in `-f` too — `beliefs`, `believes`.
     */
    private const array ENGLISH_VES = ['calf', 'dwarf', 'elf', 'half', 'leaf', 'loaf', 'scarf', 'sheaf', 'thief', 'wharf', 'wolf'];

    /** The French plurals the inflector of symfony/string gets wrong. */
    private const array FRENCH = ['régal' => 'régals'];

    private EnglishInflector $english;

    private FrenchInflector $french;

    public function __construct()
    {
        $this->english = new EnglishInflector();
        $this->french = new FrenchInflector();
    }

    #[Override]
    public function forms(string $phrase, LanguageTag $language): array
    {
        $words = explode(' ', $phrase);
        $head = \array_slice($words, 0, -1);

        $plurals = match (explode('-', $language->value)[0]) {
            'en' => array_map(static fn (string $last): string => implode(' ', [...$head, $last]), $this->englishWord($words[\count($words) - 1])),
            'fr' => [$this->frenchPhrase($words)],
            default => [],
        };

        return array_values(array_diff($plurals, [$phrase]));
    }

    /**
     * @return array<string>
     */
    private function englishWord(string $word): array
    {
        if (!$this->isWord($word)) {
            return [];
        }

        $lower = strtolower($word);
        $plurals = isset(self::ENGLISH[$lower]) ? [self::ENGLISH[$lower]] : $this->english->pluralize($lower);

        if (\count($plurals) > 1 && !$this->takesVes($lower)) {
            $plurals = array_filter($plurals, static fn (string $plural): bool => !str_ends_with($plural, 'ves'));
        }

        return array_map(static fn (string $plural): string => self::sameCase(self::sibilant($lower, $plural), $word, $lower), $plurals);
    }

    /**
     * @param non-empty-list<string> $words
     */
    private function frenchPhrase(array $words): string
    {
        $inflected = [];
        $head = true;

        foreach ($words as $word) {
            $head = $head && !\in_array(mb_strtolower($word), self::FRENCH_PREPOSITIONS, true);
            $inflected[] = $head ? $this->frenchWord($word) : $word;
        }

        return implode(' ', $inflected);
    }

    private function frenchWord(string $word): string
    {
        if (!$this->isWord($word)) {
            return $word;
        }

        $lower = mb_strtolower($word);

        return self::sameCase(self::FRENCH[$lower] ?? $this->french->pluralize($lower)[0], $word, $lower);
    }

    private function isWord(string $word): bool
    {
        return 1 === preg_match('/^\p{L}+$/u', $word);
    }

    private function takesVes(string $word): bool
    {
        return array_any(self::ENGLISH_VES, static fn (string $ending): bool => str_ends_with($word, $ending));
    }

    /**
     * The plural in `-es` where the inflector, which knows no rule for the word, adds a bare `s` after a hissing sound:
     * `lens`, `lenses`; `sphinx`, `sphinxes`.
     */
    private static function sibilant(string $word, string $plural): string
    {
        return $plural === $word.'s' && 1 === preg_match('/(?:s|x|z|ch|sh)$/', $word) ? $word.'es' : $plural;
    }

    /**
     * The plural of the lower-case word written in the case of the word: its ending appended to the word as written
     * when the plural only adds one — `NPC`, `NPCs`; `BOX`, `BOXes` —, else in capitals when the word is, with a capital
     * first letter when the word has one — `MAN`, `MEN`; `Mouse`, `Mice`.
     */
    private static function sameCase(string $plural, string $word, string $lower): string
    {
        return match (true) {
            $word === $lower => $plural,
            str_starts_with($plural, $lower) => $word.substr($plural, \strlen($lower)),
            mb_strtoupper($word) === $word => mb_strtoupper($plural),
            default => mb_strtoupper(mb_substr($plural, 0, 1)).mb_substr($plural, 1),
        };
    }
}
