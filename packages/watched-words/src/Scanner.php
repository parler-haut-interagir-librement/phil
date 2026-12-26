<?php

declare(strict_types=1);

namespace Phil\WatchedWords;

use Generator;
use Phil\WatchedWords\Exception\InvalidInput;
use Phil\WatchedWords\Internal\Folder;
use Phil\WatchedWords\Internal\Matcher;
use Phil\WatchedWords\Internal\PatternWord;
use Phil\WatchedWords\Internal\Speller;
use Phil\WatchedWords\Internal\TextWord;

/**
 * Scans texts against a watch list compiled once.
 *
 * Words entries are found by looking each word of the text up by its folded letters, so the cost grows with the length
 * of the text and barely with the number of entries; entries whose first word starts with a star are tried on every
 * word that holds their letters. Regex entries run one by one on the text as typed.
 *
 * The scanner keeps no state between two scans: one instance serves every request of a long-running worker.
 */
final readonly class Scanner
{
    public const int DEFAULT_MAX_BYTES = 100_000;

    public const int DEFAULT_MAX_HITS = 1_000;

    private Folder $folder;

    /** @var list<WatchedWord> */
    private array $entries;

    private Speller $spelled;

    private Matcher $folded;

    private Matcher $raw;

    private bool $needsRaw;

    private Matcher $allowed;

    /** @var array<int, string> regex entries by their index */
    private array $regexes;

    /** @var array<string, int> the place of each entry in the list, by identifier */
    private array $order;

    /**
     * @param int $maxBytes the longest text read, from 1 byte to 10 MB
     * @param int $maxHits  the most hits kept, from 1 to 100,000: a text with more is held as incomplete
     *
     * @throws InvalidInput when a limit is out of bounds
     */
    public function __construct(
        public WatchList $list,
        private int $maxBytes = self::DEFAULT_MAX_BYTES,
        private int $maxHits = self::DEFAULT_MAX_HITS,
    ) {
        if ($maxBytes < 1 || $maxBytes > 10_000_000) {
            throw InvalidInput::because('A scanner reads from 1 byte to 10,000,000 bytes.');
        }

        if ($maxHits < 1 || $maxHits > 100_000) {
            throw InvalidInput::because('A scanner keeps from 1 to 100,000 hits.');
        }

        $this->folder = new Folder($list->evasion);
        $this->spelled = new Speller($this->folder);
        $this->entries = $list->entries;
        $folded = [];
        $raw = [];
        $regexes = [];

        foreach ($this->entries as $index => $entry) {
            $regex = $entry->regex();

            if (null !== $regex) {
                $regexes[$index] = $regex;
            } elseif ($entry->caseSensitive) {
                $raw[$index] = $this->compile($entry->pattern, true);
            } else {
                $folded[$index] = $this->compile($entry->pattern, false);
            }
        }

        $allowed = [];

        foreach ($list->allowed as $pattern) {
            $allowed[] = $this->compile($pattern, false);
        }

        $this->folded = new Matcher($folded, false);
        $this->raw = new Matcher($raw, true);
        $this->needsRaw = [] !== $raw;
        $this->allowed = new Matcher($allowed, false);
        $this->regexes = $regexes;
        $this->order = array_flip(array_map(static fn (WatchedWord $entry): string => $entry->id, $this->entries));
    }

    /**
     * A draft entry tried on a sample text, as a settings page's test button does, with the evasion settings of the
     * site.
     */
    public static function test(WatchedWord $entry, string $text, Evasion $evasion = new Evasion()): ScanResult
    {
        return new self(new WatchList([$entry], [], $evasion))->scan($text);
    }

    /**
     * @throws InvalidInput when the text is not UTF-8 or longer than the scanner reads
     */
    public function scan(string $text): ScanResult
    {
        if (\strlen($text) > $this->maxBytes) {
            throw InvalidInput::because(\sprintf('The scanner reads at most %d bytes.', $this->maxBytes));
        }

        if (!mb_check_encoding($text, 'UTF-8')) {
            throw InvalidInput::because('A scanned text is UTF-8.');
        }

        $words = $this->words($text);
        $spelled = $this->list->evasion->spacedLetters ? $this->spelled->words($text) : [];
        $truncated = null === $words || null === $spelled;
        $words ??= [];
        $spelled ??= [];
        $hits = [];

        foreach ([$this->folded, $this->raw] as $matcher) {
            foreach ($this->matches($matcher, $words, $spelled) as [$index, $offset, $length]) {
                if (\count($hits) >= $this->maxHits) {
                    $truncated = true;

                    break;
                }

                $hits[] = $this->hit($index, $text, $offset, $length);
            }
        }

        $failed = [];

        foreach ($this->regexes as $index => $regex) {
            if (false === preg_match_all($regex, $text, $matches, \PREG_OFFSET_CAPTURE)) {
                $failed[] = $this->entries[$index]->id;

                continue;
            }

            foreach ($matches[0] as [$match, $offset]) {
                if ('' === $match) {
                    continue;
                }

                if (\count($hits) >= $this->maxHits) {
                    $truncated = true;

                    break;
                }

                $hits[] = $this->hit($index, $text, $offset, \strlen($match));
            }
        }

        $hits = $this->withoutAllowed($hits, $words, $spelled);
        usort($hits, fn (Hit $a, Hit $b): int => [$a->offset, $b->length, $this->order($a)] <=> [$b->offset, $a->length, $this->order($b)]);

        return new ScanResult($text, $hits, $failed, $truncated);
    }

    /**
     * @return list<PatternWord>
     */
    private function compile(string $pattern, bool $raw): array
    {
        $words = [];

        foreach (Folder::words($pattern, true) ?? [] as [$word]) {
            $words[] = new PatternWord($raw
                ? Folder::elements(Folder::raw($word), false)
                : Folder::elements($this->folder->fold($word), $this->folder->collapses()));
        }

        return $words;
    }

    /**
     * @return list<TextWord>|null null when the expression engine gave up on the text
     */
    private function words(string $text): ?array
    {
        $found = Folder::words($text);

        if (null === $found) {
            return null;
        }

        $words = [];
        /** @var array<string, array{list<array{string, int}>, string, list<array{string, int}>, string}> $forms */
        $forms = [];

        foreach ($found as [$word, $offset]) {
            if (!isset($forms[$word])) {
                $folded = Folder::elements($this->folder->fold($word), $this->folder->collapses());
                $raw = $this->needsRaw ? Folder::elements(Folder::raw($word), false) : [];
                $forms[$word] = [$folded, Folder::key($folded), $raw, Folder::key($raw)];
            }

            [$folded, $foldedKey, $raw, $rawKey] = $forms[$word];
            $words[] = new TextWord($offset, \strlen($word), $folded, $foldedKey, $raw, $rawKey);
        }

        return $words;
    }

    /**
     * Where the patterns of a matcher are in the words of a text, then in its words spelled out: the pattern's index,
     * the offset and the length of each place. A part of a run of letters is left out when the pattern already covers it.
     *
     * @param list<TextWord> $words
     * @param list<TextWord> $spelled
     *
     * @return Generator<int, array{int, int, int}>
     */
    private function matches(Matcher $matcher, array $words, array $spelled): Generator
    {
        foreach ($matcher->find($words) as [$index, $first, $last]) {
            $offset = $words[$first]->offset;

            yield [$index, $offset, $words[$last]->offset + $words[$last]->length - $offset];
        }

        /** @var array<int, int> $covered where the last spelled place of each pattern ends */
        $covered = [];

        foreach ($spelled as $word) {
            $end = $word->offset + $word->length;

            // One at a time: two spelled words may overlap, and no phrase is read across them.
            foreach ($matcher->find([$word]) as [$index]) {
                if (isset($covered[$index]) && $end <= $covered[$index]) {
                    continue;
                }

                $covered[$index] = $end;

                yield [$index, $word->offset, $word->length];
            }
        }
    }

    private function hit(int $index, string $text, int $offset, int $length): Hit
    {
        $entry = $this->entries[$index];

        return new Hit($entry->id, $entry->action, $entry->argument, $offset, $length, substr($text, $offset, $length));
    }

    /**
     * @param list<Hit>      $hits
     * @param list<TextWord> $words
     * @param list<TextWord> $spelled
     *
     * @return array<int, Hit> the keys are not kept in order: the caller sorts
     */
    private function withoutAllowed(array $hits, array $words, array $spelled): array
    {
        if ([] === $hits || [] === $this->list->allowed) {
            return $hits;
        }

        $spans = [];

        foreach ($this->matches($this->allowed, $words, $spelled) as [, $offset, $length]) {
            $spans[] = [$offset, $offset + $length];
        }

        return array_filter($hits, static function (Hit $hit) use ($spans): bool {
            foreach ($spans as [$start, $end]) {
                if ($hit->offset >= $start && $hit->end() <= $end) {
                    return false;
                }
            }

            return true;
        });
    }

    private function order(Hit $hit): int
    {
        return $this->order[$hit->entry];
    }
}
