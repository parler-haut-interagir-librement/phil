<?php

declare(strict_types=1);

namespace Phil\Dictionary\Hunspell;

use Phil\Dictionary\Exception\InvalidLexicalData;
use Phil\Dictionary\LanguageTag;
use Phil\Dictionary\Speller;
use Phil\Dictionary\WordForm;

/**
 * A speller over Hunspell dictionaries, one per language: the size of a whole language, which WordListSpeller does not
 * suit.
 *
 * A word is checked as typed, then, when it opens a sentence or is written in capitals, in lower case: « Dragon » and
 * « DRAGON » are known when « dragon » is. A word unknown as a whole is known when each of its parts is, cut where the
 * dictionary says: « dit-il ». The candidates are the replacements of the dictionary's REP table first,
 * then the words one edit away (two adjacent characters swapped, one replaced or inserted from the TRY characters, one
 * deleted), in that order, written in the case of the typed word.
 */
final readonly class HunspellSpeller implements Speller
{
    /**
     * As Hunspell, so that a long run of hyphens costs little.
     */
    private const int MAX_BREAKS = 10;

    /**
     * @var array<string, HunspellDictionary> by lowercased language tag
     */
    private array $dictionaries;

    /**
     * @param array<string, HunspellDictionary> $dictionaries by language tag, such as `fr` or `en-CA`
     *
     * @throws InvalidLexicalData for a key that is not a BCP 47 tag
     */
    public function __construct(array $dictionaries)
    {
        $byTag = [];
        foreach ($dictionaries as $language => $dictionary) {
            $byTag[LanguageTag::fallbacks($language)[0]] = $dictionary;
        }
        $this->dictionaries = $byTag;
    }

    public function isKnown(string $word, string $language): bool
    {
        $dictionary = $this->dictionaryOf($language);
        if (!$dictionary instanceof HunspellDictionary || !mb_check_encoding($word, 'UTF-8')) {
            return false;
        }

        $word = $dictionary->asWritten(trim($word));

        return $this->isListed($word, $dictionary)
            || (!array_any($this->caseVariants($word), $dictionary->isForbidden(...)) && $this->isKnownByParts($word, $dictionary));
    }

    public function candidates(string $word, string $language, int $limit): array
    {
        if ($limit < 1) {
            throw InvalidLexicalData::because(\sprintf('At least one candidate is asked for; got %d.', $limit));
        }
        $dictionary = $this->dictionaryOf($language);
        if (!$dictionary instanceof HunspellDictionary || !mb_check_encoding($word, 'UTF-8')) {
            return [];
        }
        $word = $dictionary->asWritten(trim($word));
        if ('' === $word || mb_strlen($word, 'UTF-8') > WordForm::MAX_LENGTH) {
            return [];
        }
        $candidates = [];
        foreach ($this->edits(mb_strtolower($word, 'UTF-8'), $dictionary) as $edit) {
            // A proper noun is listed capitalized: « paris » and « paros » find « Paris ».
            $listed = $dictionary->isSuggestible($edit) ? $edit : mb_ucfirst($edit, 'UTF-8');
            $candidate = $this->inCaseOf($word, $listed);
            if ($candidate === $word || isset($candidates[$listed]) || !$dictionary->isSuggestible($listed)) {
                continue;
            }
            $candidates[$listed] = $candidate;
            if (\count($candidates) === $limit) {
                break;
            }
        }

        return array_values($candidates);
    }

    private function isListed(string $word, HunspellDictionary $dictionary): bool
    {
        return array_any($this->caseVariants($word), $dictionary->isKnown(...));
    }

    /**
     * Whether known words, joined by what cuts them, make the word: a part may hold a hyphen itself, « peut-être ».
     */
    private function isKnownByParts(string $word, HunspellDictionary $dictionary): bool
    {
        $pieces = $dictionary->partsOf($word);
        $count = \count($pieces);
        if (1 === $count || intdiv($count, 2) > self::MAX_BREAKS) {
            return false;
        }
        // The pieces are parts at even places and cuts at odd ones; what comes before a place reached is known.
        $reached = [0];
        for ($end = 0; $end < $count; $end += 2) {
            for ($start = 0; $start <= $end; $start += 2) {
                $part = implode('', \array_slice($pieces, $start, $end - $start + 1));
                if (\in_array($start, $reached, true) && ('' === $part || $this->isListed($part, $dictionary))) {
                    $reached[] = $end + 2;
                    break;
                }
            }
        }

        return \in_array($count + 1, $reached, true);
    }

    /**
     * @return iterable<string> the word, for its capitalized form; the REP replacements; the words one edit away
     */
    private function edits(string $word, HunspellDictionary $dictionary): iterable
    {
        yield $word;
        foreach ($dictionary->replacements as [$from, $to]) {
            // `^` ties the misspelling to the start of the word, `$` to its end.
            $pattern = '/'.(str_starts_with($from, '^') ? '^' : '').preg_quote(trim($from, '^$'), '/').(str_ends_with($from, '$') ? '$' : '').'/Du';
            preg_match_all($pattern, $word, $found, \PREG_OFFSET_CAPTURE);
            foreach ($found[0] as [$misspelling, $offset]) {
                yield substr_replace($word, $to, $offset, \strlen($misspelling));
            }
        }
        $characters = mb_str_split($word, 1, 'UTF-8');
        $length = \count($characters);
        for ($index = 0; $index < $length - 1; ++$index) {
            $swapped = $characters;
            [$swapped[$index], $swapped[$index + 1]] = [$characters[$index + 1], $characters[$index]];
            yield implode('', $swapped);
        }
        foreach (array_keys($characters) as $index) {
            foreach ($dictionary->tryCharacters as $try) {
                $replaced = $characters;
                $replaced[$index] = $try;
                yield implode('', $replaced);
            }
        }
        foreach (array_keys($characters) as $index) {
            $deleted = $characters;
            array_splice($deleted, $index, 1);
            yield implode('', $deleted);
        }
        for ($index = 0; $index <= $length; ++$index) {
            foreach ($dictionary->tryCharacters as $try) {
                $inserted = $characters;
                array_splice($inserted, $index, 0, [$try]);
                yield implode('', $inserted);
            }
        }
    }

    /**
     * The word as typed, then in lower case when it is capitalized or in capitals, then capitalized when in capitals.
     *
     * @return list<string>
     */
    private function caseVariants(string $word): array
    {
        $lowered = mb_strtolower($word, 'UTF-8');
        $capitalized = mb_ucfirst($lowered, 'UTF-8');

        return match ($word) {
            mb_strtoupper($word, 'UTF-8') => [$word, $capitalized, $lowered],
            $capitalized => [$word, $lowered],
            default => [$word],
        };
    }

    /**
     * The candidate written as the typed word is: in capitals, capitalized, or as the dictionary has it.
     */
    private function inCaseOf(string $typed, string $candidate): string
    {
        $lowered = mb_strtolower($typed, 'UTF-8');
        if ($typed === $lowered) {
            return $candidate;
        }
        if ($typed === mb_strtoupper($typed, 'UTF-8')) {
            return mb_strtoupper($candidate, 'UTF-8');
        }

        return $typed === mb_ucfirst($lowered, 'UTF-8') ? mb_ucfirst($candidate, 'UTF-8') : $candidate;
    }

    private function dictionaryOf(string $language): ?HunspellDictionary
    {
        foreach (LanguageTag::fallbacks($language) as $tag) {
            if (isset($this->dictionaries[$tag])) {
                return $this->dictionaries[$tag];
            }
        }

        return null;
    }
}
