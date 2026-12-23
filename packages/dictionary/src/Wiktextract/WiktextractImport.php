<?php

declare(strict_types=1);

namespace Phil\Dictionary\Wiktextract;

use Generator;
use JsonException;
use Phil\Dictionary\Entry;
use Phil\Dictionary\Exception\InvalidLexicalData;
use Phil\Dictionary\Import\Lines;
use Phil\Dictionary\Import\Rejection;
use Phil\Dictionary\IpaValidator;
use Phil\Dictionary\LanguageTag;
use Phil\Dictionary\PartOfSpeech;
use Phil\Dictionary\Sense;
use Phil\Dictionary\Source;

/**
 * Reads the Wiktionary data that Wiktextract extracts, one JSON object per line, into entries that each carry their
 * own attribution: the Wiktionary's text is under CC BY-SA 4.0, which asks for the page it comes from.
 *
 * A line that cannot be read, has no word, no language code or no sense with a gloss is set aside with its reason; a
 * pronunciation outside the IPA is skipped for the next one the line gives.
 *
 * @see https://github.com/tatuylonen/wiktextract
 */
final readonly class WiktextractImport
{
    /**
     * Wiktextract's part-of-speech names, mapped where Universal Dependencies has one tag for them; `conj` is left
     * unmapped since UD tells coordinating from subordinating conjunctions.
     */
    private const array PARTS_OF_SPEECH = [
        'noun' => PartOfSpeech::Noun,
        'name' => PartOfSpeech::ProperNoun,
        'verb' => PartOfSpeech::Verb,
        'adj' => PartOfSpeech::Adjective,
        'adv' => PartOfSpeech::Adverb,
        'pron' => PartOfSpeech::Pronoun,
        'det' => PartOfSpeech::Determiner,
        'article' => PartOfSpeech::Determiner,
        'prep' => PartOfSpeech::Adposition,
        'postp' => PartOfSpeech::Adposition,
        'intj' => PartOfSpeech::Interjection,
        'num' => PartOfSpeech::Numeral,
    ];

    /**
     * @var list<string> lowercased language tags; empty for every language
     */
    private array $languages;

    /**
     * @param string       $edition   the Wiktionary the dump was extracted from, by its subdomain: `fr`, `en`
     * @param list<string> $languages the languages to keep, by BCP 47 tag; empty for all of them
     * @param string       $license   the SPDX identifier the attribution shows
     *
     * @throws InvalidLexicalData for an edition that is not a subdomain, or a language that is not a BCP 47 tag
     */
    public function __construct(
        private string $edition,
        array $languages = [],
        private string $sourceName = 'Wiktionary',
        private string $license = 'CC-BY-SA-4.0',
    ) {
        if (1 !== preg_match('/^[a-z]{2,3}(?:-[a-z]{2,8})*$/D', $edition)) {
            throw InvalidLexicalData::because(\sprintf('A Wiktionary edition is named by its subdomain, such as "fr"; got "%s".', $edition));
        }
        $this->languages = array_map(static fn (string $language): string => LanguageTag::fallbacks($language)[0], $languages);
        new Source($sourceName, $license);
    }

    /**
     * Keeps every entry in memory: for an extract, not for the dump of a whole edition, which stream() reads.
     *
     * @param iterable<string> $lines
     */
    public function read(iterable $lines): ImportedEntries
    {
        $entries = [];
        $rejections = [];
        foreach ($this->stream($lines) as $item) {
            if ($item instanceof Entry) {
                $entries[] = $item;
            } else {
                $rejections[] = $item;
            }
        }

        return new ImportedEntries($entries, $rejections);
    }

    /**
     * Each entry and each line set aside as it is read, for the application to store one at a time.
     *
     * @param iterable<string> $lines
     *
     * @return Generator<int, Entry|Rejection>
     */
    public function stream(iterable $lines): Generator
    {
        $number = 0;
        foreach ($lines as $line) {
            ++$number;
            if ('' === trim($line)) {
                continue;
            }
            try {
                $entry = $this->entryOf($line);
            } catch (InvalidLexicalData $refusal) {
                yield Rejection::of($number, $line, $refusal->getMessage());
                continue;
            }
            if ($entry instanceof Entry) {
                yield $entry;
            }
        }
    }

    /**
     * @return Generator<int, Entry|Rejection>
     *
     * @throws InvalidLexicalData once read, for a file that cannot be opened
     */
    public function streamFile(string $path): Generator
    {
        return $this->stream(Lines::of($path));
    }

    /**
     * Keeps every entry in memory, as read() does.
     *
     * @throws InvalidLexicalData for a file that cannot be opened
     */
    public function readFile(string $path): ImportedEntries
    {
        return $this->read(Lines::of($path));
    }

    /**
     * The entry of a line, or null for a language left out.
     *
     * @throws InvalidLexicalData for a line that gives no entry
     */
    private function entryOf(string $line): ?Entry
    {
        try {
            $data = json_decode($line, true, 64, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidLexicalData::because(\sprintf('The line is not JSON: %s.', $jsonException->getMessage()));
        }
        if (!\is_array($data)) {
            throw InvalidLexicalData::because('The line is not a JSON object.');
        }
        $word = $data['word'] ?? null;
        $language = $data['lang_code'] ?? null;
        if (!\is_string($word) || !\is_string($language)) {
            throw InvalidLexicalData::because('The line has a "word" and a "lang_code".');
        }
        if ([] !== $this->languages && !\in_array(LanguageTag::fallbacks($language)[0], $this->languages, true)) {
            return null;
        }
        $part = \is_string($data['pos'] ?? null) ? self::PARTS_OF_SPEECH[$data['pos']] ?? null : null;
        $senses = [];
        foreach ($this->listOf($data['senses'] ?? null) as $sense) {
            $senses[] = $this->senseOf($sense, $part);
        }
        $senses = array_values(array_filter($senses));
        if ([] === $senses) {
            throw InvalidLexicalData::because(\sprintf('The entry "%s" has no sense with a gloss.', $word));
        }
        // Synonyms Wiktextract gives for the whole word join the first sense: the thesaurus answers per entry.
        $synonyms = $this->wordsOf($data['synonyms'] ?? null);
        $antonyms = $this->wordsOf($data['antonyms'] ?? null);
        if ([] !== $synonyms || [] !== $antonyms) {
            $first = $senses[0];
            $senses[0] = new Sense(
                $first->definition,
                $first->partOfSpeech,
                $first->examples,
                array_values(array_unique([...$first->synonyms, ...$synonyms])),
                array_values(array_unique([...$first->antonyms, ...$antonyms])),
            );
        }

        return new Entry($word, $language, $senses, $this->sourceOf($word), $this->pronunciationOf($data['sounds'] ?? null));
    }

    /**
     * The page the attribution links to: each answer names the very entry its text comes from.
     */
    private function sourceOf(string $word): Source
    {
        $title = rawurlencode(str_replace(' ', '_', $word));

        return new Source($this->sourceName, $this->license, \sprintf('https://%s.wiktionary.org/wiki/%s', $this->edition, $title));
    }

    /**
     * The sense's own gloss, the last one: Wiktextract lists the glosses of the parent senses before it.
     *
     * @param array<array-key, mixed> $sense
     */
    private function senseOf(array $sense, ?PartOfSpeech $part): ?Sense
    {
        $glosses = array_filter(\is_array($sense['glosses'] ?? null) ? $sense['glosses'] : [], static fn (mixed $gloss): bool => \is_string($gloss) && '' !== trim($gloss));
        if ([] === $glosses) {
            return null;
        }
        $examples = [];
        foreach ($this->listOf($sense['examples'] ?? null) as $example) {
            if (\is_string($example['text'] ?? null) && '' !== trim($example['text'])) {
                $examples[] = $example['text'];
            }
        }

        return new Sense(end($glosses), $part, $examples, $this->wordsOf($sense['synonyms'] ?? null), $this->wordsOf($sense['antonyms'] ?? null));
    }

    /**
     * The first transcription that the IPA writes. The French Wiktionary writes the main one between backslashes, which
     * the IPA does not have: it is given between slashes.
     */
    private function pronunciationOf(mixed $sounds): ?string
    {
        foreach ($this->listOf($sounds) as $sound) {
            $ipa = $sound['ipa'] ?? null;
            if (\is_string($ipa)) {
                $ipa = preg_replace('#^\\\\([^\\\\/]+)\\\\$#D', '/$1/', $ipa) ?? $ipa;
            }
            if (\is_string($ipa) && IpaValidator::isValid($ipa)) {
                return $ipa;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function wordsOf(mixed $relations): array
    {
        $words = [];
        foreach ($this->listOf($relations) as $relation) {
            if (\is_string($relation['word'] ?? null) && '' !== trim($relation['word'])) {
                $words[] = $relation['word'];
            }
        }

        return array_values(array_unique($words));
    }

    /**
     * @return array<array-key, array<array-key, mixed>> the objects of a JSON array; anything else gives none
     */
    private function listOf(mixed $value): array
    {
        return \is_array($value) ? array_filter($value, \is_array(...)) : [];
    }
}
